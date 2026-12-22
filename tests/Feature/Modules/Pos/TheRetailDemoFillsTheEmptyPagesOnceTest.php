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
 *   ⓼ ব্যাচ ৩: স্টোর ক্রেডিট গ্রাহকের অগ্রিম থেকে (জমার বেশি নয়); স্তর বদল কেবল আবেদন — অনুমোদনের ধাপ না থাকলে কিছুই নয়,
 *      থাকলে অপেক্ষায়, স্তর যেমন ছিল; দুটো এক লেনদেনে, দ্বিতীয়বার আর নয়, SMS নয়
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

        // ⓘ ব্যাচ ৩ — অনুমোদনের ধাপ নেই, তাই স্তর বদলের আবেদন নয় (মালিক বড় কর্তা: সাথে সাথে বসে যেত), কারণ নোটে
        $this->assertSame(0, \App\Modules\Promotion\Models\TierChange::query()->where('reason', 'like', RetailDemoSeeder::MARK.'%')->count(),
            '⛔ ধাপ ছাড়া স্তর বদল বসল — আবেদন নয়, সরাসরি বদল।');
        $this->assertStringContainsString('Tier change request skipped', $first);
    }

    public function test_batch_three_gives_store_credit_from_an_advance_and_only_asks_for_a_tier(): void
    {
        config(['abos.demo_companies' => ['TDEPOT']]);
        $till = CompanyContext::forCompany($this->company->id, fn () => app(CashTillService::class)->ensurePrimaryTill());
        $walkIn = (int) app(\App\Core\Services\SettingsService::class)->get('sales.walkin_customer_id', 0);
        $customer = \App\Modules\Customer\Models\Customer::query()->where('is_active', true)->when($walkIn > 0, fn ($q) => $q->whereKeyNot($walkIn))->orderBy('id')->firstOrFail();

        // ⓘ গ্রাহকের অগ্রিম — নগদ রসিদ ([[AGiftCardIsADebtUntilItIsSpentTest]]-এর একই প্রস্তুতি)
        $owes = $customer->outstanding();
        $vouchers = app(\App\Modules\Accounts\Services\VoucherService::class);
        $cash = \App\Modules\Accounts\Models\Account::query()->postable()->active()->where('money_kind', \App\Modules\Accounts\Models\Account::CASH)->orderBy('code')->firstOrFail();
        $vouchers->post($vouchers->create([
            'type' => \App\Modules\Accounts\Models\Voucher::RECEIPT, 'trx_date' => now()->toDateString(), 'branch_id' => CompanyContext::branchId(),
            'instrument' => 'cash', 'party_type' => 'customer', 'party_id' => $customer->id, 'narration' => 'Advance for the retail demo test',
        ], $vouchers->twoLineEntry(type: \App\Modules\Accounts\Models\Voucher::RECEIPT,
            fromAccountId: (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id, toAccountId: (int) $cash->id,
            amount: bcadd(bccomp($owes, '0', 4) > 0 ? $owes : '0', '1000', 4))));

        // ⓘ স্তর বদলের অনুমোদনের ধাপ — সইকারী আরেকজন
        $signer = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $signer->companies()->attach($this->company->id, ['is_active' => true]);
        $flow = \App\Models\ApprovalFlow::query()->create(['company_id' => $this->company->id, 'module' => \App\Modules\Promotion\Services\MemberTiers::MODULE,
            'action' => \App\Modules\Promotion\Services\MemberTiers::ACTION, 'threshold_amount' => null, 'is_active' => true]);
        \App\Models\ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => \App\Models\ApprovalFlowStep::BY_USER, 'approver_id' => $signer->id]);
        $sms = SmsOutbox::query()->count();

        $this->assertSame(0, Artisan::call('retail:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id, '--till' => $till->id]));
        $first = Artisan::output();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $credits = \App\Modules\Pos\Models\GiftCard::query()->where('kind', \App\Modules\Pos\Models\GiftCard::CREDIT)->where('note', 'like', RetailDemoSeeder::MARK.'%')->get();
        $this->assertCount(1, $credits, "⛔ স্টোর ক্রেডিট বসেনি:\n".$first);
        $card = $credits->first();
        // ⓘ ৳৫০০ অথবা অগ্রিম কম হলে পুরো অগ্রিম — প্রথম অগ্রিমওয়ালা গ্রাহক এই টেস্টেরটা না-ও হতে পারে
        $this->assertSame(1, bccomp((string) $card->balance, '0', 4), '⛔ শূন্যের স্টোর ক্রেডিট।');
        $this->assertLessThanOrEqual(0, bccomp((string) $card->balance, '500', 4), '⛔ স্টোর ক্রেডিট ৳৫০০-র বেশি।');
        $this->assertNotNull($card->customer_id);
        // ⓘ outstanding() is debit − credit: a debtor is > 0, money still held for them < 0 (the compare had its two sides swapped — rt22b)
        $this->assertLessThanOrEqual(0, bccomp((string) \App\Modules\Customer\Models\Customer::query()->findOrFail($card->customer_id)->outstanding(), '0', 4),
            '⛔ স্টোর ক্রেডিট অগ্রিমের চেয়ে বেশি দেওয়া হলো — গ্রাহক এখন দেনাদার।');

        $asks = \App\Modules\Promotion\Models\TierChange::query()->where('reason', 'like', RetailDemoSeeder::MARK.'%')->get();
        $this->assertCount(1, $asks, "⛔ স্তর বদলের আবেদন বসেনি:\n".$first);
        $this->assertSame(\App\Modules\Promotion\Models\TierChange::PENDING, $asks->first()->status, '⛔ আবেদন অনুমোদন ছাড়াই বসে গেল।');
        $this->assertNotNull($asks->first()->approval_id, '⛔ আবেদন সইয়ের সারিতে যায়নি।');
        $this->assertNotSame((int) $asks->first()->to_tier_id, (int) app(\App\Modules\Promotion\Services\MemberTiers::class)->rowOf((int) $asks->first()->customer_id)?->tier_id,
            '⛔ আবেদনেই গ্রাহকের স্তর বদলে গেল।');
        $this->assertSame($sms, SmsOutbox::query()->count(), '⛔ ডেমো থেকে SMS গেল।');

        $this->assertSame(0, Artisan::call('retail:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id, '--till' => $till->id]));
        $second = Artisan::output();
        $this->assertStringContainsString('Nothing added', $second, "⛔ দ্বিতীয়বারও সারি বসল:\n".$second);
        $this->assertSame(1, \App\Modules\Pos\Models\GiftCard::query()->where('kind', \App\Modules\Pos\Models\GiftCard::CREDIT)->where('note', 'like', RetailDemoSeeder::MARK.'%')->count());
        $this->assertSame(1, \App\Modules\Promotion\Models\TierChange::query()->where('reason', 'like', RetailDemoSeeder::MARK.'%')->count());

        $this->get(route('pos.store_credit'))->assertOk()->assertSee((string) $card->code);
        $this->get(route('pos.memberships'))->assertOk();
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
