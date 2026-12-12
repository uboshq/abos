<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Sales\Models\CounterEmi;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ কার্ডে কিস্তি (EMI) — সমন্বয়কারী, ১২ ডিসেম্বর ২০২৬ (গ্যাজেট কাউন্টার; পর্দা পরে, নমুনা ও মালিকের OK-র পরে)।
 *
 * ── হাতে মেলানো ─────────────────────────────────────────────────────
 *   বিল ৳44,839 · City Bank কার্ড · 12 মাস · দোকানের চার্জ 4.5%
 *   রসিদ ৳44,839 (Dr ব্যাংক / Cr পাওনা) — বিলের বাকি ০
 *   চার্জ ৳44,839 × 4.5% = 2,017.755 → ৳2,017.76 (Dr ৫২১০ ব্যাংকের চার্জ / Cr ব্যাংক)
 *   ব্যাংকের খাতে ৳44,839 − 2,017.76 = ৳42,821.24
 *
 * ── ⛔ থামে, কিছুই লেখা হয় না ────────────────────────────────────────
 * নগদ বা বিকাশে EMI · অন্য ব্যাংকের প্ল্যান · প্ল্যানের ন্যূনতমের নিচে · বন্ধ প্ল্যান · অন্য কোম্পানির/নেই এমন প্ল্যান।
 * ⓘ দরজা দিয়ে (HTTP), পর্দার ঘরের নামে: `payments[i][payment_method_id|amount|reference|emi_plan_id]`।
 */
final class ACardSaleInInstalmentsPaysTheShopLessTheBankChargeTest extends TestCase
{
    use RefreshDatabase;

    private const BILL = '44839';

    private Company $company;

    private Warehouse $warehouse;

    private Product $product;

    private Account $city;

    private Account $brac;

    private PaymentMethod $cityCard;

    private PaymentMethod $bracCard;

    private PaymentMethod $bkash;

    private EmiPlan $city12;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        // ⓘ তালিকার দামেই বেচা — কম দামের অনুমোদন এই পরীক্ষার বিষয় নয়
        $this->product = Product::query()->firstOrFail();
        $this->product->forceFill(['sale_price' => self::BILL])->saveQuietly();

        $this->city = $this->moneyAccount('1102-CITY', 'City Bank', StandardChart::BANK, Account::BANK);
        $this->brac = $this->moneyAccount('1102-BRAC', 'BRAC Bank', StandardChart::BANK, Account::BANK);
        $bkashAccount = $this->moneyAccount('1105-BKEMI', 'bKash', StandardChart::MOBILE_MONEY, Account::MFS);

        $this->cityCard = $this->method('CITYCARD', 'City Bank card', 'bank', $this->city);
        $this->bracCard = $this->method('BRACCARD', 'BRAC Bank card', 'bank', $this->brac);
        $this->bkash = $this->method('BKEMI', 'bKash', 'mfs', $bkashAccount);

        $this->city12 = app(EmiPlanService::class)->save([
            'payment_method_id' => $this->cityCard->id, 'months' => 12, 'merchant_rate' => '4.5', 'min_amount' => '5000',
        ]);
    }

    /** ⭐ হাতে মেলানো কেস — রসিদ পুরো টাকায়, চার্জ আলাদা, ব্যাংকে ৳42,821.24, বিলের বাকি ০ */
    public function test_the_hand_case_lands_the_bank_less_the_charge(): void
    {
        $this->checkout(['paid' => self::BILL, 'payments' => [
            ['payment_method_id' => (string) $this->cityCard->id, 'amount' => self::BILL, 'reference' => 'APR-1', 'emi_plan_id' => (string) $this->city12->id],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertSame(0, bccomp($invoice->dueAmount(), '0', 4), '⛔ বিলের বাকি ০ নয় — গ্রাহক পুরোটা দিয়েছেন, কিস্তি ব্যাংকের সাথে।');

        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)->sole();
        $this->assertSame(0, bccomp((string) $receipt->amount, '44839', 4), '⛔ রসিদ পুরো অঙ্কে নয়।');
        $this->assertStringContainsString($this->city12->label(), (string) $receipt->narration, '⛔ রসিদে প্ল্যান আর মেয়াদ নেই।');
        $this->assertStringContainsString('12', (string) $receipt->narration);

        $charge = Voucher::query()->where('type', Voucher::EXPENSE)->where('against_id', $invoice->id)->sole();
        $this->assertSame(DocumentStatus::CONFIRMED, $charge->status, '⛔ চার্জের ভাউচার পাকা নয় — ব্যাংকের খাত বিবরণীর সাথে মিলবে না।');
        $lines = $charge->lines()->get();
        $bankCharges = StandardChart::accountFor(StandardChart::BANK_CHARGES);
        $this->assertSame(0, bccomp((string) $lines->firstWhere('account_id', $bankCharges->id)?->debit, '2017.76', 4), '⛔ ৫২১০-এ ডেবিট ২,০১৭.৭৬ নয়।');
        $this->assertSame(0, bccomp((string) $lines->firstWhere('account_id', $this->city->id)?->credit, '2017.76', 4), '⛔ ব্যাংক থেকে ক্রেডিট ২,০১৭.৭৬ নয়।');
        $this->assertCount(2, $lines);

        $this->assertSame(0, bccomp($this->city->fresh()->balanceOn(), '42821.24', 4), '⛔ ব্যাংকের খাতে ৳42,821.24 নয়।');

        $emi = CounterEmi::query()->sole();
        $this->assertSame($invoice->id, (int) $emi->sales_invoice_id);
        $this->assertSame(12, $emi->months);
        $this->assertSame(0, bccomp((string) $emi->merchant_rate, '4.5', 4));
        $this->assertSame(0, bccomp((string) $emi->amount, '44839', 4));
        $this->assertSame(0, bccomp((string) $emi->charge, '2017.76', 4));
        $this->assertSame($receipt->id, (int) $emi->receipt_voucher_id);
        $this->assertSame($charge->id, (int) $emi->charge_voucher_id);
    }

    /** ⓘ ভাগ করে: কার্ডে EMI ৪০,০০০ + নগদ ৫,০০০ (ফেরত ১৬১) — চার্জ কেবল কার্ডের ভাগে, ফেরত নগদ থেকে */
    public function test_an_emi_part_beside_cash_charges_only_the_card_part(): void
    {
        $tillBefore = app(CashTillService::class)->ensurePrimaryTill()->account->balanceOn();

        $this->checkout(['paid' => '45000', 'payments' => [
            ['payment_method_id' => (string) $this->cityCard->id, 'amount' => '40000', 'reference' => 'APR-2', 'emi_plan_id' => (string) $this->city12->id],
            ['payment_method_id' => '', 'amount' => '5000', 'reference' => ''],
        ]])->assertSessionHasNoErrors();

        // ⓘ 40,000 × 4.5% = 1,800.00 → ব্যাংকে 38,200
        $this->assertSame(0, bccomp($this->city->fresh()->balanceOn(), '38200', 4), '⛔ ব্যাংকে ৩৮,২০০ নয়।');
        $till = app(CashTillService::class)->ensurePrimaryTill()->account->fresh()->balanceOn();
        $this->assertSame(0, bccomp(bcsub($till, $tillBefore, 4), '4839', 4), '⛔ ড্রয়ারে ৪,৮৩৯ নয় (৫,০০০ নেওয়া, ১৬১ ফেরত)।');
        $this->assertSame(0, bccomp((string) CounterEmi::query()->sole()->charge, '1800', 4));
        $this->assertSame(0, bccomp(SalesInvoice::query()->latest('id')->firstOrFail()->dueAmount(), '0', 4));
    }

    /** ⓘ ০% প্ল্যান (ব্যাংক নিজে চার্জ নেয় না) — খরচের ভাউচার নেই, ব্যাংকে পুরো টাকা, দাগ থাকে */
    public function test_a_zero_percent_plan_writes_no_charge(): void
    {
        $free = app(EmiPlanService::class)->save(['payment_method_id' => $this->cityCard->id, 'months' => 6, 'merchant_rate' => '0']);

        $this->checkout(['paid' => self::BILL, 'payments' => [
            ['payment_method_id' => (string) $this->cityCard->id, 'amount' => self::BILL, 'reference' => 'APR-3', 'emi_plan_id' => (string) $free->id],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(0, Voucher::query()->where('type', Voucher::EXPENSE)->count());
        $this->assertSame(0, bccomp($this->city->fresh()->balanceOn(), '44839', 4));
        $this->assertNull(CounterEmi::query()->sole()->charge_voucher_id);
    }

    /** ⛔ নগদে, বিকাশে, অন্য ব্যাংকের প্ল্যানে, ন্যূনতমের নিচে, বন্ধ প্ল্যানে — দরজাতেই থামে, বিল-রসিদ-চার্জ-দাগ কিছুই নয় */
    public function test_every_refusal_writes_nothing(): void
    {
        $brac6 = app(EmiPlanService::class)->save(['payment_method_id' => $this->bracCard->id, 'months' => 6, 'merchant_rate' => '3']);
        $off = app(EmiPlanService::class)->save(['payment_method_id' => $this->cityCard->id, 'months' => 24, 'merchant_rate' => '6', 'is_active' => false]);
        $plan = (string) $this->city12->id;

        $cases = [
            'নগদে EMI' => [['payment_method_id' => '', 'amount' => self::BILL, 'reference' => '', 'emi_plan_id' => $plan], 'payments'],
            'বিকাশে EMI' => [['payment_method_id' => (string) $this->bkash->id, 'amount' => self::BILL, 'reference' => 'TRX-1', 'emi_plan_id' => $plan], 'payments'],
            'অন্য ব্যাংকের প্ল্যান' => [['payment_method_id' => (string) $this->cityCard->id, 'amount' => self::BILL, 'reference' => 'APR-4', 'emi_plan_id' => (string) $brac6->id], 'payments'],
            'বন্ধ প্ল্যান' => [['payment_method_id' => (string) $this->cityCard->id, 'amount' => self::BILL, 'reference' => 'APR-5', 'emi_plan_id' => (string) $off->id], 'payments'],
            'নেই এমন প্ল্যান' => [['payment_method_id' => (string) $this->cityCard->id, 'amount' => self::BILL, 'reference' => 'APR-6', 'emi_plan_id' => '999999'], 'payments.0.emi_plan_id'],
        ];

        foreach ($cases as $why => [$row, $field]) {
            $this->assertNothingWritten($why, $field, ['paid' => self::BILL, 'payments' => [$row]]);
        }

        // ⓘ ন্যূনতম ৫,০০০ — কার্ডে ৪,০০০ EMI, বাকি নগদে
        $this->product->forceFill(['sale_price' => '4000'])->saveQuietly();
        $this->assertNothingWritten('ন্যূনতমের নিচে', 'payments', ['paid' => '4000', 'payments' => [
            ['payment_method_id' => (string) $this->cityCard->id, 'amount' => '4000', 'reference' => 'APR-7', 'emi_plan_id' => $plan],
        ]], '4000');
    }

    /** ⛔ প্ল্যান বসানোর পাহারা — কার্ড নয়, মেয়াদ চালু নয়, হার ১০০-এর বেশি, ন্যূনতম ঋণাত্মক, একই মেয়াদ দুবার */
    public function test_a_plan_is_refused_where_no_bank_would_offer_it(): void
    {
        $service = app(EmiPlanService::class);
        $refused = [
            'বিকাশে প্ল্যান' => [['payment_method_id' => $this->bkash->id, 'months' => 12, 'merchant_rate' => '4'], 'payment_method_id'],
            '৫ মাস' => [['payment_method_id' => $this->cityCard->id, 'months' => 5, 'merchant_rate' => '4'], 'months'],
            'হার ১০১%' => [['payment_method_id' => $this->cityCard->id, 'months' => 3, 'merchant_rate' => '101'], 'merchant_rate'],
            'হার ঋণাত্মক' => [['payment_method_id' => $this->cityCard->id, 'months' => 3, 'merchant_rate' => '-1'], 'merchant_rate'],
            'ন্যূনতম ঋণাত্মক' => [['payment_method_id' => $this->cityCard->id, 'months' => 3, 'merchant_rate' => '3', 'min_amount' => '-5'], 'min_amount'],
            '১২ মাস দুবার' => [['payment_method_id' => $this->cityCard->id, 'months' => 12, 'merchant_rate' => '5'], 'months'],
        ];

        foreach ($refused as $why => [$data, $field]) {
            try {
                $service->save($data);
                $this->fail("⛔ {$why}: প্ল্যান বসে গেছে।");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), "⛔ {$why}: ভুল ঘরে থামল — ".json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            }
        }

        $this->assertSame(1, EmiPlan::query()->count(), '⛔ প্রত্যাখ্যাত প্ল্যান বসে গেছে।');

        // ⓘ নিজেকে বদলানো "দুবার" নয়
        $same = $service->save(['payment_method_id' => $this->cityCard->id, 'months' => 12, 'merchant_rate' => '5', 'min_amount' => ''], $this->city12);
        $this->assertSame(0, bccomp((string) $same->fresh()->merchant_rate, '5', 4));
        $this->assertNull($same->fresh()->min_amount);
    }

    /** ⓘ প্রতিটা বার্তা দুই ভাষাতেই আছে, কাঁচা চাবি নয় */
    public function test_every_message_exists_in_both_languages(): void
    {
        $keys = ['sales::validation.emi_plan_unknown', 'sales::validation.emi_needs_card', 'sales::validation.emi_cash',
            'sales::validation.emi_other_bank', 'sales::validation.emi_below_minimum', 'sales::message.pos_emi_narration',
            'sales::message.pos_emi_charge_narration', 'master_data::emi.plan_label', 'master_data::emi.method_not_card',
            'master_data::emi.months_not_offered', 'master_data::emi.rate_out_of_range', 'master_data::emi.min_negative',
            'master_data::emi.plan_exists'];

        foreach (['bn', 'en'] as $locale) {
            foreach ($keys as $key) {
                $this->assertNotSame($key, __($key, [], $locale), "⛔ {$locale}: {$key} কাঁচা চাবি।");
            }
        }
    }

    // ── যন্ত্রপাতি ──────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $money */
    private function assertNothingWritten(string $why, string $field, array $money, string $rate = self::BILL): void
    {
        $before = [SalesInvoice::query()->count(), Voucher::query()->count(), CounterEmi::query()->count()];

        $this->checkout($money, $rate)->assertSessionHasErrors($field);

        $this->assertSame($before, [SalesInvoice::query()->count(), Voucher::query()->count(), CounterEmi::query()->count()],
            "⛔ {$why}: বিল, ভাউচার বা EMI-দাগ বসে গেছে।");
        $this->assertSame(0, bccomp($this->city->fresh()->balanceOn(), '0', 4), "⛔ {$why}: ব্যাংকের খাতে টাকা বসেছে।");
    }

    /** @param  array<string, mixed>  $money */
    private function checkout(array $money, string $rate = self::BILL): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => $rate]],
            ...$money,
        ]);
    }

    private function moneyAccount(string $code, string $name, string $parent, string $kind): Account
    {
        return Account::query()->create([
            'company_id' => $this->company->id,
            'code' => $code,
            'name_en' => $name,
            'name_bn' => $name,
            'parent_id' => StandardChart::find($parent)->id,
            'type' => Account::ASSET,
            'nature' => Account::DEBIT,
            'money_kind' => $kind,
            'is_active' => true,
            'status' => DocumentStatus::CONFIRMED,
        ]);
    }

    private function method(string $code, string $name, string $kind, Account $account): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'company_id' => $this->company->id,
            'code' => $code, 'name_en' => $name, 'name_bn' => $name, 'kind' => $kind,
            'account_id' => $account->id,
            'needs_reference' => true, 'is_active' => true,
        ]);
    }
}
