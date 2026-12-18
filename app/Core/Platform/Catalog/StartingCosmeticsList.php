<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

/**
 * ⭐ কসমেটিক্স ও ত্বকের যত্নের শুরুর তালিকা — মালিক, ১৮ ডিসেম্বর ২০২৬ ("কসমেটিক্সের যত গ্রুপ আছে … স্কিন ডিজিজের … নন ফার্মা প্রোডাক্ট")।
 *
 * ⓘ বাজারের চালু পণ্য — ব্র্যান্ড, পণ্যের নাম, মাপ (সংস্করণ); দাম ফাঁকা (আন্দাজের দাম নয়)। দল "কসমেটিক্স"; মাথার ক্যাটাগরি
 *   ত্বক / চুল / মেকআপ / ব্যক্তিগত যত্ন / শিশু / চর্মরোগের নন-ফার্মা — বাঁয়ের ছাঁকনিতে গ্রুপ হয়ে।
 * ⓘ বসায় `platform:catalog-seed --cosmetics`; যা আছে তা ছোঁয় না।
 */
final class StartingCosmeticsList
{
    /** @var list<array{0: string, 1: string, 2: list<array{0: string, 1: string}>}> [মাথা ইংরেজি, বাংলা, নিচের [ইংরেজি, বাংলা]] */
    public const PARENTS = [
        ['Skin Care', 'ত্বকের যত্ন', [['Face Wash & Cleanser', 'ফেস ওয়াশ ও ক্লিনজার'], ['Moisturiser & Cream', 'ময়েশ্চারাইজার ও ক্রিম'], ['Sunscreen', 'সানস্ক্রিন'], ['Serum', 'সিরাম'], ['Body Lotion', 'বডি লোশন'], ['Petroleum Jelly', 'পেট্রোলিয়াম জেলি']]],
        ['Hair Care', 'চুলের যত্ন', [['Shampoo', 'শ্যাম্পু'], ['Conditioner', 'কন্ডিশনার'], ['Hair Oil', 'চুলের তেল'], ['Hair Colour', 'চুলের রং']]],
        ['Makeup', 'মেকআপ', [['Lipstick & Lip Care', 'লিপস্টিক ও ঠোঁটের যত্ন'], ['Face Makeup', 'ফেস মেকআপ'], ['Eye Makeup', 'চোখের মেকআপ'], ['Nail', 'নখ']]],
        ['Personal Care', 'ব্যক্তিগত যত্ন', [['Soap & Body Wash', 'সাবান ও বডি ওয়াশ'], ['Toothpaste & Oral Care', 'টুথপেস্ট ও দাঁতের যত্ন'], ['Deodorant & Perfume', 'ডিওডোরেন্ট ও পারফিউম'], ['Antiseptic & Hand Wash', 'অ্যান্টিসেপটিক ও হ্যান্ড ওয়াশ'], ['Shaving', 'শেভিং'], ['Sanitary Care', 'স্যানিটারি']]],
        ['Baby Care', 'শিশুর যত্ন', [['Baby Lotion & Oil', 'শিশুর লোশন ও তেল'], ['Baby Diaper', 'ডায়াপার']]],
        ['Derma Care (Non-Pharma)', 'চর্মরোগের যত্ন (নন-ফার্মা)', [['Derma Cleanser', 'ডার্মা ক্লিনজার'], ['Derma Moisturiser', 'ডার্মা ময়েশ্চারাইজার'], ['Anti-Dandruff & Scalp', 'খুশকি ও মাথার ত্বক']]],
    ];

    /** @var list<array{0: string, 1: string, 2: string}> [ব্র্যান্ড, bd|import, দেশ] */
    public const BRANDS = [
        ['Nivea', 'import', 'Germany'], ['Dove', 'import', 'United Kingdom'], ['Pond\'s', 'import', 'United Kingdom'], ['Vaseline', 'import', 'United States'],
        ['Glow & Lovely', 'bd', 'Bangladesh'], ['Lux', 'bd', 'Bangladesh'], ['Lifebuoy', 'bd', 'Bangladesh'], ['Sunsilk', 'bd', 'Bangladesh'],
        ['Clear', 'bd', 'Bangladesh'], ['Pepsodent', 'bd', 'Bangladesh'], ['Closeup', 'bd', 'Bangladesh'], ['Meril', 'bd', 'Bangladesh'],
        ['Parachute', 'bd', 'Bangladesh'], ['Jui', 'bd', 'Bangladesh'], ['Tibet', 'bd', 'Bangladesh'], ['Keya', 'bd', 'Bangladesh'],
        ['Savlon', 'bd', 'Bangladesh'], ['Dettol', 'import', 'United Kingdom'], ['Colgate', 'import', 'United States'], ['Sensodyne', 'import', 'United Kingdom'],
        ['Head & Shoulders', 'import', 'United States'], ['Pantene', 'import', 'United States'], ['Garnier', 'import', 'France'], ['L\'Oréal Paris', 'import', 'France'],
        ['Maybelline', 'import', 'United States'], ['Lakmé', 'import', 'India'], ['Himalaya', 'import', 'India'], ['Neutrogena', 'import', 'United States'],
        ['Cetaphil', 'import', 'France'], ['CeraVe', 'import', 'United States'], ['The Ordinary', 'import', 'Canada'], ['Simple', 'import', 'United Kingdom'],
        ['La Roche-Posay', 'import', 'France'], ['Bioderma', 'import', 'France'], ['Gillette', 'import', 'United States'], ['Johnson\'s Baby', 'import', 'United States'],
        ['Senora', 'bd', 'Bangladesh'], ['Supermom', 'bd', 'Bangladesh'],
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: list<string>}> [ব্র্যান্ড, ক্যাটাগরি, নাম, মাপগুলো] */
    public const PRODUCTS = [
        ['Nivea', 'Moisturiser & Cream', 'Nivea Soft Light Moisturising Cream', ['100 ml', '200 ml']],
        ['Nivea', 'Moisturiser & Cream', 'Nivea Creme', ['60 ml', '150 ml']],
        ['Nivea', 'Body Lotion', 'Nivea Nourishing Body Milk', ['200 ml', '400 ml']],
        ['Nivea', 'Deodorant & Perfume', 'Nivea Men Deodorant', ['150 ml']],
        ['Nivea', 'Lipstick & Lip Care', 'Nivea Lip Balm', ['4.8 g']],
        ['Dove', 'Soap & Body Wash', 'Dove Beauty Bar', ['100 g', '135 g']],
        ['Dove', 'Shampoo', 'Dove Intense Repair Shampoo', ['180 ml', '340 ml']],
        ['Dove', 'Body Lotion', 'Dove Body Lotion', ['250 ml']],
        ['Pond\'s', 'Face Wash & Cleanser', 'Pond\'s Pure Detox Face Wash', ['50 g', '100 g']],
        ['Pond\'s', 'Moisturiser & Cream', 'Pond\'s Light Moisturiser', ['75 ml']],
        ['Pond\'s', 'Face Makeup', 'Pond\'s Dreamflower Talc', ['100 g']],
        ['Vaseline', 'Petroleum Jelly', 'Vaseline Original Petroleum Jelly', ['50 ml', '100 ml']],
        ['Vaseline', 'Body Lotion', 'Vaseline Healthy Bright Body Lotion', ['200 ml', '400 ml']],
        ['Glow & Lovely', 'Moisturiser & Cream', 'Glow & Lovely Advanced Multivitamin Cream', ['25 g', '50 g']],
        ['Lux', 'Soap & Body Wash', 'Lux Soft Touch Soap', ['100 g', '150 g']],
        ['Lux', 'Soap & Body Wash', 'Lux Body Wash', ['245 ml']],
        ['Lifebuoy', 'Soap & Body Wash', 'Lifebuoy Total Soap', ['100 g', '150 g']],
        ['Lifebuoy', 'Antiseptic & Hand Wash', 'Lifebuoy Hand Wash', ['200 ml']],
        ['Sunsilk', 'Shampoo', 'Sunsilk Black Shine Shampoo', ['180 ml', '375 ml']],
        ['Sunsilk', 'Conditioner', 'Sunsilk Conditioner', ['180 ml']],
        ['Clear', 'Anti-Dandruff & Scalp', 'Clear Anti-Dandruff Shampoo', ['180 ml', '330 ml']],
        ['Pepsodent', 'Toothpaste & Oral Care', 'Pepsodent Germicheck Toothpaste', ['100 g', '200 g']],
        ['Closeup', 'Toothpaste & Oral Care', 'Closeup Red Hot Toothpaste', ['100 g', '160 g']],
        ['Colgate', 'Toothpaste & Oral Care', 'Colgate MaxFresh Toothpaste', ['100 g', '150 g']],
        ['Sensodyne', 'Toothpaste & Oral Care', 'Sensodyne Fresh Mint Toothpaste', ['70 g', '130 g']],
        ['Meril', 'Petroleum Jelly', 'Meril Petroleum Jelly', ['50 ml', '100 ml']],
        ['Meril', 'Baby Lotion & Oil', 'Meril Baby Lotion', ['100 ml', '200 ml']],
        ['Meril', 'Lipstick & Lip Care', 'Meril Lip Gel', ['10 g']],
        ['Meril', 'Toothpaste & Oral Care', 'Meril Toothpaste', ['100 g']],
        ['Parachute', 'Hair Oil', 'Parachute Coconut Oil', ['100 ml', '200 ml', '500 ml']],
        ['Parachute', 'Body Lotion', 'Parachute Just For Baby Lotion', ['100 ml']],
        ['Jui', 'Hair Oil', 'Jui Coconut Hair Oil', ['100 ml', '200 ml']],
        ['Tibet', 'Petroleum Jelly', 'Tibet Petroleum Jelly', ['50 ml', '100 ml']],
        ['Tibet', 'Soap & Body Wash', 'Tibet Beauty Soap', ['100 g']],
        ['Keya', 'Soap & Body Wash', 'Keya Beauty Soap', ['100 g', '150 g']],
        ['Savlon', 'Antiseptic & Hand Wash', 'Savlon Antiseptic Liquid', ['56 ml', '112 ml', '1 L']],
        ['Savlon', 'Antiseptic & Hand Wash', 'Savlon Hand Wash', ['200 ml']],
        ['Dettol', 'Antiseptic & Hand Wash', 'Dettol Antiseptic Liquid', ['50 ml', '100 ml', '500 ml']],
        ['Dettol', 'Soap & Body Wash', 'Dettol Original Soap', ['75 g', '125 g']],
        ['Head & Shoulders', 'Anti-Dandruff & Scalp', 'Head & Shoulders Cool Menthol Shampoo', ['185 ml', '330 ml']],
        ['Pantene', 'Shampoo', 'Pantene Hair Fall Control Shampoo', ['180 ml', '340 ml']],
        ['Garnier', 'Face Wash & Cleanser', 'Garnier Bright Complete Face Wash', ['50 g', '100 g']],
        ['Garnier', 'Hair Colour', 'Garnier Color Naturals', ['1 Natural Black', '3 Dark Brown']],
        ['L\'Oréal Paris', 'Serum', 'L\'Oréal Paris Revitalift Hyaluronic Acid Serum', ['15 ml', '30 ml']],
        ['L\'Oréal Paris', 'Shampoo', 'L\'Oréal Paris Total Repair 5 Shampoo', ['175 ml', '340 ml']],
        ['Maybelline', 'Face Makeup', 'Maybelline Fit Me Matte + Poreless Foundation', ['30 ml']],
        ['Maybelline', 'Eye Makeup', 'Maybelline Colossal Kajal', ['0.35 g']],
        ['Maybelline', 'Lipstick & Lip Care', 'Maybelline SuperStay Matte Ink', ['5 ml']],
        ['Lakmé', 'Eye Makeup', 'Lakmé Eyeconic Kajal', ['0.35 g']],
        ['Lakmé', 'Nail', 'Lakmé True Wear Nail Colour', ['9 ml']],
        ['Himalaya', 'Face Wash & Cleanser', 'Himalaya Purifying Neem Face Wash', ['50 ml', '100 ml', '150 ml']],
        ['Himalaya', 'Baby Lotion & Oil', 'Himalaya Baby Lotion', ['100 ml', '200 ml']],
        ['Neutrogena', 'Sunscreen', 'Neutrogena Ultra Sheer Sunscreen SPF 50+', ['88 ml']],
        ['Neutrogena', 'Face Wash & Cleanser', 'Neutrogena Oil-Free Acne Wash', ['175 ml']],
        ['Cetaphil', 'Derma Cleanser', 'Cetaphil Gentle Skin Cleanser', ['125 ml', '250 ml', '500 ml']],
        ['Cetaphil', 'Derma Moisturiser', 'Cetaphil Moisturising Cream', ['80 g', '250 g']],
        ['CeraVe', 'Derma Cleanser', 'CeraVe Hydrating Facial Cleanser', ['236 ml', '473 ml']],
        ['CeraVe', 'Derma Moisturiser', 'CeraVe Moisturising Cream', ['340 g', '454 g']],
        ['The Ordinary', 'Serum', 'The Ordinary Niacinamide 10% + Zinc 1%', ['30 ml', '60 ml']],
        ['The Ordinary', 'Serum', 'The Ordinary Hyaluronic Acid 2% + B5', ['30 ml']],
        ['Simple', 'Face Wash & Cleanser', 'Simple Refreshing Facial Wash', ['150 ml']],
        ['La Roche-Posay', 'Sunscreen', 'La Roche-Posay Anthelios UVMune 400 SPF50+', ['50 ml']],
        ['La Roche-Posay', 'Derma Moisturiser', 'La Roche-Posay Cicaplast Baume B5', ['40 ml', '100 ml']],
        ['Bioderma', 'Derma Cleanser', 'Bioderma Sensibio H2O Micellar Water', ['100 ml', '250 ml', '500 ml']],
        ['Gillette', 'Shaving', 'Gillette Mach3 Razor', ['1 Razor']],
        ['Gillette', 'Shaving', 'Gillette Classic Shaving Foam', ['200 ml']],
        ['Johnson\'s Baby', 'Baby Lotion & Oil', 'Johnson\'s Baby Oil', ['100 ml', '200 ml']],
        ['Johnson\'s Baby', 'Baby Lotion & Oil', 'Johnson\'s Baby Lotion', ['100 ml', '200 ml']],
        ['Senora', 'Sanitary Care', 'Senora Sanitary Napkin', ['Regular 10 pads', 'Panty System 15 pads']],
        ['Supermom', 'Baby Diaper', 'Supermom Baby Diaper', ['S', 'M', 'L', 'XL']],
    ];
}
