<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Models\CompanyLink;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ কোম্পানির সাথে সংযোগ — ডিস্ট্রিবিউটরের ABOS থেকে কোম্পানির সেলস ইন্টেলিজেন্সে (নমুনা v5 পর্দা ২৩; ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ একটা সরবরাহকারী = একটা সংযোগ। কোম্পানি তার "API ও সংযোগ" পাতায় ABOS-সংযোগের চাবি বানায়; সেটা এখানে বসে।
 * ⛔ চাবির লেখা এনক্রিপ্ট করা থাকে আর কখনো পর্দায় যায় না — কেবল শেষ ৪ অক্ষর ([[token_last_four]])।
 *
 * @property int $id
 * @property int $company_id
 * @property string $public_id
 * @property int $supplier_id
 * @property string $remote_url
 * @property string $token
 * @property string $token_last_four
 * @property string|null $remote_distributor_code
 * @property string|null $remote_distributor_name
 * @property \Illuminate\Support\Carbon|null $tested_at
 * @property bool $sends_primary
 * @property bool $sends_secondary
 * @property bool $sends_collection
 * @property string $send_at
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $last_sent_on
 */
class CompanyLink extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const KINDS = ['primary', 'secondary', 'collection'];

    /** নেট না থাকলে পরের বার কত দিন পিছনে যায় — নমুনা v5: "৭ দিন পর্যন্ত" */
    public const CATCH_UP_DAYS = 7;

    protected $table = 'pur_si_links';

    protected $fillable = [
        'supplier_id', 'remote_url', 'token', 'token_last_four', 'remote_distributor_code', 'remote_distributor_name',
        'tested_at', 'sends_primary', 'sends_secondary', 'sends_collection', 'send_at', 'is_active', 'last_sent_on',
    ];

    /**
     * ⓘ টেবিলের ডিফল্টের হুবহু আয়না (মাইগ্রেশন 2027_06_22_100000) — 12 Dec 2026।
     *
     * ⚠️ কেন: শুধু create() করা মডেলে খাতার ডিফল্ট থাকে না, null থাকে। তখন carries() false দিত আর send() নীরবে কিছুই
     *   পাঠাত না — পরিবেশকের দিন কোম্পানিতে যেত না, কোনো ভুলের বার্তাও না (Mac r156m-এ পরীক্ষা এভাবেই খালি তালিকা পেয়েছিল)।
     *   টেবিলের ডিফল্ট বদলালে এখানেও বদলান।
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sends_primary' => true,
        'sends_secondary' => true,
        'sends_collection' => true,
        'send_at' => '22:00',
        'is_active' => true,
    ];

    /** ⛔ চাবি কখনো JSON-এ, অডিটে বা লগে নয় */
    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'tested_at' => 'datetime',
            'sends_primary' => 'boolean',
            'sends_secondary' => 'boolean',
            'sends_collection' => 'boolean',
            'is_active' => 'boolean',
            'last_sent_on' => 'date',
        ];
    }

    /**
     * ⛔ নিরীক্ষার খাতায় চাবি নয় — বদলের সারিতে কেবল শেষ ৪ অক্ষর (`token_last_four`) বদলায়, সেটাই যথেষ্ট প্রমাণ।
     *
     * @return list<string>
     */
    public function auditIgnores(): array
    {
        return ['token'];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<LinkProduct, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(LinkProduct::class, 'link_id');
    }

    /** @return HasMany<LinkSend, $this> */
    public function sends(): HasMany
    {
        return $this->hasMany(LinkSend::class, 'link_id');
    }

    /** এই ধরন কি যায় — পর্দা ২৩-এর তিন সুইচ */
    public function carries(string $kind): bool
    {
        return (bool) $this->getAttribute('sends_'.$kind);
    }

    /** কোম্পানির দরজা — ঠিকানার শেষে `/` থাকুক বা না থাকুক */
    public function endpoint(string $path): string
    {
        return rtrim($this->remote_url, '/').'/api/v1/sales-intel/ext/'.ltrim($path, '/');
    }
}
