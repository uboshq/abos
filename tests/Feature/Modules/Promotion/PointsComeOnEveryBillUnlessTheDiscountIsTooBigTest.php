<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Promotion\Services\BillPointRule;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Promotion\Support\LoyaltyKind;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ পয়েন্ট-মেম্বারশিপের নমুনা "ওকে" (মালিক, ১৫ ডিসেম্বর ২০২৬) — প্রথম ধাপ।
 *
 *   ⓵ সেটিং চালু থাকলে অফার ছাড়াই প্রতি বিলে পয়েন্ট: ভ্যাট বাদে, সব ছাড়ের পরে যা দিলেন তার উপর
 *   ⓶ হাতের এক্সট্রা ছাড় সীমার বেশি হলে ঐ বিলে পয়েন্ট নেই — *"বেশি ডিসকাউন্ট দিলে প্রফিট কমে, আবার পয়েন্ট দিলে আবার সমস্যা"*
 *   ⓷ হাতে পয়েন্ট যোগ/বিয়োগ — কারণ বাধ্যতামূলক, বিয়োগ ব্যালান্সের বেশি নয়
 *   ⓸ খরচের সীমা — কমপক্ষে কত পয়েন্ট, বিলের সর্বোচ্চ কত %
 */
final class PointsComeOnEveryBillUnlessTheDiscountIsTooBigTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $settings = app(SettingsService::class);
        $settings->set('promotion.points_auto', true);
        $settings->set('promotion.points_per_amount', 100);
        $settings->set('promotion.points_no_earn_above_discount', 10);

        $this->buyer = Customer::query()->whereKeyNot((int) $settings->get('sales.walkin_customer_id', 0))->orderBy('id')->firstOrFail();
    }

    public function test_points_are_on_what_was_paid_and_stop_above_the_discount_limit(): void
    {
        $rule = app(BillPointRule::class);

        // ⓘ নমুনার উদাহরণ: ৫০,০০০ বিল
        $this->assertSame('500', $rule->pointsFor('50000', '50000', '0'));
        $this->assertSame('450', $rule->pointsFor('45000', '50000', '5000'), '⛔ ঠিক ১০% ছাড়ে পয়েন্ট থাকার কথা');
        $this->assertSame('0', $rule->pointsFor('44000', '50000', '6000'), '⛔ ১২% ছাড়েও পয়েন্ট এল');
        $this->assertTrue($rule->overDiscountCap('50000', '6000'));
        $this->assertSame('430', $rule->pointsFor('43000', '50000', '5000'), '⛔ পয়েন্টে কাটা অংশেও পয়েন্ট এল');

        app(SettingsService::class)->set('promotion.points_auto', false);
        $this->assertSame('0', $rule->pointsFor('50000', '50000', '0'), '⛔ সেটিং বন্ধ, তবু পয়েন্ট');
    }

    public function test_a_bill_earns_once_and_a_void_takes_it_back(): void
    {
        $ledger = app(LoyaltyLedger::class);

        $ledger->earnForBill((int) $this->buyer->id, '450', 'sales_invoice', 77001);
        $ledger->earnForBill((int) $this->buyer->id, '450', 'sales_invoice', 77001);

        $this->assertSame(0, bccomp($ledger->balance((int) $this->buyer->id), '450', 4), '⛔ একই বিলে দুইবার জমল');

        $ledger->reverse('sales_invoice', 77001);
        $this->assertSame(0, bccomp($ledger->balance((int) $this->buyer->id), '0', 4), '⛔ বাতিল বিলের পয়েন্ট রয়ে গেল');
    }

    public function test_a_manager_adds_and_removes_points_with_a_reason(): void
    {
        $this->owner->givePermissionTo(Permission::findOrCreate('promotion.loyalty', 'web'));
        $this->owner->givePermissionTo(Permission::findOrCreate('promotion.loyalty_adjust', 'web'));

        $this->get(route('promotion.loyalty.show', $this->buyer))->assertOk()->assertSee('data-loyalty-adjust', false);

        $this->post(route('promotion.loyalty.adjust', $this->buyer), ['direction' => 'add', 'points' => '50', 'note' => 'জন্মদিনের উপহার'])
            ->assertSessionHasNoErrors();

        $entry = LoyaltyEntry::query()->where('customer_id', $this->buyer->id)->latest('id')->firstOrFail();
        $this->assertSame(LoyaltyKind::ADJUST, $entry->kind);
        $this->assertSame('জন্মদিনের উপহার', $entry->note);

        // ⛔ কারণ ছাড়া নয়, ব্যালান্সের বেশি বিয়োগ নয়
        $this->post(route('promotion.loyalty.adjust', $this->buyer), ['direction' => 'add', 'points' => '5', 'note' => ''])
            ->assertSessionHasErrors('note');
        $this->post(route('promotion.loyalty.adjust', $this->buyer), ['direction' => 'remove', 'points' => '80', 'note' => 'ভুল'])
            ->assertSessionHasErrors('points');

        $this->post(route('promotion.loyalty.adjust', $this->buyer), ['direction' => 'remove', 'points' => '20', 'note' => 'ভুলে বেশি'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, bccomp(app(LoyaltyLedger::class)->balance((int) $this->buyer->id), '30', 4));
    }

    public function test_spending_points_keeps_to_the_minimum_and_the_bill_share(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('promotion.points_min_redeem', 100);
        $settings->set('promotion.points_max_bill_percent', 20);
        $rule = app(BillPointRule::class);

        try {
            $rule->checkSpend('50', '50', '10000');
            $this->fail('⛔ সর্বনিম্নের কম পয়েন্ট খরচ হলো');
        } catch (ValidationException) {
        }

        try {
            $rule->checkSpend('3000', '3000', '10000');
            $this->fail('⛔ বিলের ২০%-এর বেশি পয়েন্টে কাটা গেল');
        } catch (ValidationException) {
        }

        $rule->checkSpend('2000', '2000', '10000');
        $this->addToAssertionCount(1);
    }

    public function test_a_counter_bill_earns_the_points_by_itself(): void
    {
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);
        $till = app(CashTillService::class)->create(['name_en' => 'Counter P', 'name_bn' => 'কাউন্টার প', 'holder_id' => $this->owner->id]);
        app(ShiftService::class)->open($till, '0');

        $product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        $this->post(route('sales.pos.checkout', ['counter' => 1]), [
            'warehouse_id' => $warehouse->id,
            'customer_id' => $this->buyer->id,
            'paid' => '450',
            'idempotency_key' => 'test-bill-points',
            'lines' => [['product_id' => $product->id, 'qty' => '3', 'rate' => '150']],
        ])->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-bill-points')->firstOrFail();
        $earned = LoyaltyEntry::query()->where('source_id', $bill->id)->where('kind', LoyaltyKind::EARN->value)->whereNull('promotion_application_id')->sum('points');

        // ⓘ ৩ × ১৫০ = ৪৫০ টাকা, প্রতি ১০০ টাকায় ১ → ৪ পয়েন্ট
        $this->assertSame(0, bccomp((string) $earned, '4', 4), '⛔ কাউন্টারের বিলে নিজে থেকে পয়েন্ট জমেনি');
    }
}
