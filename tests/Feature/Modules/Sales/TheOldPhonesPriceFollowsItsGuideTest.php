<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\CounterOverride;
use App\Modules\Sales\Services\CounterPins;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ পুরনো ফোনের দাম গাইড মানে — মডেল × গ্রেড; বেশি দিলে, বা গাইডই না থাকলে, আরেকজনের PIN (NEXUS-এর নিয়ম, Nexus CO
 *   ১১ ডিসেম্বর ২০২৬: "গাইডের বেশি দামে অনুমোদন"; [[TradeInService::approverFor()]])।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - গাইডের তুলনা উল্টে দিলে বা তুলে দিলে — গাইডের বেশি দামের পরীক্ষা লাল।
 * - গাইড না থাকলে ছেড়ে দিলে — গাইড-নেই পরীক্ষা লাল।
 * - কাউন্টার approved_by নিজে না বসিয়ে পর্দারটা নিলে — পর্দার ঘর পরীক্ষা লাল।
 */
final class TheOldPhonesPriceFollowsItsGuideTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const NEW1 = '356938035643809';

    private const OLD1 = '490154203237518';

    private Product $phone;

    private Warehouse $here;

    private Customer $buyer;

    private User $owner;

    private User $manager;

    private int $gradeB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        app(StandardChart::class)->install();

        $this->manager = User::factory()->create(['name' => 'Floor Manager', 'current_company_id' => $company->id]);
        $this->manager->companies()->attach($company->id, ['is_active' => true]);
        // ⛔ অনুমোদক এখন অনুমোদনের চাবিধারী ([[\App\Modules\Sales\Services\CounterOverride]], ২৩ ডিসেম্বর ২০২৬)
        CompanyContext::forCompany((int) $company->id, fn () => $this->manager->givePermissionTo(
            Permission::findOrCreate(CounterOverride::PERMISSION, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([$this->owner, $this->manager] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }
        $this->actingAs($this->owner);

        // ⓘ ড্রয়ারে টাকা — নগদ শূন্যের নিচে নামে না ([[PutsMoneyInTheTill]]), আর পুরনো ফোন কেনার টাকা ড্রয়ার থেকেই যায়
        //   (Mac run exch3, ১২ ডিসেম্বর ২০২৬: খালি ড্রয়ার থেকে ১৫,০০০ বের হচ্ছিল না)
        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
        UsedGrade::ensureFor();
        $this->gradeB = (int) UsedGrade::query()->where('code', 'B')->value('id');

        TradeInGuide::query()->create(['model_product_id' => $this->phone->id, 'grade_id' => $this->gradeB, 'price' => '15000']);

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::NEW1]], ['kind' => 'imei', 'warehouse_id' => $this->here->id]);

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function oldPhone(string $price, array $change = []): array
    {
        return array_merge([
            'product_id' => $this->phone->id, 'imei' => self::OLD1, 'grade_id' => $this->gradeB, 'price' => $price,
            'nid' => '1990123456789', 'declared' => true, 'data_wiped' => true, 'neir_checked' => true,
        ], $change);
    }

    private function sell(array $tradeIn): SalesInvoice
    {
        return app(PosService::class)->checkout(
            ['warehouse_id' => $this->here->id, 'paid' => '50000', 'customer_id' => $this->buyer->id, 'trade_in' => $tradeIn],
            [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '50000', 'serials' => [self::NEW1], 'warranty_months' => 12]],
        )['invoice'];
    }

    private function refused(callable $act, string $field, ?string $message = null): void
    {
        $invoices = SalesInvoice::query()->count();

        try {
            $act();
            $this->fail("⛔ {$field}-এ থামার কথা, ফোন নেওয়া হয়ে গেল।");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), '⛔ ভুল ঘরে থামল: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            if ($message !== null) {
                $this->assertSame([$message], $e->errors()[$field]);
            }
        }

        $this->assertSame(0, TradeIn::query()->count(), "⛔ {$field}: থামা বদলের কাগজ রয়ে গেল।");
        $this->assertSame($invoices, SalesInvoice::query()->count(), "⛔ {$field}: থামা বদলে বিল বসে গেল।");
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first(), "⛔ {$field}: থামা বদলের ফোন মজুদে ঢুকল।");
    }

    /** ⭐ গাইডের মধ্যে — ঠিক গাইডের দামেও — কাউকে লাগে না, অনুমোদনের ঘর খালি */
    public function test_at_or_under_the_guide_nobody_else_is_needed(): void
    {
        $this->sell($this->oldPhone('15000'));

        $this->assertNull(TradeIn::query()->sole()->approved_by);
    }

    /** ⛔ গাইডের এক পয়সা বেশি — PIN ছাড়া থামে, বার্তায় গাইডের দাম */
    public function test_one_paisa_over_the_guide_needs_a_manager(): void
    {
        $this->refused(fn () => $this->sell($this->oldPhone('15000.01')), 'trade_in.approver_id',
            __('sales::trade_in.needs_approver_over_guide', ['guide' => Money::format('15000')]));
    }

    /** ⛔ এই গ্রেডের গাইডই নেই — কম দামেও PIN */
    public function test_a_grade_with_no_guide_needs_a_manager_even_for_one_taka(): void
    {
        $gradeA = (int) UsedGrade::query()->where('code', 'A')->value('id');

        $this->refused(fn () => $this->sell($this->oldPhone('1', ['grade_id' => $gradeA])), 'trade_in.approver_id',
            __('sales::trade_in.needs_approver_no_guide'));
    }

    /** ⛔ নিজে নিজের অনুমোদন নয়; ভুল PIN থামে; ম্যানেজারের PIN-এ হয়, আর তাঁর নাম কাগজে */
    public function test_over_the_guide_the_managers_pin_is_recorded(): void
    {
        $this->refused(fn () => $this->sell($this->oldPhone('18000', ['approver_id' => $this->owner->id, 'approver_pin' => '2580'])),
            'trade_in.approver_id', __('sales::trade_in.approver_is_you'));
        $this->refused(fn () => $this->sell($this->oldPhone('18000', ['approver_id' => $this->manager->id, 'approver_pin' => '0000'])),
            'trade_in.approver_pin');

        $this->sell($this->oldPhone('18000', ['approver_id' => $this->manager->id, 'approver_pin' => '2580']));

        $trade = TradeIn::query()->sole();
        $this->assertSame($this->manager->id, (int) $trade->approved_by);
        $this->assertSame(0, bccomp((string) $trade->price, '18000', 4));
    }

    /** ⛔ পর্দা নিজে "অনুমোদিত" লিখে পাঠালে কিছু হয় না — কাউন্টার নিজে বসায় */
    public function test_an_approved_by_sent_by_the_screen_is_ignored(): void
    {
        $this->refused(fn () => $this->sell($this->oldPhone('18000', ['approved_by' => $this->manager->id])), 'trade_in.approver_id');

        $this->sell($this->oldPhone('100', ['approved_by' => $this->manager->id]));
        $this->assertNull(TradeIn::query()->sole()->approved_by, '⛔ পর্দার পাঠানো approved_by কাগজে বসে গেল');
    }

    /** ⛔ পুরনো কেনায় নগদের সীমার মধ্যে হলেও গাইডের বেশি দামে PIN */
    public function test_a_buy_back_inside_the_cash_limit_but_over_the_guide_needs_a_manager(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '50000');
        $pos = app(PosService::class);

        $this->refused(fn () => $pos->buyBack(['customer_id' => $this->buyer->id, 'trade_in' => $this->oldPhone('16000')]),
            'trade_in.approver_id', __('sales::trade_in.needs_approver_over_guide', ['guide' => Money::format('15000')]));

        $pos->buyBack(['customer_id' => $this->buyer->id, 'trade_in' => $this->oldPhone('15000')]);
        $this->assertNull(TradeIn::query()->sole()->approved_by, 'গাইড আর সীমা দুটোর মধ্যে — কাউকে লাগে না');
    }
}
