<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Models\Attachment;
use App\Models\User;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৯ — ভিজিটিং কার্ড থেকে লিড।
 *
 * ⛔ মালিকের বাঁধন (Document Intelligence-এর মতোই): কার্ডের লেখা পড়ে ব্যবহারকারীর ব্রাউজার, নিজের সার্ভারের tesseract.js দিয়ে
 *   ([[card-scan.js]]); কোনো বাইরের AI বা সার্ভিস নয়। এখানে কেবল নিয়ম — মানুষ পড়ে বুঝতে পারেন এমন, আর প্রতিটি ঘরের সঙ্গে **কেন**।
 * ⓘ প্রস্তাব কেবল প্রস্তাব: মানুষ দেখে, বদলে তবে জমা দেন; একই ফোন বা মেইলের লিড/গ্রাহক থাকলে আগে দেখানো হয় ([[LeadDuplicates]])।
 */
final class CardReader
{
    public const MODULE = 'crm';

    public const ENTITY = 'crm_lead_card';

    public const IMAGES = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp']];

    public const MAX_BYTES = 8 * 1024 * 1024;

    /** প্রতিষ্ঠানের নামের শেষ শব্দ — বাংলা আর ইংরেজি */
    private const COMPANY_WORDS = ['ltd', 'limited', 'corporation', 'corp', 'company', 'co.', 'traders', 'trading', 'enterprise', 'enterprises',
        'group', 'industries', 'international', 'store', 'stores', 'agency', 'solutions', 'pharma', 'electronics', 'telecom',
        'লিমিটেড', 'ট্রেডার্স', 'এন্টারপ্রাইজ', 'কর্পোরেশন', 'গ্রুপ', 'স্টোর', 'ইন্ডাস্ট্রিজ', 'এজেন্সি'];

    /** পদবি — নামের লাইন থেকে আলাদা করা হয়, নোটে যায় */
    private const TITLE_WORDS = ['manager', 'director', 'ceo', 'cto', 'cfo', 'chairman', 'officer', 'executive', 'proprietor', 'owner',
        'engineer', 'head', 'president', 'founder', 'partner', 'consultant', 'sales', 'marketing',
        'ম্যানেজার', 'পরিচালক', 'চেয়ারম্যান', 'স্বত্বাধিকারী', 'মালিক', 'প্রকৌশলী', 'কর্মকর্তা', 'নির্বাহী', 'প্রোপ্রাইটর'];

    /** ঠিকানার চিহ্ন */
    private const ADDRESS_WORDS = ['road', 'rd', 'house', 'flat', 'floor', 'level', 'block', 'sector', 'lane', 'street', 'avenue', 'market', 'plaza', 'tower',
        'dhaka', 'chattogram', 'chittagong', 'sylhet', 'khulna', 'rajshahi', 'barishal', 'rangpur', 'mymensingh', 'cumilla', 'gazipur', 'narayanganj',
        'বাড়ি', 'রোড', 'সড়ক', 'তলা', 'ব্লক', 'সেক্টর', 'মার্কেট', 'ঢাকা', 'চট্টগ্রাম', 'সিলেট', 'খুলনা', 'রাজশাহী', 'বরিশাল', 'রংপুর'];

    public function __construct(
        private readonly LeadDuplicates $duplicates,
        private readonly LeadService $leads,
        private readonly AttachmentEngine $files,
    ) {}

    /**
     * কার্ডের লেখা থেকে লিডের ঘর, প্রতিটির কারণসহ।
     *
     * @return array{fields: array<string, string>, why: array<string, string>}
     */
    public function read(string $text): array
    {
        $lines = collect(preg_split('/\R/u', Str::limit($text, 4000, '')) ?: [])
            ->map(fn ($l) => trim(preg_replace('/\s+/u', ' ', (string) $l) ?? ''))
            ->filter(fn ($l) => mb_strlen($l) >= 2)->values();
        $fields = [];
        $why = [];
        $used = [];

        $all = $lines->implode("\n");
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $all, $m) === 1) {
            $fields['email'] = Str::lower($m[0]);
            $why['email'] = 'email';
        }
        $phones = [];
        if (preg_match_all('/(?:\+?880?[\s\-]?)?0?1[3-9](?:[\s\-]?\d){8}/u', $this->latinDigits($all), $mm) > 0) {
            foreach ($mm[0] as $raw) {
                $digits = preg_replace('/\D/', '', $raw) ?? '';
                $phones[] = '0'.substr($digits, -10);
            }
            $phones = array_values(array_unique($phones));
            $fields['phone'] = $phones[0];
            $why['phone'] = 'phone';
        }

        $title = null;
        $address = [];
        $website = null;
        foreach ($lines as $i => $line) {
            $lower = mb_strtolower($line);
            $plain = $this->latinDigits($lower);
            /* ফোন বা মেইলের লাইন: '@' আছে, বা ৮+ অঙ্ক আর লেবেল বাদে প্রায় কোনো অক্ষর নেই */
            $digits = preg_replace('/\D/', '', $plain) ?? '';
            $letters = preg_match_all('/\p{L}/u', preg_replace('/(tel|phone|mobile|cell|fax|hotline|ফোন|মোবাইল|হটলাইন)/u', '', $lower) ?? '');
            if (str_contains($lower, '@') || (strlen($digits) >= 8 && $letters <= 3)) {
                $used[$i] = true;

                continue;
            }
            if (preg_match('/\b(www\.|https?:\/\/)\S+|\b[a-z0-9\-]+\.(com|net|org|com\.bd|bd)\b/u', $lower, $w) === 1) {
                $website = $w[0];
                $used[$i] = true;

                continue;
            }
            if ($this->has($lower, self::ADDRESS_WORDS) || preg_match('/\b\d{4}\b/', $plain) === 1 && $this->has($lower, ['dhaka', 'ঢাকা', 'bangladesh', 'বাংলাদেশ'])) {
                $address[] = $line;
                $used[$i] = true;

                continue;
            }
            if (! isset($fields['name']) && $this->has($lower, self::COMPANY_WORDS)) {
                $fields['name'] = $line;
                $why['name'] = 'company_word';
                $used[$i] = true;

                continue;
            }
            if ($title === null && $this->has($lower, self::TITLE_WORDS) && mb_strlen($line) <= 60) {
                $title = $line;
                $used[$i] = true;
            }
        }

        /* মানুষের নাম — প্রথম অব্যবহৃত ছোট লাইন, অক্ষরই বেশি, অঙ্ক নেই */
        foreach ($lines as $i => $line) {
            if (isset($used[$i]) || mb_strlen($line) > 40 || preg_match('/\d/u', $this->latinDigits($line)) === 1) {
                continue;
            }
            if (count(preg_split('/\s+/u', $line) ?: []) <= 5) {
                $fields['contact_person'] = $line;
                $why['contact_person'] = 'short_line';
                $used[$i] = true;
                break;
            }
        }
        if (! isset($fields['name'])) {
            foreach ($lines as $i => $line) {
                if (! isset($used[$i]) && preg_match('/\d/u', $this->latinDigits($line)) !== 1) {
                    $fields['name'] = $line;
                    $why['name'] = 'next_line';
                    break;
                }
            }
        }
        if (! isset($fields['name']) && isset($fields['contact_person'])) {
            $fields['name'] = $fields['contact_person'];
            $why['name'] = 'person_only';
        }
        if ($address !== []) {
            $fields['address'] = Str::limit(implode(', ', $address), 500, '');
            $why['address'] = 'address_word';
        }
        $notes = array_filter([
            $title !== null ? $title : null,
            $website,
            count($phones) > 1 ? implode(', ', array_slice($phones, 1)) : null,
        ]);
        if ($notes !== []) {
            $fields['notes'] = implode("\n", $notes);
            $why['notes'] = 'rest';
        }

        return ['fields' => array_map(fn ($v) => Str::limit((string) $v, 191, ''), $fields), 'why' => $why];
    }

    /**
     * একই ফোন বা মেইলের খোলা লিড — একই শাখায়, আর এই মানুষের দেখার দেয়ালের ভেতরে।
     *
     * @return \Illuminate\Support\Collection<int, Lead>
     */
    public function twins(User $user, int $companyId, int $branchId, ?string $phone, ?string $email): \Illuminate\Support\Collection
    {
        $probe = new Lead(['company_id' => $companyId, 'branch_id' => $branchId, 'phone' => $phone, 'email' => $email]);
        $probe->company_id = $companyId;
        $probe->branch_id = $branchId;
        $found = $this->duplicates->for($probe)['leads'];

        return $found === [] ? collect() : $this->leads->visibleTo($user)->whereIn('id', $found)->orderBy('id')->get(['id', 'document_no', 'name', 'phone', 'email']);
    }

    /**
     * লিড বানানো, কার্ডের ছবি তার সঙ্গে রাখা। ⓘ এক লেনদেনে — ছবি না বসলে লিডও না।
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?UploadedFile $card): Lead
    {
        return DB::transaction(function () use ($data, $actor, $card) {
            $lead = $this->leads->create([...$data, 'source' => 'business_card'], $actor, companyRules: true);
            if ($card !== null) {
                $this->files->store($card, self::MODULE, self::ENTITY, (int) $lead->id, userId: $actor->id, maxBytes: self::MAX_BYTES, only: self::IMAGES);
            }

            return $lead;
        });
    }

    public function cardOf(Lead $lead): ?Attachment
    {
        return Attachment::query()->withoutGlobalScopes()->where('company_id', $lead->company_id)->where('source_module', self::MODULE)
            ->where('source_entity', self::ENTITY)->where('source_entity_id', $lead->id)->orderByDesc('id')->first();
    }

    /** @param  list<string>  $words */
    private function has(string $lower, array $words): bool
    {
        foreach ($words as $word) {
            if (preg_match('/(^|[^\p{L}])'.preg_quote($word, '/').'($|[^\p{L}])/u', $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    private function latinDigits(string $text): string
    {
        return strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
