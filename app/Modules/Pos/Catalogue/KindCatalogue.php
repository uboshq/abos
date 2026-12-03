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
     * ⭐ ঘরের অভিধান — প্রতিটা ঘর একবার সংজ্ঞায়িত, সব ধরন একই চাবি আর একই নাম ব্যবহার করে (NEXUS-এর সাথে এক চাবি)।
     * [বাংলা, English, ধরন, একক|null, বাছাই|null, Alt-কী|null, রসিদে?] · ধরন: text · number · choice · date · serial · measure
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: ?string, 4: ?list<string>, 5: ?string, 6: bool}>
     */
    public const FIELD_DEFS = [
        // সিরিয়াল ও ওয়ারেন্টি (ইঞ্জিন ১৭)
        'serial' => ['সিরিয়াল', 'Serial number', 'serial', null, null, 'Alt+I', true],
        'imei' => ['IMEI', 'IMEI', 'serial', null, null, 'Alt+I', true],
        'warranty_months' => ['ওয়ারেন্টি (মাস)', 'Warranty (months)', 'number', 'মাস', null, null, true],
        'colour' => ['রং', 'Colour', 'text', null, null, null, true],
        // সাইজ × রং (১৯)
        'size' => ['সাইজ', 'Size', 'text', null, null, null, true],
        'style_code' => ['স্টাইল কোড', 'Style code', 'text', null, null, null, false],
        'alteration' => ['অল্টার', 'Alteration', 'text', null, null, null, true],
        // মাপে অর্ডার (২০)
        'dimensions' => ['উচ্চতা × প্রস্থ', 'Height × width', 'measure', 'ফুট', null, 'Alt+M', true],
        'thickness' => ['পুরুত্ব', 'Thickness', 'measure', 'ইঞ্চি', null, null, true],
        'hinge_side' => ['খোলার দিক', 'Opening side', 'choice', null, ['ডানে', 'বামে'], null, true],
        'finish' => ['ফিনিশ', 'Finish', 'text', null, null, null, true],
        'make_date' => ['তৈরির তারিখ', 'Ready date', 'date', null, null, null, true],
        'advance_date' => ['অগ্রিম অর্ডারের তারিখ', 'Advance order date', 'date', null, null, null, true],
        'measurements' => ['মাপ (শরীর/জিনিস)', 'Measurements', 'text', null, null, null, true],
        'design_note' => ['নকশা / লেখা', 'Design / wording', 'text', null, null, null, true],
        // একক, ওজন, মাপে কাটা (১৫, ১৬)
        'gauge' => ['গেজ / পুরুত্ব', 'Gauge / thickness', 'measure', 'মিমি', null, null, true],
        'length' => ['দৈর্ঘ্য', 'Length', 'measure', 'ফুট', null, null, true],
        'cut_length' => ['মেপে কাটা', 'Cut to length', 'measure', 'ফুট', null, 'Alt+U', true],
        'weight' => ['ওজন', 'Weight', 'measure', 'কেজি', null, 'Alt+W', true],
        'area' => ['মাপ (বর্গফুট)', 'Area', 'measure', 'বর্গফুট', null, null, true],
        'volume' => ['পরিমাণ (ঘনফুট)', 'Volume', 'measure', 'ঘনফুট', null, null, true],
        'boxes' => ['বাক্স', 'Boxes', 'number', 'টি', null, null, true],
        'grade' => ['গ্রেড / মান', 'Grade', 'text', null, null, null, true],
        // ব্যাচ ও মেয়াদ (১৮), প্রেসক্রিপশন (২৯)
        'batch' => ['ব্যাচ', 'Batch', 'text', null, null, null, true],
        'expiry' => ['মেয়াদ', 'Expiry', 'date', null, null, null, true],
        'prescription' => ['প্রেসক্রিপশন', 'Prescription', 'text', null, null, 'Alt+R', false],
        'doctor' => ['ডাক্তার', 'Doctor', 'text', null, null, null, false],
        'pharmacist_check' => ['ফার্মাসিস্টের যাচাই', 'Pharmacist check', 'choice', null, ['হয়েছে', 'বাকি'], null, false],
        'eye_power' => ['চোখের পাওয়ার', 'Eye power', 'text', null, null, null, true],
        'patient_name' => ['রোগীর নাম', 'Patient name', 'text', null, null, null, true],
        // গহনার দর (৩০)
        'weight_vori' => ['ওজন (ভরি)', 'Weight (vori)', 'measure', 'ভরি', null, null, true],
        'karat' => ['ক্যারেট', 'Karat', 'choice', null, ['২৪', '২২', '২১', '১৮'], null, true],
        'day_rate' => ['দিনের দর', 'Day rate', 'number', '৳/ভরি', null, null, true],
        'making_charge' => ['মজুরি', 'Making charge', 'number', '৳', null, null, true],
        // জব কার্ড, যানবাহন (২১, ২২)
        'vehicle_no' => ['গাড়ির নম্বর', 'Vehicle number', 'text', null, null, 'Alt+V', true],
        'model_year' => ['মডেল ও সাল', 'Model and year', 'text', null, null, null, true],
        'odometer_km' => ['কত কিমি চলেছে', 'Odometer', 'number', 'কিমি', null, null, true],
        'job_card' => ['জব কার্ড নম্বর', 'Job card number', 'text', null, null, 'Alt+J', true],
        'staff' => ['কর্মী / মিস্ত্রি', 'Staff / mechanic', 'text', null, null, null, true],
        'item_condition' => ['জিনিসের অবস্থা', 'Condition', 'choice', null, ['নতুন', 'পুরনো · ভালো', 'মেরামতযোগ্য'], null, true],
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
        'empty_returned' => ['খালি ফেরত', 'Empty returned', 'choice', null, ['হ্যাঁ', 'না'], null, true],
        'cylinder_size' => ['সিলিন্ডারের মাপ', 'Cylinder size', 'choice', null, ['১২ কেজি', '৩৫ কেজি', '৪৫ কেজি'], null, true],
        'hours' => ['সময় (ঘণ্টা)', 'Hours', 'number', 'ঘণ্টা', null, null, true],
        'meter_start' => ['মিটার শুরু', 'Meter start', 'number', null, null, null, true],
        'meter_end' => ['মিটার শেষ', 'Meter end', 'number', null, null, null, true],
        'nozzle' => ['নজল / পাম্প', 'Nozzle / pump', 'text', null, null, null, true],
        'room_no' => ['রুম নম্বর', 'Room number', 'text', null, null, null, true],
        'nights' => ['রাত', 'Nights', 'number', 'রাত', null, null, true],
        // কমিশন, কনসাইনমেন্ট (৩১)
        'consignor' => ['মালের মালিক (কনসাইনমেন্ট)', 'Consignor', 'text', null, null, null, false],
        'referrer' => ['রেফার করেছেন (কমিশন)', 'Referred by (commission)', 'text', null, null, null, false],
        // এজেন্ট, বিল সংগ্রহ, কুরিয়ার (৩২), টিকিট (৩৩)
        'account_no' => ['গ্রাহকের হিসাব / বিল নম্বর', 'Account / bill number', 'text', null, null, null, true],
        'trx_ref' => ['লেনদেন নম্বর', 'Transaction reference', 'text', null, null, null, true],
        'parcel_no' => ['পার্সেল নম্বর', 'Parcel number', 'text', null, null, null, true],
        'destination' => ['গন্তব্য', 'Destination', 'text', null, null, null, true],
        'seat' => ['আসন / স্লট', 'Seat / slot', 'text', null, null, null, true],
        'event_time' => ['শো / যাত্রার সময়', 'Show / departure time', 'text', null, null, null, true],
        'passport_no' => ['পাসপোর্ট নম্বর', 'Passport number', 'text', null, null, null, true],
        // অন্যান্য
        'currency' => ['মুদ্রা', 'Currency', 'choice', null, ['BDT', 'USD', 'EUR', 'GBP', 'SAR', 'INR'], null, true],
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
     * ⭐ প্রতিটা ধরনের ঘর — ১০৪টাই (মালিক, ৪ ডিসেম্বর ২০২৬: "১০৪টি তালিকা সব করো")। `*` = বাধ্যতামূলক (খালি থাকলে বিল হবে না)।
     * ⓘ কোনো ধরনে ঘর না থাকলে (`[]`) সেই দোকানের পণ্য সাধারণ পণ্যের মতো বিক্রি হয় — বাড়তি কিছু চায় না।
     *
     * @var array<string, list<string>>
     */
    public const KIND_FIELDS = [
        // মুদি ও খাবারের দোকান
        'supershop' => ['weight', 'expiry'],
        'sweets' => ['weight*', 'boxes', 'advance_date'],
        'bakery' => ['expiry', 'advance_date', 'design_note'],
        'fish_meat' => ['weight*', 'grade'],
        'poultry_live' => ['weight*', 'grade'],
        'fruit_veg' => ['weight*', 'grade'],
        'dairy_farm' => ['weight', 'expiry*'],
        'organic' => ['weight', 'batch', 'expiry*'],
        'betel_cigarette' => [],
        'water_jar' => ['empty_returned*', 'deposit', 'member_no'],
        'crockery' => ['colour', 'item_condition'],
        // কাপড়, সাজ ও শখ
        'garment' => ['size*', 'colour*', 'style_code', 'alteration'],
        'shoes' => ['size*', 'colour*', 'style_code'],
        'fabric_saree' => ['cut_length*', 'colour', 'style_code'],
        'bags_luggage' => ['colour', 'style_code', 'warranty_months'],
        'watch' => ['serial*', 'warranty_months'],
        'gold_jewellery' => ['weight_vori*', 'karat*', 'day_rate', 'making_charge'],
        'cosmetics' => ['batch', 'expiry*', 'colour'],
        'perfume_attar' => ['weight*', 'batch'],
        'toys_baby' => ['batch', 'expiry'],
        'sports_goods' => ['size', 'colour'],
        'musical_instruments' => ['serial*', 'warranty_months'],
        'handicraft' => ['design_note', 'advance_date', 'consignor'],
        'florist' => ['design_note', 'advance_date', 'delivery_address'],
        'duty_free_gift' => ['currency*', 'passport_no'],
        // ইলেকট্রনিক্স ও প্রযুক্তি
        'electronics' => ['serial*', 'warranty_months', 'colour', 'install_date'],
        'mobile_phone' => ['imei*', 'warranty_months', 'colour'],
        'computer_it' => ['serial*', 'warranty_months'],
        'camera_studio' => ['serial', 'warranty_months', 'slot_time'],
        'solar_ips_battery' => ['serial*', 'warranty_months', 'install_date', 'delivery_address'],
        'medical_equipment' => ['serial*', 'warranty_months', 'deposit', 'return_date'],
        // নির্মাণ ও ঘর
        'hardware' => ['cut_length', 'batch'],
        'electrical' => ['cut_length', 'warranty_months'],
        'door' => ['dimensions*', 'thickness', 'hinge_side*', 'finish', 'make_date'],
        'furniture' => ['dimensions', 'colour', 'finish', 'make_date', 'delivery_address'],
        'tin_sheet' => ['gauge*', 'length*', 'colour'],
        'rod_cement' => ['grade*', 'length', 'delivery_address'],
        'brick_sand_stone' => ['volume*', 'grade', 'delivery_address'],
        'timber' => ['volume*', 'grade'],
        'thai_glass_aluminium' => ['dimensions*', 'thickness', 'colour', 'install_date'],
        'tiles_sanitary' => ['area*', 'grade', 'batch*'],
        'paint' => ['colour*', 'batch'],
        'carpet_curtain' => ['area*', 'colour', 'install_date'],
        'lpg_cylinder' => ['cylinder_size*', 'empty_returned*', 'deposit'],
        // স্বাস্থ্য
        'pharmacy' => ['batch*', 'expiry*', 'prescription', 'pharmacist_check'],
        'homeo_ayurvedic_unani' => ['batch*', 'expiry*', 'prescription'],
        'veterinary_medicine' => ['batch*', 'expiry*', 'prescription'],
        'optical' => ['eye_power*', 'ready_date', 'doctor'],
        // যানবাহন ও সার্ভিসিং
        'motorcycle_parts' => ['serial', 'model_year', 'warranty_months', 'referrer'],
        'car_parts' => ['model_year*', 'warranty_months', 'referrer'],
        'bicycle' => ['serial*', 'warranty_months', 'size'],
        'tyre_battery' => ['serial*', 'warranty_months', 'vehicle_no'],
        'vehicle_service_motorcycle' => ['vehicle_no*', 'odometer_km', 'job_card', 'staff'],
        'vehicle_service_car' => ['vehicle_no*', 'model_year', 'odometer_km*', 'job_card', 'staff'],
        'vehicle_service_truck_bus' => ['vehicle_no*', 'odometer_km*', 'job_card', 'staff'],
        // কৃষি, বই ও অন্যান্য
        'agri_inputs_feed' => ['batch', 'expiry*', 'weight'],
        'nursery_seeds' => ['variety*', 'batch', 'expiry'],
        'pet_shop' => ['batch', 'expiry'],
        'stationery' => ['school_set', 'copy_pages'],
        'books_library' => ['return_date', 'member_no'],
        'second_hand_consignment' => ['consignor*', 'item_condition*'],
        // সেবা
        'salon_parlour' => ['staff*', 'slot_time'],
        'spa_massage' => ['staff*', 'slot_time', 'member_no'],
        'gym_fitness' => ['member_no*', 'period*'],
        'laundry' => ['ready_date*', 'item_condition'],
        'tailor' => ['measurements*', 'ready_date*', 'design_note'],
        'repair_mobile_electronics' => ['imei', 'item_condition*', 'job_card', 'ready_date'],
        'repair_watch_shoe_key' => ['item_condition', 'ready_date'],
        'workshop_welding' => ['job_card', 'measurements', 'ready_date'],
        'car_wash' => ['vehicle_no*', 'slot_time'],
        'diagnostic_clinic' => ['patient_name*', 'doctor', 'ready_date', 'referrer'],
        'dental_clinic' => ['patient_name*', 'doctor*', 'slot_time'],
        'vet_clinic' => ['patient_name*', 'doctor', 'slot_time'],
        'physiotherapy' => ['patient_name*', 'staff', 'slot_time'],
        'hospital_cash_counter' => ['patient_name*', 'doctor', 'room_no'],
        'coaching_school_fee' => ['student_id*', 'fee_month*'],
        'printing_press' => ['copy_pages*', 'dimensions', 'design_note', 'ready_date'],
        'rental' => ['deposit*', 'period*', 'return_date*'],
        'courier_parcel' => ['parcel_no*', 'destination*', 'weight*'],
        'travel_agency' => ['passport_no', 'destination*', 'event_time*', 'seat'],
        'ticketing_entertainment' => ['seat*', 'event_time*'],
        'cyber_cafe_gaming' => ['hours*', 'seat'],
        'parking' => ['vehicle_no*', 'hours*'],
        'hotel_guesthouse' => ['room_no*', 'nights*', 'period'],
        'petrol_pump' => ['nozzle*', 'meter_start*', 'meter_end*', 'vehicle_no'],
        'mill_grinding' => ['weight*'],
        'cold_storage_warehouse' => ['weight*', 'period*', 'deposit'],
        'mobile_banking_agent' => ['account_no*', 'trx_ref*'],
        'utility_bill_collection' => ['account_no*', 'fee_month*', 'trx_ref'],
        // বিশেষ কাউন্টার
        'wholesale_depot' => ['delivery_address', 'route'],
        'canteen_factory_shop' => ['employee_id*'],
        'fair_exhibition' => [],
        'self_checkout_kiosk' => [],
        'van_hawker' => ['route'],
        'online_pickup' => ['order_no*'],
        'franchise_chain' => [],
        'donation_counter' => ['donor_name*', 'purpose*'],
        'airport_lounge' => ['currency*', 'passport_no'],
        // খাবার — আলাদা রেস্টুরেন্ট পর্দা (টেবিল, KOT সেখানে)
        'restaurant' => [],
        'cafe' => [],
        'fast_food' => [],
        'food_court' => [],
        'catering' => ['event_date*', 'guests*', 'delivery_address'],
        'cake_dessert' => ['weight', 'design_note', 'advance_date*'],
    ];

    /**
     * মাইগ্রেশনের বীজ — ধরন => ঘরের পুরো সারি।
     *
     * @return array<string, list<array{key: string, bn: string, en: string, type: string, required: bool, unit: ?string, choices: ?list<string>, alt: ?string, on_receipt: bool}>>
     */
    public static function fields(): array
    {
        $out = [];
        foreach (self::KIND_FIELDS as $kind => $keys) {
            $out[$kind] = [];
            foreach ($keys as $raw) {
                $required = str_ends_with($raw, '*');
                $key = rtrim($raw, '*');
                [$bn, $en, $type, $unit, $choices, $alt, $onReceipt] = self::FIELD_DEFS[$key];
                $out[$kind][] = ['key' => $key, 'bn' => $bn, 'en' => $en, 'type' => $type, 'required' => $required,
                    'unit' => $unit, 'choices' => $choices, 'alt' => $alt, 'on_receipt' => $onReceipt];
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
