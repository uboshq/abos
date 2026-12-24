<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Support\PaperDesigns;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * রিটেইলের ছয় থার্মাল বিল — কাগজটা কী, সবার আগে বড় করে।
 *
 * মালিক, ২৪ ডিসেম্বর ২০২৬: থার্মালের পুরনো নকশাগুলো ডিপো-ডিস্ট্রিবিউশনের, দোকানের কাউন্টারে চলে না — রিটেইলের নমুনা ক–চ
 * দেখে "হেডলাইন যেমন বিল অথবা ইনভয়েস, এটা তো দেয়া নাই", তারপর "এই নমুনা সবগুলা … সফটওয়্যারে বসায় দাও"।
 *
 * ⓘ প্রতিটা নকশা আসল বিলে ছাপে কিনা, তা [[EveryPaperDesignPrintsTheRealPaperTest]] দেখে (তালিকার সব নকশা ঘোরে)।
 * এখানে কেবল এই ছয়টার নিজের কথা: তালিকার সবার আগে, মাথায় কাগজের নাম, আর যেখানে কথা দেওয়া সেখানে বিল নম্বরের বারকোড।
 */
final class TheShopCounterBillSaysWhatItIsTest extends TestCase
{
    use RefreshDatabase;

    private const RETAIL = ['retail_classic', 'retail_big', 'retail_vat', 'retail_small', 'retail_bilingual', 'retail_gadget'];

    /** নকশা → মাথার লেখা (বাংলা · ইংরেজি) আর বারকোড আছে কিনা */
    private const PROMISE = [
        'retail_classic' => ['বিল · INVOICE', true],
        'retail_big' => ['বিল · INVOICE', false],
        'retail_vat' => ['কর চালান · TAX INVOICE', false],
        'retail_small' => ['বিল · INVOICE', false],
        'retail_bilingual' => ['বিল · INVOICE', true],
        'retail_gadget' => ['বিল ও ওয়ারেন্টি · INVOICE & WARRANTY', true],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_six_shop_designs_lead_the_thermal_list(): void
    {
        $this->assertSame(self::RETAIL, array_slice(PaperDesigns::codes('invoice', 'thermal'), 0, 6),
            'রিটেইলের ছয় নকশা থার্মালের তালিকার সবার আগে নেই, বা কোনো একটার ছাঁচের ফাইল নেই।');

        foreach (self::RETAIL as $code) {
            $this->assertNotSame('sales::settings.design.'.$code, __('sales::settings.design.'.$code),
                "{$code}: বাছাইয়ের তালিকায় নকশার নাম নেই।");
        }
    }

    public function test_every_shop_bill_names_itself_and_carries_its_barcode_where_promised(): void
    {
        foreach (self::PROMISE as $code => [$heading, $barcode]) {
            $html = (string) $this->get(route('sales.invoice_sample', ['design' => $code, 'size' => 'thermal', 'lang' => 'bn']))
                ->assertOk()->getContent();

            $this->assertStringContainsString('data-retail-headline', $html, "{$code}: মাথায় কাগজের নাম নেই।");
            $this->assertStringContainsString(e($heading), $html, "{$code}: মাথার লেখা ভুল।");

            if ($barcode) {
                $this->assertStringContainsString('data-bill-barcode', $html, "{$code}: বিল নম্বরের বারকোড নেই — ফেরতে স্ক্যান করা যাবে না।");
            } else {
                $this->assertStringNotContainsString('data-bill-barcode', $html, "{$code}: এই নকশায় বারকোড থাকার কথা নয়।");
            }
        }
    }

    public function test_the_old_thermal_designs_are_left_as_they_were(): void
    {
        $html = (string) $this->get(route('sales.invoice_sample', ['design' => 'pos_standard', 'size' => 'thermal', 'lang' => 'bn']))
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('data-retail-headline', $html, 'পুরনো নকশায় রিটেইলের মাথা ঢুকে গেছে।');
        $this->assertStringNotContainsString('data-bill-barcode', $html, 'পুরনো নকশায় বারকোড ঢুকে গেছে।');
    }
}
