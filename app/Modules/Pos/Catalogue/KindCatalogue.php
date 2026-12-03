<?php

declare(strict_types=1);

namespace App\Modules\Pos\Catalogue;

/**
 * ⭐ ব্যবসার ১০৪টা ধরন আর তাদের ঘর — **কেবল প্রথম বীজ**, সত্য থাকে ডাটাবেসের সারিতে (মালিক, ৪ ডিসেম্বর ২০২৬: POS কাউন্টার ও
 * শিল্প-প্যাক; NEXUS-এর পরিকল্পনা §৪, নমুনা s6)। মাইগ্রেশন একবার এখান থেকে সারি বসায়; তারপর নতুন ধরন বা ঘর যোগ হয় সেটিং-এ, কোডে নয়।
 *
 * ⛔ চাবিগুলো স্থায়ী ইংরেজি আর NEXUS-এর সাথে এক (`door`, `tin_sheet`, `vehicle_service_car`) — দুই ERP একই ভাষায় কথা বলবে;
 *    একবার বসলে বদলায় না (পণ্যের শ্রেণি আর সেটিং এই চাবি ধরে)।
 * ⓘ খাবারের ভাগ (`food`) আলাদা পর্দায় চলে — রেস্টুরেন্টের টেবিল আর KOT ([[Restaurant]] মডিউল); ইঞ্জিন একই।
 */
final class KindCatalogue
{
    /** @var array<string, array{bn: string, en: string, separate_screen?: bool}> ভাগ — ক্রম = সেটিং পর্দার ক্রম */
    public const GROUPS = [
        'grocery' => ['bn' => 'মুদি ও খাবারের দোকান', 'en' => 'Grocery and food shops'],
        'fashion' => ['bn' => 'কাপড়, সাজ ও শখ', 'en' => 'Fashion, beauty and hobby'],
        'electronics' => ['bn' => 'ইলেকট্রনিক্স ও প্রযুক্তি', 'en' => 'Electronics and technology'],
        'building' => ['bn' => 'নির্মাণ ও ঘর', 'en' => 'Building and home'],
        'health' => ['bn' => 'স্বাস্থ্য', 'en' => 'Health'],
        'vehicle' => ['bn' => 'যানবাহন ও সার্ভিসিং', 'en' => 'Vehicles and servicing'],
        'agri_other' => ['bn' => 'কৃষি, বই ও অন্যান্য', 'en' => 'Agriculture, books and other'],
        'service' => ['bn' => 'সেবা', 'en' => 'Services'],
        'special' => ['bn' => 'বিশেষ কাউন্টার', 'en' => 'Special counters'],
        'food' => ['bn' => 'খাবার — আলাদা রেস্টুরেন্ট পর্দা', 'en' => 'Food — separate restaurant screen', 'separate_screen' => true],
    ];

    /** @var array<string, array<string, array{0: string, 1: string}>> ভাগ => [চাবি => [বাংলা, English]] */
    public const KINDS = [
        'grocery' => [
            'supershop' => ['সুপারশপ / মুদি', 'Supershop / grocery'],
            'sweets' => ['মিষ্টির দোকান', 'Sweets shop'],
            'bakery' => ['বেকারি', 'Bakery'],
            'fish_meat' => ['মাছ ও মাংস', 'Fish and meat'],
            'poultry_live' => ['মুরগি / জীবন্ত পশুপাখি', 'Poultry / live birds'],
            'fruit_veg' => ['ফল ও সবজি', 'Fruit and vegetables'],
            'dairy_farm' => ['দুগ্ধ খামারের দোকান', 'Dairy farm shop'],
            'organic' => ['অর্গানিক / স্বাস্থ্য খাদ্য', 'Organic / health food'],
            'betel_cigarette' => ['সিগারেট-পান / ছোট মুদি', 'Betel and cigarette / corner shop'],
            'water_jar' => ['পানির জার', 'Water jars'],
            'crockery' => ['ক্রোকারিজ / গৃহস্থালি', 'Crockery / household'],
        ],
        'fashion' => [
            'garment' => ['গার্মেন্ট / ফ্যাশন', 'Garments / fashion'],
            'shoes' => ['জুতা', 'Shoes'],
            'fabric_saree' => ['কাপড়ের থান / শাড়ি-লুঙ্গি', 'Fabric / saree and lungi'],
            'bags_luggage' => ['ব্যাগ ও লাগেজ', 'Bags and luggage'],
            'watch' => ['ঘড়ি', 'Watches'],
            'gold_jewellery' => ['সোনা ও গহনা', 'Gold and jewellery'],
            'cosmetics' => ['কসমেটিকস ও বিউটি', 'Cosmetics and beauty'],
            'perfume_attar' => ['আতর / পারফিউম', 'Attar / perfume'],
            'toys_baby' => ['খেলনা ও শিশুপণ্য', 'Toys and baby goods'],
            'sports_goods' => ['খেলার সামগ্রী', 'Sports goods'],
            'musical_instruments' => ['বাদ্যযন্ত্র', 'Musical instruments'],
            'handicraft' => ['হস্তশিল্প / কারুশিল্প', 'Handicraft'],
            'florist' => ['ফুলের দোকান', 'Florist'],
            'duty_free_gift' => ['ডিউটি ফ্রি / উপহার', 'Duty free / gifts'],
        ],
        'electronics' => [
            'electronics' => ['ইলেকট্রনিক্স', 'Electronics'],
            'mobile_phone' => ['মোবাইল ফোন ও এক্সেসরিজ', 'Mobile phones and accessories'],
            'computer_it' => ['কম্পিউটার ও আইটি', 'Computers and IT'],
            'camera_studio' => ['ক্যামেরা ও ফটো স্টুডিও', 'Cameras and photo studio'],
            'solar_ips_battery' => ['সোলার / IPS / ব্যাটারি', 'Solar / IPS / batteries'],
            'medical_equipment' => ['সার্জিক্যাল / মেডিকেল যন্ত্র', 'Surgical / medical equipment'],
        ],
        'building' => [
            'hardware' => ['হার্ডওয়্যার', 'Hardware'],
            'electrical' => ['বৈদ্যুতিক সামগ্রী', 'Electrical goods'],
            'door' => ['দরজা', 'Doors'],
            'furniture' => ['আসবাবপত্র', 'Furniture'],
            'tin_sheet' => ['টিন / ঢেউটিন', 'Tin / corrugated sheet'],
            'rod_cement' => ['রড-সিমেন্ট', 'Rod and cement'],
            'brick_sand_stone' => ['ইট-বালি-পাথর', 'Brick, sand and stone'],
            'timber' => ['কাঠ / টিম্বার', 'Timber'],
            'thai_glass_aluminium' => ['থাই গ্লাস ও অ্যালুমিনিয়াম', 'Thai glass and aluminium'],
            'tiles_sanitary' => ['টাইলস ও স্যানিটারি', 'Tiles and sanitary'],
            'paint' => ['রং / পেইন্ট', 'Paint'],
            'carpet_curtain' => ['কার্পেট / পর্দা', 'Carpets / curtains'],
            'lpg_cylinder' => ['গ্যাস সিলিন্ডার (LPG)', 'Gas cylinders (LPG)'],
        ],
        'health' => [
            'pharmacy' => ['ফার্মেসি', 'Pharmacy'],
            'homeo_ayurvedic_unani' => ['হোমিওপ্যাথি / আয়ুর্বেদিক / ইউনানি', 'Homeopathy / Ayurvedic / Unani'],
            'veterinary_medicine' => ['পশু চিকিৎসার ওষুধ', 'Veterinary medicine'],
            'optical' => ['চশমা', 'Optical'],
        ],
        'vehicle' => [
            'motorcycle_parts' => ['মোটরসাইকেল ও যন্ত্রাংশ', 'Motorcycles and parts'],
            'car_parts' => ['গাড়ির যন্ত্রাংশ', 'Car parts'],
            'bicycle' => ['বাইসাইকেল', 'Bicycles'],
            'tyre_battery' => ['টায়ার ও ব্যাটারি', 'Tyres and batteries'],
            'vehicle_service_motorcycle' => ['মোটরসাইকেল সার্ভিসিং', 'Motorcycle servicing'],
            'vehicle_service_car' => ['কার সার্ভিসিং', 'Car servicing'],
            'vehicle_service_truck_bus' => ['ট্রাক-বাস সার্ভিসিং', 'Truck and bus servicing'],
        ],
        'agri_other' => [
            'agri_inputs_feed' => ['কৃষি উপকরণ ও পশুখাদ্য', 'Farm inputs and animal feed'],
            'nursery_seeds' => ['নার্সারি / গাছ ও বীজ', 'Nursery / plants and seeds'],
            'pet_shop' => ['পোষা প্রাণীর দোকান', 'Pet shop'],
            'stationery' => ['স্টেশনারি', 'Stationery'],
            'books_library' => ['বই ও লাইব্রেরি', 'Books and library'],
            'second_hand_consignment' => ['পুরনো জিনিস / কনসাইনমেন্ট', 'Second-hand / consignment'],
        ],
        'service' => [
            'salon_parlour' => ['সেলুন ও পার্লার', 'Salon and parlour'],
            'spa_massage' => ['স্পা / ম্যাসাজ', 'Spa / massage'],
            'gym_fitness' => ['জিম ও ফিটনেস', 'Gym and fitness'],
            'laundry' => ['লন্ড্রি ও ড্রাই ক্লিনিং', 'Laundry and dry cleaning'],
            'tailor' => ['দর্জি', 'Tailor'],
            'repair_mobile_electronics' => ['মোবাইল ও ইলেকট্রনিক্স মেরামত', 'Mobile and electronics repair'],
            'repair_watch_shoe_key' => ['ঘড়ি-জুতা মেরামত / চাবি', 'Watch and shoe repair / keys'],
            'workshop_welding' => ['ওয়ার্কশপ / ওয়েল্ডিং', 'Workshop / welding'],
            'car_wash' => ['কার ওয়াশ', 'Car wash'],
            'diagnostic_clinic' => ['ডায়াগনস্টিক / ক্লিনিক', 'Diagnostic centre / clinic'],
            'dental_clinic' => ['দাঁতের ক্লিনিক', 'Dental clinic'],
            'vet_clinic' => ['পশু ক্লিনিক', 'Veterinary clinic'],
            'physiotherapy' => ['ফিজিওথেরাপি', 'Physiotherapy'],
            'hospital_cash_counter' => ['হাসপাতালের ক্যাশ কাউন্টার', 'Hospital cash counter'],
            'coaching_school_fee' => ['কোচিং / স্কুলের ফি', 'Coaching / school fees'],
            'printing_press' => ['ছাপাখানা / ডিজিটাল প্রিন্ট', 'Printing press / digital print'],
            'rental' => ['ভাড়ার ব্যবসা', 'Rental business'],
            'courier_parcel' => ['কুরিয়ার / পার্সেল', 'Courier / parcel'],
            'travel_agency' => ['ট্রাভেল এজেন্সি', 'Travel agency'],
            'ticketing_entertainment' => ['টিকিট ও বিনোদন', 'Tickets and entertainment'],
            'cyber_cafe_gaming' => ['সাইবার ক্যাফে / গেমিং', 'Cyber café / gaming'],
            'parking' => ['পার্কিং', 'Parking'],
            'hotel_guesthouse' => ['হোটেল ও গেস্টহাউস', 'Hotel and guesthouse'],
            'petrol_pump' => ['পেট্রল পাম্প', 'Petrol pump'],
            'mill_grinding' => ['ধান-গম ভাঙানো / মসলা মিল', 'Grain and spice mill'],
            'cold_storage_warehouse' => ['কোল্ড স্টোরেজ / গুদাম ভাড়া', 'Cold storage / warehouse rent'],
            'mobile_banking_agent' => ['মোবাইল ব্যাংকিং এজেন্ট', 'Mobile banking agent'],
            'utility_bill_collection' => ['বিদ্যুৎ-গ্যাস-পানির বিল সংগ্রহ', 'Utility bill collection'],
        ],
        'special' => [
            'wholesale_depot' => ['পাইকারি / ডিপো / ডিলার', 'Wholesale / depot / dealer'],
            'canteen_factory_shop' => ['ক্যান্টিন / কারখানার দোকান', 'Canteen / factory shop'],
            'fair_exhibition' => ['মেলা ও প্রদর্শনী', 'Fair and exhibition'],
            'self_checkout_kiosk' => ['নিজে-বিল-করা কিয়স্ক', 'Self-checkout kiosk'],
            'van_hawker' => ['ভ্যান / ফেরিওয়ালা', 'Van / hawker'],
            'online_pickup' => ['অনলাইন অর্ডারের পিকআপ', 'Online order pickup'],
            'franchise_chain' => ['ফ্র্যাঞ্চাইজি / চেইন', 'Franchise / chain'],
            'donation_counter' => ['দান / চাঁদা কাউন্টার', 'Donation counter'],
            'airport_lounge' => ['এয়ারপোর্ট / লাউঞ্জ', 'Airport / lounge'],
        ],
        'food' => [
            'restaurant' => ['রেস্টুরেন্ট', 'Restaurant'],
            'cafe' => ['ক্যাফে', 'Café'],
            'fast_food' => ['ফাস্টফুড', 'Fast food'],
            'food_court' => ['ফুড কোর্ট', 'Food court'],
            'catering' => ['ক্যাটারিং', 'Catering'],
            'cake_dessert' => ['কেক ও ডেজার্ট', 'Cake and dessert'],
        ],
    ];

    /**
     * ধরন অনুযায়ী বিলের সারির ঘর — নমুনা s6-এর উদাহরণ; বাকি ধরনের ঘর পরের ধাপের প্যাকে (ধাপ ৭–৯) সেটিং থেকে যোগ হবে।
     * ঘর: [চাবি, বাংলা, English, ধরন, বাধ্যতামূলক?, একক|null, বাছাই|null, Alt-কী|null, রসিদে?]
     * ধরন: text · number · choice · date · serial · measure
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: ?string, 6: ?list<string>, 7: ?string, 8: bool}>>
     */
    public const FIELDS = [
        'electronics' => [
            ['serial', 'সিরিয়াল', 'Serial number', 'serial', true, null, null, 'Alt+I', true],
            ['warranty_months', 'ওয়ারেন্টি (মাস)', 'Warranty (months)', 'number', false, 'মাস', null, null, true],
            ['colour', 'রং', 'Colour', 'text', false, null, null, null, false],
        ],
        'mobile_phone' => [
            ['imei', 'IMEI', 'IMEI', 'serial', true, null, null, 'Alt+I', true],
            ['warranty_months', 'ওয়ারেন্টি (মাস)', 'Warranty (months)', 'number', false, 'মাস', null, null, true],
            ['colour', 'রং', 'Colour', 'text', false, null, null, null, false],
        ],
        'door' => [
            ['size', 'উচ্চতা × প্রস্থ', 'Height × width', 'measure', true, 'ফুট', null, 'Alt+M', true],
            ['thickness', 'পুরুত্ব', 'Thickness', 'measure', false, 'ইঞ্চি', null, null, true],
            ['hinge_side', 'খোলার দিক', 'Opening side', 'choice', true, null, ['ডানে', 'বামে'], null, true],
            ['finish', 'ফিনিশ', 'Finish', 'text', false, null, null, null, true],
            ['make_date', 'তৈরির তারিখ', 'Ready date', 'date', false, null, null, null, true],
        ],
        'tin_sheet' => [
            ['gauge', 'গেজ / পুরুত্ব', 'Gauge / thickness', 'measure', true, 'মিমি', null, null, true],
            ['length', 'দৈর্ঘ্য', 'Length', 'measure', true, 'ফুট', null, null, true],
            ['colour', 'রং', 'Colour', 'text', false, null, null, null, true],
        ],
        'hardware' => [
            ['cut_length', 'মেপে কাটা', 'Cut to length', 'measure', false, 'ফুট', null, 'Alt+U', true],
            ['batch', 'ব্যাচ', 'Batch', 'text', false, null, null, null, false],
        ],
        'sweets' => [
            ['weight', 'ওজন বা পিস', 'Weight or pieces', 'measure', true, 'কেজি', null, 'Alt+W', true],
            ['boxes', 'বাক্স', 'Boxes', 'number', false, 'টি', null, null, true],
            ['order_date', 'অগ্রিম অর্ডারের তারিখ', 'Advance order date', 'date', false, null, null, null, true],
        ],
        'stationery' => [
            ['school_set', 'স্কুলের তালিকার সেট', 'School list set', 'text', false, null, null, null, false],
            ['copy_pages', 'ফটোকপির পাতা', 'Photocopy pages', 'number', false, 'পাতা', null, null, true],
        ],
        'garment' => [
            ['size', 'সাইজ', 'Size', 'text', true, null, null, null, true],
            ['colour', 'রং', 'Colour', 'text', true, null, null, null, true],
            ['style_code', 'স্টাইল কোড', 'Style code', 'text', false, null, null, null, false],
            ['alteration', 'অল্টার', 'Alteration', 'text', false, null, null, null, true],
        ],
        'pharmacy' => [
            ['batch', 'ব্যাচ', 'Batch', 'text', true, null, null, null, true],
            ['expiry', 'মেয়াদ', 'Expiry', 'date', true, null, null, null, true],
            ['prescription', 'প্রেসক্রিপশন', 'Prescription', 'text', false, null, null, 'Alt+R', false],
            ['pharmacist_check', 'ফার্মাসিস্টের যাচাই', 'Pharmacist check', 'choice', false, null, ['হয়েছে', 'বাকি'], null, false],
        ],
        'gold_jewellery' => [
            ['weight_vori', 'ওজন (ভরি)', 'Weight (vori)', 'measure', true, 'ভরি', null, null, true],
            ['karat', 'ক্যারেট', 'Karat', 'choice', true, null, ['২৪', '২২', '২১', '১৮'], null, true],
            ['day_rate', 'দিনের দর', 'Day rate', 'number', false, '৳/ভরি', null, null, true],
            ['making_charge', 'মজুরি', 'Making charge', 'number', false, '৳', null, null, true],
        ],
    ];

    /** @return list<array{key: string, group: string, bn: string, en: string, sort: int}> */
    public static function rows(): array
    {
        $out = [];
        $sort = 0;
        foreach (self::KINDS as $group => $kinds) {
            foreach ($kinds as $key => [$bn, $en]) {
                $out[] = ['key' => $key, 'group' => $group, 'bn' => $bn, 'en' => $en, 'sort' => ++$sort];
            }
        }

        return $out;
    }
}
