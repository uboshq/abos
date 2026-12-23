<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Support;

use App\Core\Platform\BusinessKinds;
use App\Core\Support\CompanyContext;
use App\Core\Support\CreateMenu;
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

    /** ⭐ চ্যানেল পার্টনার — কোম্পানির নিজের বিক্রির জাল (মালিক, ২০ ডিসেম্বর ২০২৬); ⓘ `segment` কলাম ৩ অক্ষরের */
    public const CHANNEL = 'chn';

    /**
     * ⭐ মালিক, ২০ ডিসেম্বর ২০২৬: B2B — প্রাতিষ্ঠানিক, রিসেলার, হোলসেলার, রিটেইলার (এই ক্রমে); চ্যানেল পার্টনার — ডিস্ট্রিবিউটর,
     *   স্টকিস্ট, সাব-ডিস্ট্রিবিউটর, সাব-স্টকিস্ট, সাব-ডিলার, মাইক্রো ডিস্ট্রিবিউটর, ফ্র্যাঞ্চাইজি (আন্তর্জাতিক বহুস্তর চ্যানেল)।
     *   ⓘ কোড বদলায় না — WHOLEBUY এখন "রিসেলার" (অল্প কিনে অন্যত্র বেচে), DISTRIB "ডিস্ট্রিবিউটর" (আগে "পরিবেশক")।
     *
     * @var array<string, array{0: string, 1: string, 2: string}> কোড => [English, বাংলা, দল] — মেনুর ক্রমে
     */
    public const CUSTOMER = [
        'CONSUMER' => ['Retail Customer', 'সাধারণ গ্রাহক', self::B2C],
        'CORP' => ['Corporate Customer', 'প্রাতিষ্ঠানিক গ্রাহক', self::B2B],
        'WHOLEBUY' => ['Reseller', 'রিসেলার', self::B2B],
        'WHOLE' => ['Wholesaler', 'হোলসেলার', self::B2B],
        'RETAIL' => ['Retailer', 'রিটেইলার', self::B2B],
        'DISTRIB' => ['Distributor', 'ডিস্ট্রিবিউটর', self::CHANNEL],
        'STOCKIST' => ['Stockist', 'স্টকিস্ট', self::CHANNEL],
        'SUBDIST' => ['Sub-distributor', 'সাব-ডিস্ট্রিবিউটর', self::CHANNEL],
        'SUBSTOCK' => ['Sub-stockist', 'সাব-স্টকিস্ট', self::CHANNEL],
        'SUBDEALER' => ['Sub-dealer', 'সাব-ডিলার', self::CHANNEL],
        'MICRODIST' => ['Micro Distributor', 'মাইক্রো ডিস্ট্রিবিউটর', self::CHANNEL],
        'FRANCHISE' => ['Franchisee', 'ফ্র্যাঞ্চাইজি', self::CHANNEL],
    ];

    /** @var list<string> চ্যানেল পার্টনারের নতুন ধরন (২০ ডিসেম্বর ২০২৬) — পুরনো কোম্পানিতে বন্ধ অবস্থায় বসে */
    public const ADDED_CHANNEL = ['STOCKIST', 'SUBDIST', 'SUBSTOCK', 'SUBDEALER', 'MICRODIST', 'FRANCHISE'];

    /**
     * ⓘ নতুন কোম্পানিতে ব্যবসার ধরনের পরিবার মেনে যে ধরনগুলো চালু (ডিফল্টের বাইরেও); বাকিগুলো তালিকায় বন্ধ, কোম্পানি নিজে খোলে।
     *
     * @var array<string, list<string>>
     */
    public const ON_BY_FAMILY = [
        'shop' => ['CONSUMER', 'CORP', 'WHOLEBUY', 'WHOLE', 'RETAIL'],
        'depot' => ['CONSUMER', 'CORP', 'WHOLEBUY', 'WHOLE', 'RETAIL', 'DISTRIB', 'SUBDIST', 'MICRODIST'],
    ];

    /**
     * ⓘ নাম এখনো আগের ডিফল্ট থাকলে তবেই নতুন নাম (২০ ডিসেম্বর ২০২৬); ⛔ কোম্পানি নিজে নাম বদলে থাকলে ছোঁয়া হয় না।
     *
     * @var array<string, array{0: string, 1: string}> কোড => আগের ডিফল্ট নাম [English, বাংলা]
     */
    public const RENAMED_20_DEC = [
        'WHOLEBUY' => ['Wholesale Customer', 'পাইকারি ক্রেতা'],
        'WHOLE' => ['Wholesaler', 'পাইকারি বিক্রেতা'],
        'RETAIL' => ['Retailer', 'খুচরা বিক্রেতা'],
        'DISTRIB' => ['Distributor', 'পরিবেশক'],
    ];

    /** ব্যবসায়ী গ্রাহক — B2B বা চ্যানেল পার্টনার (বাণিজ্যের দাম ও পাইকারি সুবিধা দুই দলেরই) */
    public static function isBusiness(?string $segment): bool
    {
        return in_array($segment, [self::B2B, self::CHANNEL], true);
    }

    /** @return list<string> চ্যানেল পার্টনারের সব কোড */
    public static function channelCodes(): array
    {
        return array_keys(array_filter(self::CUSTOMER, fn (array $k): bool => $k[2] === self::CHANNEL));
    }

    /** @var array<string, array{0: string, 1: string}> কোড => [English, বাংলা] — মেনুর ক্রমে; ⓘ VENDOR-এর নাম প্রিন্সিপাল ([[Supplier::VENDOR_CODE]]) */
    public const SUPPLIER = [
        'VENDOR' => ['Principal', 'প্রিন্সিপাল'],
        // ⭐ owner, 20 Dec 2026: the maker itself, next to the principal
        'MANUF' => ['Manufacturer', 'ম্যানুফ্যাকচারার'],
        'GENERAL' => ['Direct Supplier', 'সরাসরি সরবরাহকারী'],
        'INDIV' => ['Individual Seller', 'ব্যক্তি বিক্রেতা'],
        'SERVICE' => ['Service Provider', 'সেবাদাতা'],
        'TRANSPORT' => ['Carrier', 'পরিবহনকারী'],
    ];

    /** @var list<string> supplier kinds added on 20 Dec 2026 - an old company gets them switched off */
    public const ADDED_SUPPLIER = ['MANUF'];

    /**
     * ⛔ Managio keeps three supplier kinds (owner, 20 Dec 2026): the direct supplier (shown there as just "Supplier"), the
     *   individual seller and the service provider (couriers go there). Principal, manufacturer and carrier never show.
     *
     * @var list<string>
     */
    public const SUPPLIERS_NOT_IN_MANAGIO = ['VENDOR', 'MANUF', 'TRANSPORT'];

    /**
     * ⓘ Managio's own screen name for a kind (owner, 20 Dec 2026: the direct supplier is just "Supplier" there) - display only,
     *   ⛔ never written to the company's list, and only while the company still has the default name.
     *
     * @var array<string, array{0: string, 1: string}> code => [English, Bangla]
     */
    public const MANAGIO_NAMES = ['GENERAL' => ['Supplier', 'সরবরাহকারী']];

    /**
     * ⭐ দোকানের পরিবার কি না — কোম্পানির নিজের ব্যবসার ধরন দেখে, সংস্করণ দেখে নয় (মালিক, ২২ ডিসেম্বর ২০২৬: এক সফটওয়্যার; দোকানে
     *   দোকানের ধরন, ডিপোতে ডিপোর)। ⓘ নামটা পুরনো (আগে Managio মানেই দোকান ছিল); ধরন বসানো না থাকলে + বোতামের একই নিয়ম ([[CreateMenu::kind()]])।
     */
    public static function isManagio(): bool
    {
        // ⓘ অনুরোধ-প্রতি একবার, কোম্পানি ধরে — তালিকার প্রতিটা সারির নামে ডাকা হয় ([[Customer::nameWithPoint()]])
        // ⛔ অনুরোধের নিজের ঝুলিতে, অ্যাপের পাত্রে নয় — পাত্র অনুরোধের চেয়ে বেশি বাঁচে (কিউ-কর্মী, টেস্টে একের পর এক অনুরোধ):
        //   সেখানে প্রথম উত্তরটাই থেকে যেত, ধরন বা সংস্করণ বদলালেও (sp1: InManagioPosOpensTheNewCounterTest, ২২ ডিসেম্বর ২০২৬)
        $bag = request()->attributes;
        $key = 'party-kinds.shop.'.CompanyContext::id();
        if (! $bag->has($key)) {
            $bag->set($key, app(CreateMenu::class)->kind() === 'shop');
        }

        return (bool) $bag->get($key);
    }

    /**
     * ⛔ Managio দোকানের পণ্য — চ্যানেল পার্টনার সেখানে নেই (মালিক, ২০ ডিসেম্বর ২০২৬: "ম্যানেজিওতে তাহলে চ্যানেলটা থাকবে না,
     *   বাকিগুলো থাকবে"); কোম্পানির তালিকায় চালু থাকলেও মেনু, ফর্ম আর রিপোর্টের ছাঁকনিতে আসে না। B2C আর B2B-র চারটা থাকে।
     *
     * @return list<string> এই পণ্যে (edition) যে ধরন কোথাও দেখা যায় না
     */
    public static function offInThisEdition(): array
    {
        return self::isManagio() ? [...self::channelCodes(), ...self::SUPPLIERS_NOT_IN_MANAGIO] : [];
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
        return BusinessKinds::family($businessType) === 'depot'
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

        // ⓘ গ্রাহকের দিকে পরিবারের তালিকাও চালু (দোকান: B2C + B2B-র চার; ডিপো: তার সাথে ডিস্ট্রিবিউটর, সাব আর মাইক্রো)
        $on = ['customer' => self::ON_BY_FAMILY[$defaults['customer'] === 'DISTRIB' ? 'depot' : 'shop'], 'supplier' => []];

        CompanyContext::forCompany((int) $company->id, function () use ($defaults, $on): void {
            foreach (['customer' => array_keys(self::CUSTOMER), 'supplier' => array_keys(self::SUPPLIER)] as $side => $codes) {
                foreach (PartyType::query()->whereIn('code', $codes)->get() as $type) {
                    $type->forceFill(['is_active' => $type->code === $defaults[$side] || in_array($type->code, $on[$side], true)])->save();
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

        /*
         * ⛔ "দোকান কি না"-র উত্তরও — সেটা এখন অনুরোধের ঝুলিতে ([[isManagio()]], ffbcefae6), অ্যাপের পাত্রে নয়। আগে কেবল চালু ধরনের
         *   তালিকা মুছত, তাই ব্যবসার ধরন বদলের পরে একই অনুরোধে পুরনো উত্তরটাই থাকত (ডিপো থেকে দোকান হলেও চ্যানেলের ধরন দেখাত;
         *   ManagioHasNoDealersOrDistributorsTest ধরেছে; Tab 3, ২৪ ডিসেম্বর ২০২৬)।
         */
        $bag = request()->attributes;
        foreach (array_keys($bag->all()) as $key) {
            if (str_starts_with((string) $key, 'party-kinds.shop.')) {
                $bag->remove((string) $key);
            }
        }
    }
}
