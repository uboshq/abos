<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Services\DirectSaleService;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * হোমের মাথা আর চার্টের লেখা — মালিক, ৫ অক্টোবর ২০২৬:
 * *"company branch selector dewar kotha"* · *"ei gulo ড্যাশবোর্ড er niche niye aso"* ·
 * *"amount gulo color pipe er vitore dile full buzazabe"* · *"kobe theke kobe porjonto eta likhbe"*।
 *
 * ⓘ দাবি: শিরোনামের নিচে কোম্পানি-শাখা বাছাই (টপবারের একই ফর্ম, শাখা বদলের দরজাসহ); ফিল্টার · লেআউট · সময়
 * মাথার কোণে নয়, নিচের সারিতে; হোমের সময়-নির্ভর চার্টে তারিখের লেখা; লম্বা দণ্ডের মান দণ্ডের ভেতরে খাড়া করে।
 */
final class TheHomeHeadHoldsTheCompanyAndTheControlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_head_holds_the_switcher_and_the_controls_and_the_charts_say_their_dates(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        // ⓘ এই দাবি সাধারণ হোমের (`workspace.home`) — নতুন "ABOS" রূপের বোর্ড আলাদা পাতা, তার দাবি TheHomeBoardDrawsTheOwnersSampleTest-এ
        $this->actingAs(tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'material'])->save()));

        // ⓘ বিক্রির দণ্ড লম্বা হোক — ভেতরে মান বসার মতো
        app(DirectSaleService::class)->complete(
            ['customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->value('id'),
                'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'), 'own_transport' => '1'],
            [['product_id' => Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->value('id'), 'qty' => '5', 'rate' => '1250', 'free_qty' => '0']],
        );

        foreach ([false, true] as $v2) {
            config(['abos.dashboards_v2' => $v2]);
            $page = $this->xpath($this->get(route('dashboard'))->assertOk()->getContent());

            // ── টাকার বাক্স পাতায় একবার — আর মাথার সারিতে নয় ──
            // ⓘ ৬ অক্টোবরের "সোজা উপরে বসবে" বদলেছে মালিকের অনুমোদিত নীল প্যানেলের হোমে (১৮ নভেম্বর ২০২৬, 753df743d): আগে ৮টা
            //   চার্ট, তারপর সূচক আর টাকার বাক্স — বাক্সটা মাথা থেকে নিচের সারিতে নেমেছে। পুরোনো দাবিটা সেই অনুমোদিত বদলের পরে বাসি।
            $head = $page->query('//section[@data-command-head]');
            $this->assertSame(1, $head->length, '⛔ হোমের মাথার সারি নেই।');
            $this->assertSame(1, $page->query('.//*[@data-home-title]', $head->item(0))->length, '⛔ শিরোনাম মাথার সারিতে নেই।');
            $this->assertSame(1, $page->query('//*[@data-money-position]')->length, '⛔ টাকার বাক্স পাতায় একবার নেই।');
            $this->assertSame(0, $page->query('.//*[@data-money-position]', $head->item(0))->length, '⛔ টাকার বাক্স আবার মাথার সারিতে — অনুমোদিত হোমে চার্ট আগে।');
            // ⭐ মালিকের ২০ অক্টোবরের নমুনা: শিরোনাম · তারিখ · কোম্পানি · শাখা · বোতাম এক সারিতে, টাকার বাক্স তার ঠিক নিচে পুরো চওড়ায়
            $headline = $page->query('.//*[@data-home-headline]', $head->item(0));
            $this->assertSame(1, $headline->length, '⛔ মাথার এক সারি নেই।');
            $this->assertSame(1, $page->query('.//*[@data-home-title]', $headline->item(0))->length, '⛔ শিরোনাম মাথার সারিতে নেই।');
            $this->assertSame(1, $page->query('.//*[@data-home-controls]', $headline->item(0))->length, '⛔ বোতামগুলো শিরোনামের সারিতে নেই।');
            $this->assertSame(1, $page->query('//h1')->length, '⛔ পাতায় দুইটা শিরোনাম — পুরনো শিরোনামের সারি রয়ে গেছে।');
            // ⓘ শিরোনাম আর কোম্পানির সারি একদম কাছাকাছি (মালিক, ৬ অক্টোবর ২০২৬) — মাঝে সোনালি রেখার ফাঁকা নয়; ১০৮০-তে মাপা ১১px
            $this->assertSame(0, $page->query('.//*[@data-gold-hairline]', $head->item(0))->length, '⛔ শিরোনামের নিচে আবার ফাঁকার রেখা।');

            // ── মাথায় "তারিখ · কোম্পানি · শাখা" লেখা; বাছাইটা (শাখা বদলের দরজাসহ) একবারই, পুরো চওড়া বারে ──
            $company = $page->query('//section[@data-command-head]//*[@data-home-company]');
            $this->assertSame(1, $company->length, '⛔ মাথায় কোম্পানি · শাখার লেখা নেই।');
            $this->assertStringContainsString(Company::query()->where('code', 'TDEPOT')->first()->name(),
                $company->item(0)->textContent, '⛔ মাথার লেখায় কোম্পানির নাম নেই।');
            $this->assertSame(0, $page->query('.//form[contains(@action, "/branch/switch")]', $head->item(0))->length,
                '⛔ শাখার বাছাই মাথাতেও — বারের সাথে দুই জায়গায়।');
            $this->assertGreaterThan(0, $page->query('//header[@data-topbar]//form[contains(@action, "/branch/switch")]')->length,
                '⛔ বারে শাখা বদলের দরজা নেই।');

            // ── তিন বোতাম মাথার নিচের সারিতে, শিরোনামের কোণে নয় ──
            foreach (['data-home-filter', 'data-layout-menu', 'data-period-menu'] as $mark) {
                $this->assertSame(1, $page->query("//section[@data-command-head]//*[@data-home-controls]//*[@{$mark}]")->length,
                    "⛔ {$mark} মাথার নিচের সারিতে নেই।");
                $this->assertSame(1, $page->query("//*[@{$mark}]")->length, "⛔ {$mark} পাতায় একবারের বেশি।");
            }

            // ── হোমের চার্টে তারিখ — অন্তত বিক্রয়ের ──
            $salesRange = $page->query('//*[@data-picture="sales"]//*[@data-chart-range]');
            $this->assertSame(1, $salesRange->length, '⛔ বিক্রয়ের চার্টে "কবে থেকে কবে" নেই।');
            $this->assertMatchesRegularExpression('/২০২৬|2026/u', $salesRange->item(0)->textContent);

            // ── দণ্ডের মান আড়াআড়ি, দেখা যায় (ওয়েবের মান ধাপ ২, ভুল ৬: খাড়া লেখা আর নয়; WCAG 1.4.4 — অন্তত 12px) ──
            $this->assertSame(0, $page->query('//*[@data-picture="sales"]//*[contains(@style, "writing-mode")]')->length,
                '⛔ বিক্রির চার্টে খাড়া লেখা ফিরে এসেছে।');
            $shown = $page->query('//*[@data-picture="sales"]//span[@data-bar-value and not(contains(concat(" ", @class, " "), " sr-only "))]');
            $this->assertGreaterThan(0, $shown->length, '⛔ বিক্রির দণ্ডের একটা মানও দেখা যায় না।');
            $this->assertNotSame('', trim($shown->item(0)->textContent));
        }
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }
}
