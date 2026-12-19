<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Pos\Demo\RetailDemoSeeder;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Sales\Models\CounterShift;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * ⭐ retail:demo (CO, ২০ ডিসেম্বর ২০২৬) — রিটেইলের খালি পাতায় ডেমোর সারি:
 *
 *   ⓵ কেবল DEMO কোম্পানিতে; --demo ছাড়া, অ-ডেমো কোম্পানিতে, বা --till-এ --user ছাড়া — ফেরায়
 *   ⓶ প্রথমবার সারি বসে, আর "List | Rows added" টেবিল দেখায়; অফারগুলো খসড়াই থাকে (অনুমোদন পাশ কাটানো নয়)
 *   ⓷ খোলা শিফট শেষে বন্ধ; কোনো SMS যায় না
 *   ⓸ দ্বিতীয়বার সব ০
 *   ⓹ পাতাগুলো সারি নিয়ে খোলে
 *   ⓻ ব্যাচ ২: লেঅ্যাওয়ে আর প্রি-অর্ডার খসড়া আদেশ (জমা নয়), ভ্যাটমুক্ত বিল কূটনৈতিক কাগজসহ — দ্বিতীয়বার আর নয়
 *   ⓺ একটা বিলও না বসলে কাউন্টারের পুরোটা ফেরে — শিফট, বন্ধের গরমিল, রাখা বিল কিছুই থাকে না (CO, তৃতীয় ডেমো চালানো)
 */
final class TheRetailDemoFillsTheEmptyPagesOnceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
    }

    public function test_it_refuses_anything_but_a_confirmed_demo_company(): void
    {
        $this->assertSame(1, Artisan::call('retail:demo', ['company' => 'TDEPOT']), '⛔ --demo ছাড়া চলল।');
        $this->assertSame(1, Artisan::call('retail:demo', ['company' => 'TDEPOT', '--demo' => true]), '⛔ অ-ডেমো কোম্পানিতে চলল।');

        config(['abos.demo_companies' => ['TDEPOT']]);
        $this->assertSame(1, Artisan::call('retail:demo', ['company' => 'TDEPOT', '--demo' => true, '--till' => 1]), '⛔ --till-এ --user ছাড়া চলল।');
        $this->assertSame(0, Promotion::query()->where('name_en', 'like', RetailDemoSeeder::MARK.'%')->count());
    }

    public function test_the_first_run_fills_the_pages_and_the_second_adds_nothing(): void
    {
        config(['abos.demo_companies' => ['TDEPOT']]);
        $till = CompanyContext::forCompany($this->company->id, fn () => app(CashTillService::class)->ensurePrimaryTill());
        $sms = SmsOutbox::query()->count();

        $this->assertSame(0, Artisan::call('retail:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id, '--till' => $till->id]));
        $first = Artisan::output();
        $this->assertStringContainsString('Rows added', $first);

        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $offers = Promotion::query()->where('name_en', 'like', RetailDemoSeeder::MARK.'%')->get();
        $this->assertGreaterThanOrEqual(6, $offers->count(), '⛔ অফারের পাতাগুলোর সারি বসেনি।');
        $this->assertTrue($offers->every(fn (Promotion $o) => $o->status === PromotionStatus::DRAFT), '⛔ ডেমোর অফার অনুমোদন ছাড়াই চালু হলো।');
        $this->assertSame(0, CounterShift::query()->open()->count(), '⛔ ডেমোর খোলা শিফট বন্ধ হয়নি।');
        $this->assertGreaterThanOrEqual(1, CounterShift::query()->where('cash_till_id', $till->id)->whereNotNull('closed_at')->count(), '⛔ ডেমোর শিফট খোলা-বন্ধ হয়নি।');
        $this->assertSame($sms, SmsOutbox::query()->count(), '⛔ ডেমো থেকে SMS গেল।');
        // ⓘ প্রথম ডেমো চালানোয় তিনটা বিলই নীরবে ফিরেছিল (মজুদহীন পণ্য) — এখন বিল সত্যিই বসে, আর মতামত সেই বিলে
        $this->assertGreaterThanOrEqual(1, \App\Modules\Sales\Models\SalesInvoice::query()->where('narration', 'like', RetailDemoSeeder::MARK.' bill%')->count(),
            "⛔ কাউন্টারের একটা বিলও বসেনি:\n".$first);
        $this->assertGreaterThanOrEqual(1, \App\Modules\Pos\Models\Feedback::query()->whereNotNull('invoice_id')->count(), '⛔ ডেমোর বিলে মতামত বসেনি।');
        $this->assertSame(1, \App\Modules\Sales\Models\SalesInvoice::query()->where('narration', RetailDemoSeeder::MARK.' held bill')->count());

        // ⓘ ব্যাচ ২ — আদেশ খসড়াই, বিল ভ্যাটমুক্ত আর কাগজসহ
        $orders = \App\Modules\Sales\Models\SalesOrder::query()->where('narration', 'like', RetailDemoSeeder::MARK.'%')->get();
        $this->assertSame(['layaway', 'preorder'], $orders->pluck('source')->sort()->values()->all(), "⛔ লেঅ্যাওয়ে/প্রি-অর্ডারের আদেশ বসেনি:\n".$first);
        $this->assertTrue($orders->every(fn ($o) => $o->status === \App\Core\Support\DocumentStatus::DRAFT), '⛔ ডেমোর আদেশ খসড়া ছাড়িয়ে গেল।');
        $taxFree = \App\Modules\Sales\Models\SalesInvoice::query()->where('vat_exempt_ref', RetailDemoSeeder::TAX_FREE_REF)->get();
        $this->assertCount(1, $taxFree, "⛔ ভ্যাটমুক্ত বিল বসেনি:\n".$first);
        $this->assertSame('diplomatic', $taxFree->first()->vat_exempt_reason);
        $this->assertSame(0, bccomp((string) $taxFree->first()->tax, '0', 4), '⛔ ভ্যাটমুক্ত বিলে ভ্যাট বসল।');

        $this->assertSame(0, Artisan::call('retail:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id, '--till' => $till->id]));
        $second = Artisan::output();
        $this->assertStringContainsString('Nothing added', $second, "⛔ দ্বিতীয়বারও সারি বসল:\n".$second);
        $this->assertSame(1, \App\Modules\Sales\Models\SalesInvoice::query()->where('narration', RetailDemoSeeder::MARK.' held bill')->count(), '⛔ রাখা বিল দুবার বসল।');
        $this->assertSame(2, \App\Modules\Sales\Models\SalesOrder::query()->where('narration', 'like', RetailDemoSeeder::MARK.'%')->count(), '⛔ আদেশ দুবার বসল।');
        $this->assertSame(1, \App\Modules\Sales\Models\SalesInvoice::query()->where('vat_exempt_ref', RetailDemoSeeder::TAX_FREE_REF)->count(), '⛔ ভ্যাটমুক্ত বিল দুবার বসল।');

        foreach (['pos.stamp_cards', 'pos.happy_hours', 'pos.markdowns', 'pos.cashback', 'pos.feedback', 'pos.memberships', 'pos.cash_variance', 'pos.layaway', 'pos.preorders', 'pos.tax_free', 'pos.e_receipts'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('pos.stamp_cards'))->assertSee(RetailDemoSeeder::MARK);
    }

    public function test_when_no_bill_lands_the_whole_counter_rolls_back(): void
    {
        config(['abos.demo_companies' => ['TDEPOT']]);
        $till = CompanyContext::forCompany($this->company->id, fn () => app(CashTillService::class)->ensurePrimaryTill());
        $shifts = CounterShift::query()->count();

        // ⓘ checkout-এর নিজের রায়ে ফেরা — বিল লেখার মুহূর্তে (PosService final, তাই নকল নয়)
        \App\Modules\Sales\Models\SalesInvoice::creating(function (): never {
            throw \Illuminate\Validation\ValidationException::withMessages(['qty' => 'refused in the test']);
        });

        $this->assertSame(0, Artisan::call('retail:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id, '--till' => $till->id]));
        $out = Artisan::output();

        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->assertStringContainsString('refused in the test', $out, "⛔ বিলের চেষ্টাই হয়নি — পরীক্ষাটা কিছু দেখল না:\n".$out);
        $this->assertStringContainsString('rolled back', $out);
        $this->assertSame($shifts, CounterShift::query()->count(), '⛔ বিল না বসলেও শিফট (আর বন্ধের গরমিল) রয়ে গেল।');
        $this->assertSame(0, \App\Modules\Sales\Models\SalesInvoice::query()->where('narration', 'like', RetailDemoSeeder::MARK.'%')->count(), '⛔ রাখা বিল রয়ে গেল।');
    }
}
