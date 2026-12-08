<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * কাউন্টারের বোতাম মালিকের ক্রমে — ৩ ডিসেম্বর ২০২৬ থেকে v2 নমুনার ক্রম (নিচের ৪ অক্টোবরের ক্রম ক্লাসিক কাউন্টারের, সেটা মোছা)।
 * মালিক, ৪ অক্টোবর ২০২৬ (ছবিসহ):
 *   সারি ১: টাকা নিন, গাড়ি ও ভাড়া, মাল কীভাবে নেবে, ফেরত নিন
 *   সারি ২: খসড়া রাখুন, খসড়া খুলুন, আবার ছাপুন, বিল বাতিল
 *   সারি ৩: নিশ্চিত করুন
 * আর "দাম দেখুন" ক্রেতার ঘরের নিচে, "✎ মন্তব্য"-এর লাইনের একদম ডানে।
 */
final class TheCounterButtonsStandInTheOwnersOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_buttons_stand_in_the_owners_order(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        // ⭐ ৩ ডিসেম্বর ২০২৬ থেকে সব রূপে একটাই কাউন্টার — মালিকের অনুমোদিত v2 নমুনা (২৭–২৮ নভেম্বর); ক্লাসিক কাউন্টার মালিকের আদেশে
        //   মোছা ("পুরাতন কাউন্টারের কোডগুলো সব ডিলিট করে ফেলাই দেও")। তাই দাবিটা এখন নকল রূপেও (Dynamic) v2-র ক্রম মাপে।
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $owner->forceFill(['ui' => 'dynamic'])->save();
        $html = (string) $this->actingAs($owner->fresh())
            ->get(route('sales.direct.create'))->assertOk()->getContent();

        $at = function (string $needle) use ($html): int {
            $pos = strpos($html, $needle);
            $this->assertNotFalse($pos, "⛔ পাতায় নেই: {$needle}");

            return (int) $pos;
        };

        // ⓘ টাকা নিন আর গাড়ি-ভাড়া সুইচের পেছনে — যেগুলো আছে কেবল সেগুলোর ক্রম মাপা হয়
        $order = array_values(array_filter(
            // v2 নমুনার তিন সারি: টাকা নিন · গাড়ি ও ভাড়া · ডেলিভারি ‖ খসড়া রাখুন · (মন্তব্য) · ফেরত নিন ‖ খসড়া খুলুন · আবার ছাপুন · বিল বাতিল
            ['deposit', 'transport', 'delivery', 'save_draft', 'return', 'drafts', 'reprint', 'cancel'],
            fn (string $b) => str_contains($html, 'data-counter-button="'.$b.'"'),
        ));
        $this->assertContains('delivery', $order, 'প্রস্তুতিটাই ভুল — বোতামগুলো পাতায় নেই।');

        $positions = array_map(fn (string $b) => $at('data-counter-button="'.$b.'"'), $order);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, '⛔ বোতামগুলো মালিকের ক্রমে নেই: '.implode(', ', $order));

        // ⓘ ছয়টা বাধ্যতামূলক বোতাম সবসময় থাকে, আর "খসড়া রাখুন" দ্বিতীয় সারির প্রথম
        foreach (['delivery', 'return', 'save_draft', 'drafts', 'reprint', 'cancel'] as $must) {
            $this->assertContains($must, $order, "⛔ বোতাম নেই: {$must}");
        }

        $this->assertGreaterThan($at('data-counter-button="cancel"'), $at('x-ref="confirm"'), '⛔ "নিশ্চিত করুন" শেষ সারিতে নেই।');

        // ⓘ ক্লাসিক কাউন্টারের "দাম দেখুন মন্তব্যের লাইনে" দাবি নেই — v2-তে দাম দেখুন বিলের মাথার সারিতে (নমুনা), সেটা মাপে
        //   [[TheAbosCounterFollowsTheOwners26NovOrdersTest]]
    }
}
