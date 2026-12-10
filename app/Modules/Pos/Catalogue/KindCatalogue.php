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
        'lifestyle' => ['bn' => 'কাপড়, সাজ ও শখ', 'en' => 'Fashion, beauty and hobby'],
        'tech' => ['bn' => 'ইলেকট্রনিক্স ও প্রযুক্তি', 'en' => 'Electronics and technology'],
        'building' => ['bn' => 'নির্মাণ ও ঘর', 'en' => 'Building and home'],
        'health' => ['bn' => 'স্বাস্থ্য', 'en' => 'Health'],
        'vehicle' => ['bn' => 'যানবাহন ও সার্ভিসিং', 'en' => 'Vehicles and servicing'],
        'other_shop' => ['bn' => 'কৃষি, বই ও অন্যান্য', 'en' => 'Agriculture, books and other'],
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
            'live_poultry' => ['মুরগি / জীবন্ত পশুপাখি', 'Poultry / live birds'],
            'fruit_veg' => ['ফল ও সবজি', 'Fruit and vegetables'],
            'dairy_farm_shop' => ['দুগ্ধ খামারের দোকান', 'Dairy farm shop'],
            'organic_food' => ['অর্গানিক / স্বাস্থ্য খাদ্য', 'Organic / health food'],
            'corner_shop' => ['সিগারেট-পান / ছোট মুদি', 'Betel and cigarette / corner shop'],
            'water_jar' => ['পানির জার', 'Water jars'],
            'crockery' => ['ক্রোকারিজ / গৃহস্থালি', 'Crockery / household'],
        ],
        'lifestyle' => [
            'fashion' => ['গার্মেন্ট / ফ্যাশন', 'Garments / fashion'],
            'footwear' => ['জুতা', 'Shoes'],
            'fabric_bolt' => ['কাপড়ের থান / শাড়ি-লুঙ্গি', 'Fabric / saree and lungi'],
            'bags_luggage' => ['ব্যাগ ও লাগেজ', 'Bags and luggage'],
            'watch' => ['ঘড়ি', 'Watches'],
            'jewellery' => ['সোনা ও গহনা', 'Gold and jewellery'],
            'cosmetics' => ['কসমেটিকস ও বিউটি', 'Cosmetics and beauty'],
            'perfume_attar' => ['আতর / পারফিউম', 'Attar / perfume'],
            'toys_baby' => ['খেলনা ও শিশুপণ্য', 'Toys and baby goods'],
            'sports_goods' => ['খেলার সামগ্রী', 'Sports goods'],
            'musical_instruments' => ['বাদ্যযন্ত্র', 'Musical instruments'],
            'handicrafts' => ['হস্তশিল্প / কারুশিল্প', 'Handicraft'],
            'florist' => ['ফুলের দোকান', 'Florist'],
            'duty_free_gift' => ['ডিউটি ফ্রি / উপহার', 'Duty free / gifts'],
        ],
        'tech' => [
            'electronics' => ['ইলেকট্রনিক্স', 'Electronics'],
            'mobile_phone' => ['মোবাইল ফোন ও এক্সেসরিজ', 'Mobile phones and accessories'],
            'computer_it' => ['কম্পিউটার ও আইটি', 'Computers and IT'],
            'camera_studio' => ['ক্যামেরা ও ফটো স্টুডিও', 'Cameras and photo studio'],
            'solar_ips' => ['সোলার / IPS / ব্যাটারি', 'Solar / IPS / batteries'],
            'medical_equipment' => ['সার্জিক্যাল / মেডিকেল যন্ত্র', 'Surgical / medical equipment'],
        ],
        'building' => [
            'hardware' => ['হার্ডওয়্যার', 'Hardware'],
            'electrical' => ['বৈদ্যুতিক সামগ্রী', 'Electrical goods'],
            'door' => ['দরজা', 'Doors'],
            'furniture' => ['আসবাবপত্র', 'Furniture'],
            'tin_sheet' => ['টিন / ঢেউটিন', 'Tin / corrugated sheet'],
            'rod_cement' => ['রড-সিমেন্ট', 'Rod and cement'],
            'bricks_sand' => ['ইট-বালি-পাথর', 'Brick, sand and stone'],
            'timber' => ['কাঠ / টিম্বার', 'Timber'],
            'thai_glass' => ['থাই গ্লাস ও অ্যালুমিনিয়াম', 'Thai glass and aluminium'],
            'tiles_sanitary' => ['টাইলস ও স্যানিটারি', 'Tiles and sanitary'],
            'paint' => ['রং / পেইন্ট', 'Paint'],
            'carpet_curtain' => ['কার্পেট / পর্দা', 'Carpets / curtains'],
            'lpg' => ['গ্যাস সিলিন্ডার (LPG)', 'Gas cylinders (LPG)'],
        ],
        'health' => [
            'pharmacy' => ['ফার্মেসি', 'Pharmacy'],
            'herbal_homeo' => ['হোমিওপ্যাথি / আয়ুর্বেদিক / ইউনানি', 'Homeopathy / Ayurvedic / Unani'],
            'vet_medicine' => ['পশু চিকিৎসার ওষুধ', 'Veterinary medicine'],
            'optical' => ['চশমা', 'Optical'],
        ],
        'vehicle' => [
            'motorcycle_parts' => ['মোটরসাইকেল ও যন্ত্রাংশ', 'Motorcycles and parts'],
            'car_parts' => ['গাড়ির যন্ত্রাংশ', 'Car parts'],
            'bicycle' => ['বাইসাইকেল', 'Bicycles'],
            'tyre_battery' => ['টায়ার ও ব্যাটারি', 'Tyres and batteries'],
            'vehicle_service_motorcycle' => ['মোটরসাইকেল সার্ভিসিং', 'Motorcycle servicing'],
            'vehicle_service_car' => ['কার সার্ভিসিং', 'Car servicing'],
            'vehicle_service_heavy' => ['ট্রাক-বাস সার্ভিসিং', 'Truck and bus servicing'],
        ],
        'other_shop' => [
            'agri_feed' => ['কৃষি উপকরণ ও পশুখাদ্য', 'Farm inputs and animal feed'],
            'nursery' => ['নার্সারি / গাছ ও বীজ', 'Nursery / plants and seeds'],
            'pet_shop' => ['পোষা প্রাণীর দোকান', 'Pet shop'],
            'stationery' => ['স্টেশনারি', 'Stationery'],
            'books' => ['বই ও লাইব্রেরি', 'Books and library'],
            'consignment' => ['পুরনো জিনিস / কনসাইনমেন্ট', 'Second-hand / consignment'],
        ],
        'service' => [
            'salon' => ['সেলুন ও পার্লার', 'Salon and parlour'],
            'spa' => ['স্পা / ম্যাসাজ', 'Spa / massage'],
            'gym' => ['জিম ও ফিটনেস', 'Gym and fitness'],
            'laundry' => ['লন্ড্রি ও ড্রাই ক্লিনিং', 'Laundry and dry cleaning'],
            'tailor' => ['দর্জি', 'Tailor'],
            'device_repair' => ['মোবাইল ও ইলেকট্রনিক্স মেরামত', 'Mobile and electronics repair'],
            'small_repair' => ['ঘড়ি-জুতা মেরামত / চাবি', 'Watch and shoe repair / keys'],
            'workshop' => ['ওয়ার্কশপ / ওয়েল্ডিং', 'Workshop / welding'],
            'car_wash' => ['কার ওয়াশ', 'Car wash'],
            'diagnostic' => ['ডায়াগনস্টিক / ক্লিনিক', 'Diagnostic centre / clinic'],
            'dental' => ['দাঁতের ক্লিনিক', 'Dental clinic'],
            'vet_clinic' => ['পশু ক্লিনিক', 'Veterinary clinic'],
            'physiotherapy' => ['ফিজিওথেরাপি', 'Physiotherapy'],
            'hospital_cash' => ['হাসপাতালের ক্যাশ কাউন্টার', 'Hospital cash counter'],
            'school_fees' => ['কোচিং / স্কুলের ফি', 'Coaching / school fees'],
            'printing' => ['ছাপাখানা / ডিজিটাল প্রিন্ট', 'Printing press / digital print'],
            'rental' => ['ভাড়ার ব্যবসা', 'Rental business'],
            'courier' => ['কুরিয়ার / পার্সেল', 'Courier / parcel'],
            'travel_agency' => ['ট্রাভেল এজেন্সি', 'Travel agency'],
            'tickets' => ['টিকিট ও বিনোদন', 'Tickets and entertainment'],
            'cyber_gaming' => ['সাইবার ক্যাফে / গেমিং', 'Cyber café / gaming'],
            'parking' => ['পার্কিং', 'Parking'],
            'hotel' => ['হোটেল ও গেস্টহাউস', 'Hotel and guesthouse'],
            'petrol_pump' => ['পেট্রল পাম্প', 'Petrol pump'],
            'grain_mill' => ['ধান-গম ভাঙানো / মসলা মিল', 'Grain and spice mill'],
            'cold_storage' => ['কোল্ড স্টোরেজ / গুদাম ভাড়া', 'Cold storage / warehouse rent'],
            'mobile_banking_agent' => ['মোবাইল ব্যাংকিং এজেন্ট', 'Mobile banking agent'],
            'bill_collection' => ['বিদ্যুৎ-গ্যাস-পানির বিল সংগ্রহ', 'Utility bill collection'],
        ],
        'special' => [
            'wholesale' => ['পাইকারি / ডিপো / ডিলার', 'Wholesale / depot / dealer'],
            'canteen' => ['ক্যান্টিন / কারখানার দোকান', 'Canteen / factory shop'],
            'fair_stall' => ['মেলা ও প্রদর্শনী', 'Fair and exhibition'],
            'self_checkout' => ['নিজে-বিল-করা কিয়স্ক', 'Self-checkout kiosk'],
            'van_sales' => ['ভ্যান / ফেরিওয়ালা', 'Van / hawker'],
            'online_pickup' => ['অনলাইন অর্ডারের পিকআপ', 'Online order pickup'],
            'franchise' => ['ফ্র্যাঞ্চাইজি / চেইন', 'Franchise / chain'],
            'donation' => ['দান / চাঁদা কাউন্টার', 'Donation counter'],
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
     * ⭐ ঘরের অভিধান — প্রতিটা ঘর একবার সংজ্ঞায়িত, সব ধরন একই চাবি আর একই নাম ব্যবহার করে। চাবি NEXUS-এর বীজের
     * (StartingPosKinds, ৪ ডিসেম্বর ২০২৬) সাথে এক; NEXUS যেখানে ঘর দেয়নি সেখানে ABOS-এর নিজের, একই ধাঁচে।
     * [বাংলা, English, ধরন, একক|null, বাছাই|null, Alt-কী|null, রসিদে?] · ধরন: text · number · choice · date · serial · measure
     * ⓘ বাছাই = [স্থায়ী কোড, English, বাংলা] — বিলে কোড জমা থাকে (NEXUS-এর একই কোড: LEFT/RIGHT, K22, KG12, YES/NO …), লেখা কেবল দেখানোর;
     *   ভাষা বা নাম বদলালেও পুরনো বিলের মান বদলায় না।
     * ⓘ একক ধরন অনুযায়ী বদলাতে পারে — KIND_FIELDS-এ `weight*@ভরি`।
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: ?string, 4: ?list<array{0: string, 1: string, 2: string}>, 5: ?string, 6: bool}>
     */
    public const FIELD_DEFS = [
        // সিরিয়াল ও ওয়ারেন্টি (ইঞ্জিন ১৭)
        'serial' => ['সিরিয়াল নম্বর', 'Serial no.', 'serial', null, null, 'Alt+I', true],
        'imei' => ['IMEI', 'IMEI', 'serial', null, null, 'Alt+I', true],
        'imei_2' => ['দ্বিতীয় IMEI', 'Second IMEI', 'serial', null, null, null, true],
        'frame_no' => ['ফ্রেম নম্বর', 'Frame no.', 'serial', null, null, 'Alt+I', true],
        'part_no' => ['পার্ট নম্বর', 'Part no.', 'text', null, null, null, true],
        'fits_model' => ['যে গাড়িতে লাগে', 'Fits model', 'text', null, null, null, true],
        'old_returned' => ['পুরনোটা ফেরত', 'Old one returned', 'choice', null, [['YES', 'Yes', 'হ্যাঁ'], ['NO', 'No', 'না']], null, true],
        'warranty_months' => ['ওয়ারেন্টি (মাস)', 'Warranty (months)', 'number', 'মাস', null, null, true],
        'colour' => ['রং', 'Colour', 'text', null, null, null, true],
        // সাইজ × রং (১৯)
        'size' => ['সাইজ', 'Size', 'text', null, null, 'Alt+S', true],
        'style_code' => ['স্টাইল কোড', 'Style code', 'text', null, null, null, false],
        'alteration' => ['অল্টার', 'Alteration', 'text', null, null, null, true],
        // মাপে অর্ডার (২০) — উচ্চতা আর প্রস্থ আলাদা সংখ্যা, যাতে পরে বর্গফুটে দাম ধরা যায় (NEXUS)
        'height' => ['উচ্চতা', 'Height', 'measure', 'ফুট', null, null, true],
        'width' => ['প্রস্থ', 'Width', 'measure', 'ফুট', null, null, true],
        'thickness' => ['পুরুত্ব', 'Thickness', 'measure', 'ইঞ্চি', null, null, true],
        'hinge_side' => ['খোলার দিক', 'Opens to', 'choice', null, [['LEFT', 'Left', 'বামে'], ['RIGHT', 'Right', 'ডানে']], 'Alt+H', true],
        'finish' => ['ফিনিশ', 'Finish', 'choice', null, [['VARNISH', 'Varnish', 'বার্নিশ'], ['PAINT', 'Paint', 'রং'], ['LAMINATE', 'Laminate', 'ল্যামিনেট'], ['RAW', 'Unfinished', 'কাঁচা']], null, true],
        'glass_mm' => ['গ্লাসের পুরুত্ব', 'Glass thickness', 'number', 'মিমি', null, null, true],
        'make_date' => ['তৈরির তারিখ', 'Ready date', 'date', null, null, null, true],
        'advance_date' => ['অগ্রিম অর্ডারের তারিখ', 'Advance order date', 'date', null, null, null, true],
        'measurements' => ['মাপ (শরীর/জিনিস)', 'Measurements', 'text', null, null, null, true],
        'design_note' => ['নকশা / লেখা', 'Design / wording', 'text', null, null, null, true],
        'cake_message' => ['কেকের লেখা', 'Message on the cake', 'text', null, null, null, true],
        // একক, ওজন, মাপে কাটা (১৫, ১৬)
        'gauge' => ['গেজ / পুরুত্ব', 'Gauge', 'number', 'মিমি', null, 'Alt+G', true],
        'length' => ['দৈর্ঘ্য', 'Length', 'measure', 'ফুট', null, null, true],
        'cut_length' => ['মেপে কাটা', 'Cut to length', 'measure', 'ফুট', null, 'Alt+L', true],
        'weight' => ['ওজন', 'Weight', 'measure', 'কেজি', null, 'Alt+W', true],
        'area' => ['মাপ (বর্গফুট)', 'Area', 'measure', 'বর্গফুট', null, null, true],
        'volume' => ['পরিমাণ (ঘনফুট)', 'Volume', 'measure', 'ঘনফুট', null, null, true],
        'boxes' => ['বাক্স', 'Boxes', 'number', 'টি', null, null, true],
        'grade' => ['গ্রেড', 'Grade', 'choice', null, [['G60', '60 grade', '৬০ গ্রেড'], ['G72', '72.5 grade', '৭২.৫ গ্রেড'], ['G500W', '500W', '৫০০W']], null, true],
        'wood_type' => ['কাঠের ধরন', 'Wood', 'text', null, null, null, true],
        'truck_no' => ['ট্রাক নম্বর', 'Truck no.', 'text', null, null, null, true],
        // ব্যাচ ও মেয়াদ (১৮), প্রেসক্রিপশন (২৯ — প্রেসক্রিপশন নিজে পণ্যের চিহ্ন, ধরনের ঘর নয়)
        'batch' => ['ব্যাচ', 'Batch', 'text', null, null, 'Alt+B', true],
        'expiry' => ['মেয়াদ', 'Expiry', 'date', null, null, null, true],
        'doctor' => ['ডাক্তার', 'Doctor', 'text', null, null, null, false],
        'power_right' => ['ডান চোখের পাওয়ার', 'Right eye', 'text', null, null, null, true],
        'power_left' => ['বাম চোখের পাওয়ার', 'Left eye', 'text', null, null, null, true],
        'patient_name' => ['রোগীর নাম', 'Patient name', 'text', null, null, null, true],
        // গহনার দর (৩০)
        'karat' => ['ক্যারেট', 'Karat', 'choice', null, [['K18', '18 K', '১৮ ক্যারেট'], ['K21', '21 K', '২১ ক্যারেট'], ['K22', '22 K', '২২ ক্যারেট'], ['K24', '24 K', '২৪ ক্যারেট']], null, true],
        'day_rate' => ['দিনের দর', 'Day rate', 'number', '৳/ভরি', null, null, true],
        'making_charge' => ['মজুরি', 'Making charge', 'number', '৳', null, null, true],
        // জব কার্ড, যানবাহন (২১, ২২)
        'reg_no' => ['রেজিস্ট্রেশন নম্বর', 'Registration no.', 'text', null, null, 'Alt+V', true],
        'vehicle_no' => ['গাড়ির নম্বর', 'Vehicle no.', 'text', null, null, null, true],
        'odometer' => ['কত কিমি চলেছে', 'Odometer', 'measure', 'কিমি', null, null, true],
        'job_card' => ['জব কার্ড নম্বর', 'Job card number', 'text', null, null, 'Alt+J', true],
        'staff' => ['কর্মী / মিস্ত্রি', 'Staff / mechanic', 'text', null, null, null, true],
        'item_condition' => ['জিনিসের অবস্থা', 'Condition', 'choice', null, [['NEW', 'New', 'নতুন'], ['USED_GOOD', 'Used, good', 'পুরনো · ভালো'], ['REPAIRABLE', 'Needs repair', 'মেরামতযোগ্য']], null, true],
        'ready_date' => ['দেওয়ার তারিখ', 'Ready by', 'date', null, null, null, true],
        // ডেলিভারি ও লাগানো (২৪)
        'install_date' => ['লাগানোর তারিখ', 'Installation date', 'date', null, null, null, true],
        'delivery_address' => ['পৌঁছানোর ঠিকানা', 'Delivery address', 'text', null, null, null, true],
        // বুকিং, সদস্যপদ, ভাড়া, সময়/মিটার (২৫–২৮)
        'slot_time' => ['সময় / স্লট', 'Time slot', 'text', null, null, null, true],
        'member_no' => ['সদস্য নম্বর', 'Member number', 'text', null, null, null, true],
        'period' => ['মেয়াদ (থেকে–পর্যন্ত)', 'Period (from–to)', 'text', null, null, null, true],
        'deposit' => ['জামানত', 'Deposit', 'number', '৳', null, null, true],
        'return_date' => ['ফেরতের তারিখ', 'Return date', 'date', null, null, null, true],
        'empty_returned' => ['খালি সিলিন্ডার ফেরত', 'Empty cylinder returned', 'choice', null, [['YES', 'Yes', 'হ্যাঁ'], ['NO', 'No', 'না']], null, true],
        'jar_returned' => ['খালি জার ফেরত', 'Empty jar returned', 'choice', null, [['YES', 'Yes', 'হ্যাঁ'], ['NO', 'No', 'না']], null, true],
        'cylinder_size' => ['সিলিন্ডারের মাপ', 'Cylinder', 'choice', null, [['KG12', '12 kg', '১২ কেজি'], ['KG35', '35 kg', '৩৫ কেজি'], ['KG45', '45 kg', '৪৫ কেজি']], null, true],
        'hours' => ['সময় (ঘণ্টা)', 'Hours', 'number', 'ঘণ্টা', null, null, true],
        'meter_start' => ['মিটার শুরু', 'Meter start', 'number', null, null, null, true],
        'meter_end' => ['মিটার শেষ', 'Meter end', 'number', null, null, null, true],
        'nozzle' => ['নজল', 'Nozzle', 'text', null, null, null, true],
        'room_no' => ['রুম নম্বর', 'Room number', 'text', null, null, null, true],
        'nights' => ['রাত', 'Nights', 'number', 'রাত', null, null, true],
        // কমিশন, কনসাইনমেন্ট (৩১)
        'consignor' => ['মালের মালিক (কনসাইনমেন্ট)', 'Consignor', 'text', null, null, null, false],
        'referrer' => ['রেফার করেছেন (কমিশন)', 'Referred by (commission)', 'text', null, null, null, false],
        // এজেন্ট, বিল সংগ্রহ, কুরিয়ার (৩২), টিকিট (৩৩)
        'account_no' => ['গ্রাহক / হিসাব নম্বর', 'Customer / account no.', 'text', null, null, null, true],
        'trx_id' => ['লেনদেন নম্বর (TrxID)', 'Transaction ID', 'text', null, null, null, true],
        'tracking_no' => ['ট্র্যাকিং নম্বর', 'Tracking no.', 'text', null, null, null, true],
        'destination' => ['গন্তব্য', 'Destination', 'text', null, null, null, true],
        'seat' => ['আসন / স্লট', 'Seat / slot', 'text', null, null, null, true],
        'event_time' => ['শো / যাত্রার সময়', 'Show / departure time', 'text', null, null, null, true],
        'passport_no' => ['পাসপোর্ট নম্বর', 'Passport number', 'text', null, null, null, true],
        // অন্যান্য
        'currency' => ['মুদ্রা', 'Currency', 'choice', null, [['BDT', 'Taka', 'টাকা'], ['USD', 'US dollar', 'মার্কিন ডলার'], ['EUR', 'Euro', 'ইউরো'], ['GBP', 'Pound', 'পাউন্ড'], ['SAR', 'Riyal', 'রিয়াল'], ['INR', 'Rupee', 'রুপি']], null, true],
        'student_id' => ['ছাত্রের আইডি', 'Student ID', 'text', null, null, null, true],
        'fee_month' => ['কোন মাসের ফি', 'Fee month', 'text', null, null, null, true],
        'school_set' => ['স্কুলের তালিকার সেট', 'School list set', 'text', null, null, null, false],
        'copy_pages' => ['পাতা', 'Pages', 'number', 'পাতা', null, null, true],
        'variety' => ['জাত', 'Variety', 'text', null, null, null, true],
        'order_no' => ['অনলাইন অর্ডার নম্বর', 'Online order number', 'text', null, null, null, true],
        'employee_id' => ['কর্মীর আইডি', 'Employee ID', 'text', null, null, null, true],
        'route' => ['রুট / এলাকা', 'Route / area', 'text', null, null, null, false],
        'donor_name' => ['দাতার নাম', 'Donor name', 'text', null, null, null, true],
        'purpose' => ['উদ্দেশ্য', 'Purpose', 'text', null, null, null, true],
        'guests' => ['অতিথি সংখ্যা', 'Guests', 'number', 'জন', null, null, true],
        'event_date' => ['অনুষ্ঠানের তারিখ', 'Event date', 'date', null, null, null, true],
    ];

    /**
     * ⭐ প্রতিটা ধরনের ঘর — ১০৪টাই (মালিক, ৪ ডিসেম্বর ২০২৬: "১০৪টি তালিকা সব করো … লাগলে NEXUS-এর coordinator-এর পরামর্শ নাও")।
     * `*` = বাধ্যতামূলক · `@একক` = এই ধরনে আলাদা একক। NEXUS যে ৪০টার মতো ধরনে ঘর দিয়েছে তার সব ঘর একই চাবি আর একই
     * বাধ্যতামূলকতায় আছে (সুপারশপে ঘর নেই — ওজন পণ্য ধরে, ধরন ধরে নয়; প্রেসক্রিপশন পণ্যের চিহ্ন); কিছু ধরনে ABOS বাড়তি
     * ঐচ্ছিক ঘর রাখে (ওয়ারেন্টি, লাগানোর তারিখ …); বাকি ধরনগুলো ABOS-এর, একই চাবির ধাঁচে।
     * ⓘ কোনো ধরনে ঘর না থাকলে (`[]`) সেই দোকানের পণ্য সাধারণ পণ্যের মতো বিক্রি হয়।
     *
     * @var array<string, list<string>>
     */
    public const KIND_FIELDS = [
        // মুদি ও খাবারের দোকান
        'supershop' => [],
        'sweets' => ['weight', 'boxes', 'advance_date'],
        'bakery' => ['cake_message', 'advance_date', 'expiry'],
        'fish_meat' => ['weight*'],
        'live_poultry' => ['weight*'],
        'fruit_veg' => ['weight'],
        'dairy_farm_shop' => ['expiry', 'member_no'],
        'organic_food' => ['batch', 'expiry*'],
        'corner_shop' => [],
        'water_jar' => ['jar_returned*', 'deposit', 'member_no'],
        'crockery' => ['colour'],
        // কাপড়, সাজ ও শখ
        'fashion' => ['size*', 'colour*', 'style_code', 'alteration'],
        'footwear' => ['size*', 'colour'],
        'fabric_bolt' => ['length*@গজ', 'colour'],
        'bags_luggage' => ['colour'],
        'watch' => ['serial', 'warranty_months'],
        'jewellery' => ['weight*@ভরি', 'karat*', 'day_rate', 'making_charge'],
        'cosmetics' => ['batch', 'expiry*'],
        'perfume_attar' => ['volume*@মিলি'],
        'toys_baby' => [],
        'sports_goods' => ['size', 'colour'],
        'musical_instruments' => ['serial*', 'warranty_months'],
        'handicrafts' => ['design_note', 'consignor'],
        'florist' => ['design_note', 'advance_date', 'delivery_address'],
        'duty_free_gift' => ['currency*', 'passport_no'],
        // ইলেকট্রনিক্স ও প্রযুক্তি
        'electronics' => ['serial*', 'warranty_months', 'install_date'],
        'mobile_phone' => ['imei*', 'imei_2', 'colour'],
        'computer_it' => ['serial*', 'warranty_months'],
        'camera_studio' => ['serial', 'job_card', 'slot_time'],
        'solar_ips' => ['serial*', 'warranty_months', 'install_date'],
        'medical_equipment' => ['serial*', 'deposit', 'return_date'],
        // নির্মাণ ও ঘর
        'hardware' => ['cut_length'],
        'electrical' => ['cut_length@মিটার'],
        'door' => ['height*', 'width*', 'thickness', 'hinge_side*', 'finish'],
        'furniture' => ['height', 'width', 'colour', 'make_date', 'delivery_address'],
        'tin_sheet' => ['gauge*', 'length*', 'colour'],
        'rod_cement' => ['grade', 'truck_no'],
        'bricks_sand' => ['volume*', 'truck_no'],
        'timber' => ['wood_type*', 'volume*'],
        'thai_glass' => ['height*', 'width*', 'glass_mm'],
        'tiles_sanitary' => ['area', 'batch*'],
        'paint' => ['colour*', 'batch'],
        'carpet_curtain' => ['area*'],
        'lpg' => ['cylinder_size*', 'empty_returned*', 'deposit'],
        // স্বাস্থ্য
        'pharmacy' => ['batch*', 'expiry*'],
        'herbal_homeo' => ['batch', 'expiry'],
        'vet_medicine' => ['batch*', 'expiry*'],
        'optical' => ['power_right', 'power_left', 'ready_date', 'doctor'],
        // যানবাহন ও সার্ভিসিং
        'motorcycle_parts' => ['part_no', 'serial', 'warranty_months'],
        'car_parts' => ['part_no', 'fits_model', 'referrer'],
        'bicycle' => ['frame_no*', 'warranty_months'],
        'tyre_battery' => ['serial*', 'old_returned', 'warranty_months'],
        'vehicle_service_motorcycle' => ['reg_no*', 'odometer*', 'job_card', 'staff'],
        'vehicle_service_car' => ['reg_no*', 'odometer*', 'job_card', 'staff'],
        'vehicle_service_heavy' => ['reg_no*', 'odometer*', 'job_card', 'staff'],
        // কৃষি, বই ও অন্যান্য
        'agri_feed' => ['batch', 'expiry*'],
        'nursery' => ['variety'],
        'pet_shop' => ['batch', 'expiry'],
        'stationery' => ['school_set', 'copy_pages'],
        'books' => ['return_date', 'member_no'],
        'consignment' => ['consignor*', 'item_condition*'],
        // সেবা
        'salon' => ['staff*', 'slot_time'],
        'spa' => ['staff*', 'slot_time', 'member_no'],
        'gym' => ['member_no*', 'period*'],
        'laundry' => ['ready_date*', 'item_condition'],
        'tailor' => ['measurements*', 'ready_date*', 'design_note'],
        'device_repair' => ['serial*', 'item_condition*', 'job_card', 'ready_date'],
        'small_repair' => ['item_condition', 'ready_date'],
        'workshop' => ['job_card', 'measurements', 'ready_date'],
        'car_wash' => ['reg_no*', 'slot_time'],
        'diagnostic' => ['patient_name*', 'doctor', 'ready_date', 'referrer'],
        'dental' => ['patient_name*', 'doctor*', 'slot_time'],
        'vet_clinic' => ['patient_name*', 'doctor', 'slot_time'],
        'physiotherapy' => ['patient_name*', 'staff', 'slot_time'],
        'hospital_cash' => ['patient_name*', 'doctor', 'room_no'],
        'school_fees' => ['student_id*', 'fee_month*'],
        'printing' => ['size*', 'copy_pages', 'design_note', 'ready_date'],
        'rental' => ['deposit*', 'period*', 'return_date*'],
        'courier' => ['tracking_no*', 'weight*', 'destination'],
        'travel_agency' => ['passport_no', 'destination*', 'event_time*', 'seat'],
        'tickets' => ['seat*', 'event_time*'],
        'cyber_gaming' => ['hours*', 'seat'],
        'parking' => ['vehicle_no*', 'hours'],
        'hotel' => ['room_no*', 'nights*', 'period'],
        'petrol_pump' => ['nozzle*', 'vehicle_no', 'meter_start', 'meter_end'],
        'grain_mill' => ['weight*'],
        'cold_storage' => ['weight*', 'period*', 'deposit'],
        'mobile_banking_agent' => ['trx_id*', 'account_no'],
        'bill_collection' => ['account_no*', 'fee_month', 'trx_id'],
        // বিশেষ কাউন্টার
        'wholesale' => ['delivery_address', 'route'],
        'canteen' => ['employee_id'],
        'fair_stall' => [],
        'self_checkout' => [],
        'van_sales' => ['route'],
        'online_pickup' => ['order_no*'],
        'franchise' => [],
        'donation' => ['donor_name', 'purpose*'],
        'airport_lounge' => ['currency*', 'passport_no'],
        // খাবার — আলাদা রেস্টুরেন্ট পর্দা (টেবিল, KOT সেখানে)
        'restaurant' => [],
        'cafe' => [],
        'fast_food' => [],
        'food_court' => [],
        'catering' => ['event_date*', 'guests*', 'delivery_address'],
        'cake_dessert' => ['cake_message', 'weight', 'advance_date*'],
    ];

    /**
     * মাইগ্রেশনের বীজ — ধরন => ঘরের পুরো সারি।
     *
     * @return array<string, list<array{key: string, bn: string, en: string, type: string, required: bool, unit: ?string, choices: ?list<array{0: string, 1: string, 2: string}>, alt: ?string, on_receipt: bool}>>
     */
    public static function fields(): array
    {
        $out = [];
        foreach (self::KIND_FIELDS as $kind => $keys) {
            $out[$kind] = [];
            foreach ($keys as $raw) {
                [$head, $unitOverride] = array_pad(explode('@', $raw, 2), 2, null);
                $required = str_ends_with($head, '*');
                $key = rtrim($head, '*');
                [$bn, $en, $type, $unit, $choices, $alt, $onReceipt] = self::FIELD_DEFS[$key];
                $out[$kind][] = ['key' => $key, 'bn' => $bn, 'en' => $en, 'type' => $type, 'required' => $required,
                    'unit' => $unitOverride ?? $unit, 'choices' => $choices, 'alt' => $alt, 'on_receipt' => $onReceipt];
            }
        }

        return $out;
    }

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
