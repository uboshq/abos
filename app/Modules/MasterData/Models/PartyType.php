<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\IsMasterRecord;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\MasterRecord;
use App\Models\User;
use App\Modules\MasterData\Support\PartyKinds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * পক্ষের ধরন — খুচরা, পাইকারি, ডিলার, প্রতিষ্ঠান।
 *
 * enum নয়, সারি: প্রতিষ্ঠান নিজেই নতুন ধরন যোগ করতে পারবে। enum
 * লিখলে প্রতিটা নতুন ধরনের জন্য একটা রিলিজ লাগত, আর ততদিন কেউ
 * "অন্যান্য" লিখে কাজ চালাত।
 */
class PartyType extends Model implements Drillable, MasterRecord
{
    use BelongsToCompany;
    use HasActiveState;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use IsMasterRecord;
    use SoftDeletes;

    protected $table = 'mdm_party_types';

    protected $fillable = [
        'company_id', 'code', 'name_en', 'name_bn',
        'applies_to', 'segment', 'is_default', 'is_active', 'created_by',
    ];

    protected static function booted(): void
    {
        // ⓘ মেনুর চালু-ধরনের তালিকা এক অনুরোধে একবার পড়া ([[PartyKinds::activeCodes()]]) — ধরন বদলালে পরের পড়া নতুন করে
        static::saved(fn () => PartyKinds::forget());
        static::deleted(fn () => PartyKinds::forget());
    }

    /**
     * ⭐ ডিফল্ট প্রতিটা দিকে আলাদা (১৬ ডিসেম্বর ২০২৬) — গ্রাহকের একটা, সরবরাহকারীর একটা; আগে পুরো তালিকায় একটাই ছিল, তাই সরবরাহকারীর
     *   ডিফল্ট বসালে গ্রাহকের ডিফল্ট উঠে যেত। ⓘ "দুই দিকেই" ধরন দুই দিকের সাথেই গোনা হয়।
     */
    public function makeDefault(): static
    {
        $sides = $this->applies_to === self::BOTH ? self::APPLIES : [$this->applies_to, self::BOTH];

        DB::transaction(function () use ($sides): void {
            static::query()->where('is_default', true)->whereKeyNot($this->getKey())->whereIn('applies_to', $sides)->get()
                ->each(fn (self $other) => $other->forceFill(['is_default' => false])->save());

            $this->refresh()->forceFill(['is_default' => true, 'is_active' => true])->save();
        });

        return $this->fresh();
    }

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public const CUSTOMER = 'customer';

    public const SUPPLIER = 'supplier';

    public const BOTH = 'both';

    /** @var list<string> */
    public const APPLIES = [self::CUSTOMER, self::SUPPLIER, self::BOTH];

    /**
     * পরিবেশকের কোড — আর এই এক ধরনের নিজস্ব নিয়ম আছে।
     *
     * ── ⛔ কেন কেবল এই ধরনটার নাম কোডে লেখা, ১৫ সেপ্টেম্বর ২০২৬ ────────
     * বাকি ধরনগুলো (পাইকারি, খুচরা, ভোক্তা) প্রতিষ্ঠান ইচ্ছামতো যোগ ও
     * বদল করতে পারে, তাই ওদের কোনো নাম কোডে থাকা উচিত নয়। ⓘ কিন্তু
     * পরিবেশকের সাথে একটা **ব্যবসায়িক নিয়ম** জড়িয়ে আছে:
     *
     *     ⭐ এক পয়েন্টে একজনই সক্রিয় পরিবেশক।
     *
     * ⚠️ মালিকের কথা: *"এক এলাকায় একজনই পরিবেশক হয়"*। ⓘ নিয়মটা কোথাও
     * না কোথাও তো "কোন ধরনটা পরিবেশক" জানতেই হবে — আর কোড
     * (`DISTRIB`) নামের চেয়ে স্থিতিশীল, কারণ নাম বাংলায়-ইংরেজিতে
     * বদলায়, কোড বদলায় না।
     */
    public const DISTRIBUTOR = 'DISTRIB';

    /**
     * এটা কি পরিবেশক — অর্থাৎ এক-পয়েন্ট-এক-জনের নিয়মটা খাটে?
     */
    public function isDistributor(): bool
    {
        return strtoupper(trim((string) $this->code)) === self::DISTRIBUTOR;
    }

    /**
     * গ্রাহকের ধরন, বা সরবরাহকারীর।
     *
     * "both" সবসময় আসে: "প্রতিষ্ঠান" একইসাথে গ্রাহক ও সরবরাহকারী হতে
     * পারে, আর দুইবার লিখতে বলা মানে দুইটা আলাদা রেকর্ড যাদের নাম এক।
     */
    public function scopeFor(Builder $query, string $side): Builder
    {
        return $query->whereIn('applies_to', [$side, self::BOTH]);
    }

    /** ⓘ the screen name - in Managio a kind may carry its edition name while the company kept the default ([[PartyKinds::MANAGIO_NAMES]]) */
    public function name(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $own = $locale === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : (string) $this->name_en;
        $code = (string) $this->code;

        if (! PartyKinds::isManagio() || ! isset(PartyKinds::MANAGIO_NAMES[$code])) {
            return $own;
        }

        $default = PartyKinds::SUPPLIER[$code] ?? PartyKinds::CUSTOMER[$code] ?? null;
        if ($default === null || ! in_array($own, [$default[0], $default[1]], true)) {
            return $own;
        }

        return PartyKinds::MANAGIO_NAMES[$code][$own === $default[1] ? 1 : 0];
    }

    /** ⛔ এই পণ্যে না-থাকা ধরন বাদ — Managio-তে পরিবেশক, পাইকারি বিক্রেতা, খুচরা বিক্রেতা ([[PartyKinds::NOT_IN_MANAGIO]]) */
    public function scopeShownHere(Builder $query): Builder
    {
        $off = \App\Modules\MasterData\Support\PartyKinds::offInThisEdition();

        return $off === [] ? $query : $query->whereNotIn('code', $off);
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'party_type';
    }

    public function drillDocumentNo(): string
    {
        return $this->code;
    }

    public function drillLabel(): string
    {
        return $this->name();
    }

    public function drillRoute(): array
    {
        return ['master_data.party_type.show', ['party_type' => $this->id]];
    }
}
