<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ স্বাস্থ্যবিধির একটা মাপ বা পরীক্ষা — HACCP-এর রোজকার খাতা।
 * ⓘ তাপমাত্রার সীমা আন্তর্জাতিক নিয়মে (FDA Food Code / UK FSA): ফ্রিজ ≤৫°C, ফ্রিজার ≤−১৮°C, গরম রাখা ≥৬৩°C, রান্নার ভেতর ≥৭৫°C।
 *   ঐ চার জায়গায় পাস/ফেল মাপ দেখে নিজে ঠিক হয় — হাতে "পাস" বসানো যায় না; বাকিগুলো (পরিষ্কার, পোকা, কর্মী) দেখে লেখা।
 */
class HygieneCheck extends Model
{
    use ScopedToUserBranch;
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    /** @var array<string, array{0: string, 1: float}> জায়গা => [দিক, সীমা] */
    public const LIMITS = [
        'fridge' => ['max', 5.0],
        'freezer' => ['max', -18.0],
        'hot_hold' => ['min', 63.0],
        'cooking' => ['min', 75.0],
    ];

    public const AREAS = ['fridge', 'freezer', 'hot_hold', 'cooking', 'cleaning', 'pest', 'staff', 'delivery_in'];

    protected $table = 'rest_hygiene_checks';

    protected $fillable = [
        'company_id', 'branch_id', 'checked_at', 'area', 'spot', 'reading', 'passed', 'action_taken', 'checked_by',
    ];

    protected $casts = [
        'checked_at' => 'immutable_datetime',
        'passed' => 'boolean',
        'reading' => 'decimal:1',
    ];

    public static function measured(string $area): bool
    {
        return isset(self::LIMITS[$area]);
    }

    /** মাপের জায়গায় পাস কি না — সীমা ছুঁলেও পাস (≤ / ≥) */
    public static function passes(string $area, string $reading): bool
    {
        [$side, $limit] = self::LIMITS[$area];
        // ⓘ abos-64 (fc20) — মাপটা ফর্মের লেখা যেমন, bccomp-এ তুলনা (float নয়); ঘরটা decimal:1
        $plain = \App\Core\Support\PlainNumber::from($reading);
        if ($plain === null) {
            return false;
        }
        $against = bccomp($plain, (string) $limit, 1);

        return $side === 'max' ? $against <= 0 : $against >= 0;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
