<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

/**
 * ⭐ পণ্যের ধরনের গ্রুপ — মালিক, ১৮ ডিসেম্বর ২০২৬: "গ্যাজেটের দোকানের জন্য … ইয়ারবাডস … হেডফোন … মাইক্রোফোন … টেম্পার গ্লাস …
 *   ওয়াচ গ্রুপ, বিভিন্ন ধরনের ঘড়ির ফিতা, এই টাইপের গ্রুপ"।
 *
 * ⓘ মাথার ক্যাটাগরি (`parent_id` ফাঁকা, নিজের মডেল নেই) আর তার নিচের ক্যাটাগরি; বাঁয়ের ছাঁকনিতে মাথা বাছলে নিচের সবগুলো আসে।
 * ⓘ ওষুধের গ্রুপ ক্যাটাগরি নয়, মডেলের `drug_class` ([[GENERIC_CLASS]]) — একই শ্রেণিতে (অ্যান্টিবায়োটিক) কয়েকটা গ্রুপ থাকে।
 * ⓘ বসায় `platform:catalog-seed` ([[PlatformCatalogSeed::applyTypes()]]); যা বসানো আছে তা ছোঁয় না।
 */
final class StartingProductTypes
{
    /** @var list<array{0: string, 1: string, 2: string, 3: list<string>}> [মাথা ইংরেজি, বাংলা, দলের key, নিচের ক্যাটাগরি] */
    public const PARENTS = [
        ['Phones & Tablets', 'ফোন ও ট্যাবলেট', 'mobile', ['Smartphone', 'Feature Phone', 'Tablet']],
        ['Audio', 'অডিও — ইয়ারফোন, হেডফোন', 'gadget', ['Earbuds (TWS)', 'Neckband', 'Headphone', 'Wired Earphone', 'Bluetooth Speaker', 'Microphone', 'Audio Adapter / AUX', 'Earbuds Case']],
        ['Watch & Wearables', 'ঘড়ি ও পরিধেয়', 'gadget', ['Smartwatch', 'Fitness Band', 'Watch', 'Watch Strap', 'Smart Ring', 'Smart Tracker']],
        ['Phone Protection', 'ফোনের সুরক্ষা — গ্লাস, কভার', 'gadget', ['Screen Protector', 'Screen Film', 'Camera Lens Protector', 'Cover / Case', 'Wallet']],
        ['Charging & Power', 'চার্জিং ও পাওয়ার', 'gadget', ['Charger / Adapter', 'Cable', 'Power Bank', 'Car Charger', 'Wireless Charger', 'Power Strip / Extension']],
        ['Storage & Connectivity', 'মেমরি ও সংযোগ', 'gadget', ['Memory Card', 'Pen Drive', 'OTG / Hub', 'Router', 'Bluetooth Adapter / Card Reader']],
        ['Camera & Creator', 'ক্যামেরা ও কনটেন্ট', 'gadget', ['Tripod / Selfie Stick', 'Ring Light', 'Wi-Fi Camera', 'Action Camera', 'Gimbal', 'Phone Holder / Stand']],
        ['Computer & Gaming', 'কম্পিউটার ও গেমিং', 'gadget', ['Mouse / Keyboard', 'Gaming Accessories', 'Laptop Stand / Accessories', 'Stylus Pen', 'Presenter', 'Phone Cooler']],
        ['Home & Personal Care', 'ঘর ও ব্যক্তিগত যত্ন', 'gadget', ['Trimmer', 'Hair Dryer / Straightener', 'Mini Fan', 'Projector', 'TV Box / Streaming Stick', 'Smart Plug / Smart Home']],
    ];

    /** @var array<string, string> জেনেরিক → ওষুধের গ্রুপ */
    public const GENERIC_CLASS = [
        'Paracetamol' => 'Analgesic & Antipyretic',
        'Paracetamol + Caffeine' => 'Analgesic & Antipyretic',
        'Diclofenac Sodium' => 'NSAID',
        'Aceclofenac' => 'NSAID',
        'Ketorolac Tromethamine' => 'NSAID',
        'Naproxen' => 'NSAID',
        'Tolfenamic Acid' => 'NSAID',
        'Aspirin' => 'Antiplatelet',
        'Clopidogrel' => 'Antiplatelet',
        'Omeprazole' => 'Proton Pump Inhibitor (PPI)',
        'Esomeprazole' => 'Proton Pump Inhibitor (PPI)',
        'Pantoprazole' => 'Proton Pump Inhibitor (PPI)',
        'Rabeprazole' => 'Proton Pump Inhibitor (PPI)',
        'Famotidine' => 'H2 Blocker',
        'Domperidone' => 'Prokinetic & Antiemetic',
        'Azithromycin' => 'Macrolide',
        'Ciprofloxacin' => 'Fluoroquinolone',
        'Cefixime' => 'Cephalosporin',
        'Amoxicillin' => 'Penicillin',
        'Metronidazole' => 'Nitroimidazole',
        'Fexofenadine Hydrochloride' => 'Antihistamine',
        'Cetirizine Hydrochloride' => 'Antihistamine',
        'Montelukast' => 'Leukotriene Antagonist',
        'Salbutamol' => 'Bronchodilator',
        'Metformin Hydrochloride' => 'Biguanide',
        'Linagliptin' => 'DPP-4 Inhibitor',
        'Insulin Human (Isophane)' => 'Insulin',
        'Insulin Human (30/70)' => 'Insulin',
        'Insulin Human (Soluble)' => 'Insulin',
        'Insulin Aspart' => 'Insulin',
        'Amlodipine' => 'Calcium Channel Blocker',
        'Losartan Potassium' => 'Angiotensin Receptor Blocker (ARB)',
        'Atorvastatin' => 'Statin',
        'Ascorbic Acid (Vitamin C)' => 'Vitamin & Mineral',
        'Calcium Carbonate + Vitamin D3' => 'Vitamin & Mineral',
        'Multivitamin & Multimineral' => 'Vitamin & Mineral',
        'Clonazepam' => 'Benzodiazepine',
        'Diazepam' => 'Benzodiazepine',
        'Fluconazole' => 'Azole Antifungal',
        'Albendazole' => 'Anthelmintic',
        'Mebendazole' => 'Anthelmintic',
        'Clobetasol Propionate' => 'Topical Corticosteroid',
        'Oral Rehydration Salts' => 'Oral Rehydration Salt (Saline)',
        'Levonorgestrel + Ethinylestradiol' => 'Oral Contraceptive',
        'Adhatoda vasica (Basak)' => 'Herbal Expectorant',
    ];
}
