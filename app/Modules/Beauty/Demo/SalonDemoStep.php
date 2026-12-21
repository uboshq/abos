<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Demo;

use App\Core\Contracts\CustomerByPhone;
use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Models\ColourFormula;

/**
 * ⭐ সেলুন/পার্লারের ডেমো বিজনেসে বিউটির অংশ (CO, ২০ ডিসেম্বর ২০২৬: "প্রতিটা ধরনের দোকানের জন্য আলাদা ডেমো বিজনেস") —
 *   `database/demo/salon.php`-এর 'extras'। দোকানের সাধারণ অংশ (খুচরা মাল, সরবরাহকারী, ক্রয়-বিক্রি, খরচ, দিন বন্ধ) ছাঁচ চালায়
 *   ([[\App\Console\Commands\DemoBusiness]]); এখানে সেলুনের নিজের: সেবা, কর্মী আর রোস্টার, বুকিং আর সেবার বিল, প্যাকেজ আর
 *   সদস্যপদ, কমিশন, আর অতিথির কার্ড (অ্যালার্জি, রঙের ফর্মুলা)।
 *
 * ⓘ পথটা নমুনা সালনেরই ([[BeautyDemoSeeder]], `beauty:demo`) — প্রতিটা বুকিং ইঞ্জিন দিয়ে, প্রতিটা বিল কাউন্টারের আসল পথে, তাই
 *   খাতা মেলে; সেটার পরীক্ষাও আছে। ফোন 010 দিয়ে শুরু (ডেমো বিজনেসের নিয়ম)। আবার চালালে নতুন কিছু বসে না (নমুনার চিহ্ন, প্রতিটা
 *   অংশের নিজের খোঁজ)।
 */
final class SalonDemoStep implements DemoStep
{
    /** অতিথির কার্ড — নমুনার প্রথম তিন অতিথি (ফোনের শেষ অঙ্ক ধরে, [[BeautyDemoSeeder::customers()]]-এর একই নম্বর) */
    private const CARDS = [
        ['5550100', 'PPD (চুলের কালো রঙ)', 'negative', '6.1 + 7.0 (1:1)', '40', '6', 35],
        ['5550101', 'নেই', null, '5.0 গোড়ায়', '30', '6', 30],
        ['5550102', 'নিকেল', 'negative', '8.3 হাইলাইট', '25', '9', 40],
    ];

    public function run(DemoRun $run): void
    {
        // ⓘ ধরন "salon" বিউটি চালু করে ([[SetsUpABusinessKind]]); তবু নিজে নিশ্চিত — বন্ধ থাকলে প্যাকেজের ০ দামের বিল দামের নিয়মে আটকাত
        app(SettingsService::class)->set('beauty.enabled', true);

        $result = app(BeautyDemoSeeder::class)->usePhonePrefix('010')->run($run->company, (int) $run->user->id);
        $run->count('salon bookings ahead', (int) $result['bookings']);
        $run->count('salon bills paid', (int) $result['billed']);
        foreach ((array) ($result['extras'] ?? []) as $list => $made) {
            is_int($made) ? $run->count('salon '.$list, $made) : $run->note('salon '.$list.': '.$made);
        }

        $run->count('salon guest cards', $this->guestCards($run));
    }

    /** তিন অতিথির কার্ডে অ্যালার্জি/প্যাচ টেস্ট আর একটা রঙের ফর্মুলা — কার্ডের নিজের সেবা দিয়ে, একবারই */
    private function guestCards(DemoRun $run): int
    {
        // ⓘ কার্ডের সেবা নিজের চাবি দেখে — ডেমোর ইউজার (প্রশাসক) চাবি না পেলে কার্ড বাদ, বাকি ডেমো থাকে (গোটা লেনদেন ফেরে না)
        if (! $run->user->can('beauty.consent.view_sensitive') || ! $run->user->can('beauty.appointment.update')) {
            $run->note('salon guest cards skipped: the demo user lacks beauty.consent.view_sensitive / beauty.appointment.update');

            return 0;
        }
        $card = app(BeautyProfileCard::class);
        $branch = (int) $run->branch(null)->id;
        $made = 0;
        foreach (self::CARDS as [$tail, $allergies, $patch, $shades, $grams, $developer, $minutes]) {
            $guest = app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), '010'.str_pad($tail, 8, '0', STR_PAD_LEFT), null, $branch);
            if (ColourFormula::query()->where('customer_id', $guest)->exists()) {
                continue;
            }
            $card->saveSensitive($guest, $allergies, $patch === null ? null : now()->subDays(30)->toDateString(), $patch, null, $run->user);
            $card->addFormula($guest, $branch, ['shades' => $shades, 'shade_grams' => $grams, 'developer_percent' => $developer,
                'processing_minutes' => $minutes, 'done_on' => now()->subDays(20)->toDateString()], $run->user);
            $made++;
        }

        return $made;
    }
}
