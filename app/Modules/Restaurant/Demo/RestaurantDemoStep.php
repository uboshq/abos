<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Services\SettingsService;

/**
 * ⭐ রেস্টুরেন্টের ডেমো বিজনেসে রেস্টুরেন্ট মডিউলের অংশ (CO, ২০ ডিসেম্বর ২০২৬) — `database/demo/restaurant.php`-এর 'extras'।
 *   দোকানের সাধারণ অংশ (মেনুর খাবার, বোতলের পানীয়, কাঁচামাল, গ্রাহক, ক্রয়-বিক্রি, খরচ, দিন বন্ধ) ছাঁচ চালায়; এখানে রেস্টুরেন্টের
 *   নিজের: টেবিল আর মেনু কার্ড, অর্ডার আর কিচেন টিকিট, রেসিপি আর রান্না, বুকিং, যন্ত্র, অনলাইন চ্যানেল, অতিথির পছন্দ, পরিচ্ছন্নতা।
 *
 * ⓘ পথটা `restaurant:demo`-র ([[RestaurantDemoSeeder]], তার পরীক্ষা আছে) — ফাইলের নিজের খাবার আর কাঁচামাল ধরে (একই কাচ্চি দুবার
 *   নয়), রেসিপি ফাইলের কাঁচামালের কোডে, ফোন 010 দিয়ে। কোম্পানির প্রসঙ্গ আর লেনদেন ছাঁচের (Masters/Opening/Story-র পরে, একই
 *   company context-এ) — কিচেন টিকিট তাই কোম্পানি চেনে। আবার চালালে নতুন কিছু বসে না (নমুনার চিহ্ন, প্রতিটা অংশের নিজের খোঁজ)।
 */
final class RestaurantDemoStep implements DemoStep
{
    /** নমুনার কোড => ফাইলের পণ্য-কোড — নমুনার কাচ্চি/ফিরনি/বোরহানি/পানি ফাইলেরগুলোই; কাঁচামাল ফাইলের লট-ধরা মাল */
    public const ADOPT = [
        'KACCHI' => 'RD-KACCHI', 'FIRNI' => 'RD-FIRNI', 'BORHANI' => 'RD-BORHANI', 'WATER' => 'RB-WATER',
        'I-RICE' => 'RI-RICE', 'I-CHICKEN' => 'RI-CHICKEN', 'I-BEEF' => 'RI-BEEF', 'I-SPICE' => 'RI-SPICE', 'I-OIL' => 'RI-OIL',
    ];

    /** এক প্লেটের রেসিপি — উপকরণ ফাইলের কাঁচামাল (RI-…); ফাইলের নিজের খাবার (RD-…) আর নমুনার অর্ডারের খাবার (BIRYANI…) দুটোই */
    public const RECIPES = [
        'RD-KACCHI' => ['RI-RICE' => '0.25', 'RI-MUTTON' => '0.25', 'RI-SPICE' => '0.15', 'RI-OIL' => '0.05'],
        'RD-MOROG' => ['RI-RICE' => '0.2', 'RI-CHICKEN' => '0.25', 'RI-SPICE' => '0.1', 'RI-OIL' => '0.04'],
        'RD-BHUNA' => ['RI-BEEF' => '0.25', 'RI-SPICE' => '0.08', 'RI-OIL' => '0.04'],
        'BIRYANI' => ['RI-RICE' => '0.2', 'RI-CHICKEN' => '0.25', 'RI-SPICE' => '0.1', 'RI-OIL' => '0.03'],
        'TEHARI' => ['RI-RICE' => '0.2', 'RI-BEEF' => '0.15', 'RI-SPICE' => '0.1', 'RI-OIL' => '0.03'],
        'CURRY' => ['RI-CHICKEN' => '0.3', 'RI-SPICE' => '0.1', 'RI-OIL' => '0.04'],
        'FRIED' => ['RI-RICE' => '0.25', 'RI-CHICKEN' => '0.05', 'RI-OIL' => '0.03'],
    ];

    public function run(DemoRun $run): void
    {
        // ⓘ ধরন "restaurant" মডিউলটা চালু করে; তবু নিজে নিশ্চিত — বন্ধ থাকলে রেস্টুরেন্টের পর্দা আর সেবা কাজ করত না
        app(SettingsService::class)->set('restaurant.enabled', true);

        $result = app(RestaurantDemoSeeder::class)->usePhonePrefix('010')->adopt(self::ADOPT)->useRecipes(self::RECIPES)
            ->useWarehouse($run->warehouse(null))->run($run->company, $run->user);

        $run->count('restaurant orders', (int) $result['orders']);
        $run->count('restaurant orders paid', (int) $result['paid']);
        $run->count('restaurant bookings', (int) $result['bookings']);
        $run->count('restaurant other rows', (int) $result['extras']);
        // ⓘ মেনুর অফার (happy hour, রাতের দাম) অফারের মডিউলের নিজের ধাপে — [[RestaurantMenuOffersDemoStep]] (database/demo/restaurant.php)
    }
}
