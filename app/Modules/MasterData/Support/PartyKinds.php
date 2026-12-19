<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Support;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\MasterData\Models\PartyType;

/**
 * ⭐ গ্রাহক আর সরবরাহকারীর ধরন — মালিকের তালিকা, ১৬ ডিসেম্বর ২০২৬ (Abos CO-র মাধ্যমে)।
 *
 * ⓘ ধরন থাকে কোম্পানির মাস্টার তালিকায় ([[PartyType]], `mdm_party_types`) — কোড বদলায় না, নাম বদলানো যায়, চালু/বন্ধ কোম্পানি ঠিক করে
 *   (`is_active`)। এখানে কেবল কোন কোড কোন দলে (B2C / B2B), নতুন কোম্পানিতে কোনটা ডিফল্ট, আর মেনুর জন্য চালু কোডগুলো।
 *
 * ── দল ────────────────────────────────────────────────────────────────
 * B2C: সাধারণ গ্রাহক। B2B: প্রাতিষ্ঠানিক গ্রাহক, পাইকারি ক্রেতা, খুচরা বিক্রেতা, পাইকারি বিক্রেতা, পরিবেশক।
 * সরবরাহকারী: প্রিন্সিপাল, সরাসরি সরবরাহকারী, ব্যক্তি বিক্রেতা (buy-back), সেবাদাতা, পরিবহনকারী।
 *
 * ⛔ পুরনো কোম্পানির কোনো ধরন লুকানো হয় না; নতুন তিনটা ধরন সেখানে বন্ধ অবস্থায় বসে — Super Admin চাইলে খোলেন।
 */
final class PartyKinds
{
    public const B2C = 'b2c';

    public const B2B = 'b2b';

    /** @var array<string, array{0: string, 1: string, 2: string}> কোড => [English, বাংলা, দল] — মেনুর ক্রমে */
    public const CUSTOMER = [
        'CONSUMER' => ['Retail Customer', 'সাধারণ গ্রাহক', self::B2C],
        'CORP' => ['Corporate Customer', 'প্রাতিষ্ঠানিক গ্রাহক', self::B2B],
        'WHOLEBUY' => ['Wholesale Customer', 'পাইকারি ক্রেতা', self::B2B],
        'RETAIL' => ['Retailer', 'খুচরা বিক্রেতা', self::B2B],
        'WHOLE' => ['Wholesaler', 'পাইকারি বিক্রেতা', self::B2B],
        'DISTRIB' => ['Distributor', 'পরিবেশক', self::B2B],
    ];

    /** @var array<string, array{0: string, 1: string}> কোড => [English, বাংলা] — মেনুর ক্রমে; ⓘ VENDOR-এর নাম প্রিন্সিপাল ([[Supplier::VENDOR_CODE]]) */
    public const SUPPLIER = [
        'VENDOR' => ['Principal', 'প্রিন্সিপাল'],
        'GENERAL' => ['Direct Supplier', 'সরাসরি সরবরাহকারী'],
        'INDIV' => ['Individual Seller', 'ব্যক্তি বিক্রেতা'],
        'SERVICE' => ['Service Provider', 'সেবাদাতা'],
        'TRANSPORT' => ['Carrier', 'পরিবহনকারী'],
    ];

    /**
     * ⛔ Managio দোকানের পণ্য — পরিবেশক, পাইকারি বিক্রেতা, খুচরা বিক্রেতা সেখানে নেই (মালিক, ২০ ডিসেম্বর ২০২৬: "ম্যানেজিওতে …
     *   পাইকারি বিক্রেতা, খুচরা বিক্রেতা, পরিবেশক বন্ধ"); কোম্পানির তালিকায় চালু থাকলেও মেনু, ফর্ম আর রিপোর্টের ছাঁকনিতে আসে না।
     *   ⓘ ডিলার-পরিবেশক ডিপোর জিনিস (ABOS/আদি); সাধারণ, প্রাতিষ্ঠানিক আর পাইকারি ক্রেতা Managio-তে থাকে।
     *
     * @var list<string>
     */
    public const NOT_IN_MANAGIO = ['DISTRIB', 'WHOLE', 'RETAIL'];

    /** @return list<string> এই পণ্যে (edition) যে ধরন কোথাও দেখা যায় না */
    public static function offInThisEdition(): array
    {
        return config('abos.edition') === 'managio' ? self::NOT_IN_MANAGIO : [];
    }

    /** @var list<string> এই দিনে নতুন বসা ধরন — পুরনো কোম্পানিতে বন্ধ অবস্থায় */
    public const ADDED = ['CORP', 'WHOLEBUY', 'INDIV'];

    /**
     * ⓘ নাম এখনো আগের ডিফল্ট থাকলে তবেই নতুন নাম বসে; ⛔ কোম্পানি নিজে নাম বদলে থাকলে ছোঁয়া হয় না।
     *
     * @var array<string, array{0: string, 1: string}> কোড => আগের ডিফল্ট নাম [English, বাংলা]
     */
    public const OLD_NAMES = [
        'CONSUMER' => ['Consumer', 'ভোক্তা'],
        'GENERAL' => ['Supplier', 'সরবরাহকারী'],
        'SERVICE' => ['Service Provider', 'সার্ভিস প্রোভাইডার'],
        'TRANSPORT' => ['Transport Vendor', 'পরিবহনকারী'],
    ];

    /** @var array<string, list<string>> app:কোম্পানি => চালু কোড, এক অনুরোধে একবার পড়া */
    private static array $active = [];

    /** @return array{customer: string, supplier: string} */
    public static function defaultsFor(string $businessType): array
    {
        // ডিপো (পরিবেশক ব্যবসা) — গ্রাহক পরিবেশক, সরবরাহকারী প্রিন্সিপাল; বাকি সব দোকান — সাধারণ গ্রাহক, সরাসরি সরবরাহকারী।
        // ⓘ কোনটা ডিপো, তা ব্যবসার ধরনের এক তালিকা বলে ([[config/business_kinds.php]] 'family', ২০ ডিসেম্বর ২০২৬)
        return \App\Core\Platform\BusinessKinds::family($businessType) === 'depot'
            ? ['customer' => 'DISTRIB', 'supplier' => 'VENDOR']
            : ['customer' => 'CONSUMER', 'supplier' => 'GENERAL'];
    }

    /**
     * নতুন কোম্পানি — ব্যবসার ধরন মেনে দুই দিকের ডিফল্ট, আর তালিকার ধরনগুলোর মধ্যে কেবল ডিফল্টটা চালু।
     * ⓘ তালিকার বাইরের পুরনো ধরন (প্রতিষ্ঠান, হাম্মালি, কুরিয়ার) যেমন বসেছিল তেমন।
     */
    public static function presetFor(Company $company, string $businessType): void
    {
        $defaults = self::defaultsFor($businessType);

        CompanyContext::forCompany((int) $company->id, function () use ($defaults): void {
            foreach (['customer' => array_keys(self::CUSTOMER), 'supplier' => array_keys(self::SUPPLIER)] as $side => $codes) {
                foreach (PartyType::query()->whereIn('code', $codes)->get() as $type) {
                    $type->forceFill(['is_active' => $type->code === $defaults[$side]])->save();
                }
                PartyType::query()->where('code', $defaults[$side])->first()?->makeDefault();
            }
        });

        self::$active = [];
    }

    /** @return list<string> চলতি কোম্পানির চালু ধরনের কোড */
    public static function activeCodes(): array
    {
        // ⓘ চাবিতে app-এর পরিচয়ও — static থেকে যায় এক প্রক্রিয়ায়, তাই আগের টেস্টের (বা আগের কাজের) ধরন পরের জনের মেনু লুকাত (fb21)
        $company = spl_object_id(app()).':'.(int) CompanyContext::id();

        return self::$active[$company] ??= PartyType::query()->where('is_active', true)->whereNotIn('code', self::offInThisEdition())->pluck('code')->map(fn ($c): string => (string) $c)->values()->all();
    }

    public static function isOn(string $code): bool
    {
        return in_array($code, self::activeCodes(), true);
    }

    /** পরীক্ষা বা সেটিং বদলের পর — পরের পড়া আবার ডাটাবেজ থেকে */
    public static function forget(): void
    {
        self::$active = [];
    }
}
