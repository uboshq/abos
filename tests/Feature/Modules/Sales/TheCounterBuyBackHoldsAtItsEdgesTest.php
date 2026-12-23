<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\CounterOverride;
use App\Modules\Sales\Services\CounterPins;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারে পুরনো কেনা আর ফেরত-বদলের কিনারা (CO, ১৯ ডিসেম্বর ২০২৬) — [[AnOldPhoneBoughtIsPaidFromTheDrawerTest]] আর
 *   [[AnOldPhoneTakenInPaysPartOfTheBillTest]]-এর পাশে, তাদের কাজ দ্বিগুণ না করে।
 *
 * ⓘ যা ধরে: নগদ সীমা ০ বসানো থাকলে প্রতিটা কেনায় (১ টাকাতেও) আরেকজনের PIN, ঠিক PIN-এ কেনা হয়; ভুল PIN-এ কেনার কাগজ,
 *   ভাউচার, মজুদের পিস কিছুই লেখা হয় না; একই IMEI দ্বিতীয়বার কেনা যায় না (প্রথমটা অক্ষত);
 *   এক শাখায় বাঁধা কর্মী অন্য শাখার বিলের মাল ফেরত/বদলে নিতে পারেন না, কিছু লেখা হয় না — সব শাখার মালিক পারেন।
 */
final class TheCounterBuyBackHoldsAtItsEdgesTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const OLD = '350000999988880';

    private Company $company;

    private Product $phone;

    private Customer $seller;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        app(StandardChart::class)->install();

        $this->manager = User::factory()->create(['name' => 'Edge Manager', 'current_company_id' => $this->company->id]);
        $this->manager->companies()->attach($this->company->id, ['is_active' => true]);
        // ⛔ অনুমোদক এখন অনুমোদনের চাবিধারী ([[\App\Modules\Sales\Services\CounterOverride]], ২৩ ডিসেম্বর ২০২৬)
        CompanyContext::forCompany((int) $this->company->id, fn () => $this->manager->givePermissionTo(
            Permission::findOrCreate(CounterOverride::PERMISSION, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([$this->owner, $this->manager] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }
        $this->actingAs($this->owner);

        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        UsedGrade::ensureFor();
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->create(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId, 'price' => '999999999']);
        }

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->seller = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
    }

    public function test_a_cash_limit_of_zero_asks_a_pin_even_for_one_taka_and_the_right_pin_buys(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '0');
        $pos = app(PosService::class);

        $this->refused(fn () => $pos->buyBack($this->data('1')), 'trade_in.approver_id');
        $trade = $pos->buyBack($this->data('1', ['approver_id' => $this->manager->id, 'approver_pin' => '2580']));

        $this->assertSame((int) $this->manager->id, (int) $trade->approved_by);
    }

    public function test_a_wrong_pin_writes_nothing(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '0');
        $pos = app(PosService::class);

        foreach (['0000', '', '25801', 'abcd'] as $pin) {
            $this->refused(fn () => $pos->buyBack($this->data('500', ['approver_id' => $this->manager->id, 'approver_pin' => $pin])),
                $pin === '' ? null : 'trade_in.approver_pin');
        }
    }

    public function test_the_same_imei_cannot_be_bought_twice(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');
        $pos = app(PosService::class);
        $first = $pos->buyBack($this->data('5000'));
        $vouchers = Voucher::query()->count();

        try {
            $pos->buyBack($this->data('4000'));
            $this->fail('⛔ একই IMEI দ্বিতীয়বার কেনা হলো।');
        } catch (ValidationException) {
        }

        $this->assertSame(1, TradeIn::query()->count(), '⛔ দ্বিতীয় কেনার কাগজ রয়ে গেল।');
        $this->assertSame($vouchers, Voucher::query()->count(), '⛔ দ্বিতীয় কেনায় ড্রয়ার থেকে টাকা গেল।');
        $this->assertSame(0, bccomp('5000', (string) $first->fresh()->price, 4), 'প্রথম কেনা অক্ষত।');
    }

    public function test_a_branch_clerk_cannot_take_back_another_branchs_bill(): void
    {
        $here = (int) $this->company->defaultBranch()?->id;
        $away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'BB-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;
        $bill = new SalesInvoice;
        $bill->forceFill([
            'document_no' => 'AWAY-'.uniqid(), 'customer_id' => $this->seller->id, 'branch_id' => $away,
            'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '1000', 'discount' => '0', 'tax' => '0', 'total' => '1000', 'status' => DocumentStatus::CONFIRMED,
        ])->save();

        $this->assertSame((int) $bill->id, (int) app(PosService::class)->soldOn($bill->document_no)->id, 'দৃশ্যটাই বানানো যায়নি — মালিক বিলটা পান না।');

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $here, 'view_all_branches' => false]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($clerk->fresh());
        CompanyContext::set($this->company->id, $here);

        try {
            app(PosService::class)->takeBack(['document_no' => $bill->document_no, 'refund' => true],
                [['product_id' => $this->phone->id, 'qty' => '1']]);
            $this->fail('⛔ অন্য শাখার বিলের মাল ফেরত নেওয়া হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document_no', $e->errors());
        }

        $this->assertSame(0, DB::table('sal_returns')->where('sales_invoice_id', $bill->id)->count());
    }

    /** @return array<string, mixed> */
    private function data(string $price, array $change = []): array
    {
        return ['customer_id' => $this->seller->id, 'trade_in' => array_merge([
            'product_id' => $this->phone->id,
            'imei' => self::OLD,
            'grade_id' => UsedGrade::query()->where('code', 'C')->value('id'),
            'price' => $price,
            'nid' => '1990123456789',
            'declared' => true,
            'data_wiped' => true,
            'neir_checked' => true,
        ], $change)];
    }

    private function refused(callable $act, ?string $field): void
    {
        $vouchers = Voucher::query()->count();
        $trades = TradeIn::query()->count();

        try {
            $act();
            $this->fail('⛔ থামার কথা, ফোন কেনা হয়ে গেল।');
        } catch (ValidationException $e) {
            if ($field !== null) {
                $this->assertArrayHasKey($field, $e->errors(), '⛔ ভুল ঘরে থামল: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            }
        }

        $this->assertSame($trades, TradeIn::query()->count(), '⛔ থামা কেনার কাগজ রয়ে গেল।');
        $this->assertSame($vouchers, Voucher::query()->count(), '⛔ থামা কেনায় ড্রয়ার থেকে টাকা গেল।');
        $this->assertNull(SerialNumber::query()->numbered(self::OLD)->first(), '⛔ থামা কেনার ফোন মজুদে ঢুকল।');
    }
}
