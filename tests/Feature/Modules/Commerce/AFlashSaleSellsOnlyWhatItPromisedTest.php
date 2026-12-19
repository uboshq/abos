<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Models\FlashSaleLine;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল:
 *    সইয়ের আগে দাম বদলায় না; সইয়ে, সময়ের ভেতরে তাকে সেলের দাম আর অর্ডারের সারিতে সেটাই;
 *    মোট আর ক্রেতাপিছু সীমা মানা হয়, ফুরোলে দোকানের দাম ফেরে; অর্ডার বাতিলে একক ফেরে; সময়ের বাইরে দোকানের দাম।
 */
final class AFlashSaleSellsOnlyWhatItPromisedTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private User $signer;

    /** @var list<Customer> */
    private array $buyers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBF', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBF', 'name_en' => 'Web Flash', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->buyers = $this->branchCustomers((int) $branch->id, 2);
        // ⓘ সীমা ক্রেতা বানানোর পরে — নতুন ক্রেতা সীমা নিয়ে জন্মান না (শূন্য মানে শূন্য), আগে বসালে তাঁর সীমা ০ থাকত (ch1, 20 Dec 2026)
        Customer::query()->update(['credit_limit' => '1000000000']);

        $this->signer = User::create(['name' => 'Flash Signer', 'email' => 'flash-signer@abos.test', 'password' => 'x']);
        $this->signer->companies()->attach($company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $company->id, fn () => $this->signer->assignRole(Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web')));

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_price_changes_only_after_the_signature_and_goes_into_the_order_line(): void
    {
        $flow = ApprovalFlow::create(['module' => 'commerce', 'action' => 'flash_sale', 'threshold_amount' => null]);
        ApprovalFlowStep::create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->signer->id]);

        // ⛔ দোকানের দামের বেশি বা সমান — ছাড় নয়
        $this->post(route('commerce.flash.store'), $this->form('170'))->assertSessionHasErrors('lines');

        $this->post(route('commerce.flash.store'), $this->form('120'))->assertSessionHasNoErrors();
        $sale = FlashSale::query()->sole();
        $this->post(route('commerce.flash.submit', $sale))->assertSessionHasNoErrors();
        $this->assertSame(FlashSale::PENDING, $sale->fresh()->status);
        $this->assertSame(0, bccomp('170', $this->price(), 4), 'সইয়ের আগে দাম বদলায় না');

        $pending = Approval::query()->where('module', 'commerce')->where('action', 'flash_sale')->where('status', Approval::PENDING)->sole();
        $this->actingAs($this->signer)->get(route('approval.inbox.show', $pending->id))->assertOk();
        app(ApprovalEngine::class)->approve($pending, $this->signer);

        $this->assertSame(FlashSale::APPROVED, $sale->fresh()->status);
        $this->assertSame(0, bccomp('120', $this->price(), 4));

        $order = $this->order($this->buyers[0], 2);
        $this->assertSame(0, bccomp('120', (string) $order->salesOrder()->firstOrFail()->lines()->firstOrFail()->rate, 4));
        $this->assertSame(0, bccomp('2', (string) FlashSaleLine::query()->sole()->units_sold, 4));
    }

    public function test_the_caps_hold_and_a_cancel_gives_the_units_back(): void
    {
        $this->post(route('commerce.flash.store'), $this->form('120', '3', '2'))->assertSessionHasNoErrors();
        $this->post(route('commerce.flash.submit', FlashSale::query()->sole()))->assertSessionHasNoErrors();
        $this->assertSame(FlashSale::APPROVED, FlashSale::query()->sole()->status, 'ছক নেই — সরাসরি');

        [$a, $b] = $this->buyers;
        $first = $this->order($a, 2);

        // ⛔ ক্রেতাপিছু 2
        $this->expectRefused(fn () => $this->order($a, 1));
        // ⛔ বাকি 1 — 2 নয়
        $this->expectRefused(fn () => $this->order($b, 2));

        $this->order($b, 1);
        $this->assertSame(0, bccomp('170', $this->price(), 4), 'ফুরোলে দোকানের দাম');

        app(OnlineOrders::class)->cancel($first, 'changed mind');
        $this->assertSame(0, bccomp('1', (string) FlashSaleLine::query()->sole()->units_sold, 4));
        $this->assertSame(0, bccomp('120', $this->price(), 4), 'বাতিলে একক ফেরে');
    }

    public function test_outside_its_time_the_shop_price_stays(): void
    {
        $this->post(route('commerce.flash.store'), [...$this->form('120'), 'starts_at' => now()->addHours(2)->format('Y-m-d\TH:i'), 'ends_at' => now()->addHours(4)->format('Y-m-d\TH:i')])
            ->assertSessionHasNoErrors();
        $this->post(route('commerce.flash.submit', FlashSale::query()->sole()))->assertSessionHasNoErrors();

        $this->assertSame(0, bccomp('170', $this->price(), 4));
        $this->travel(3)->hours();
        $this->assertSame(0, bccomp('120', $this->price(), 4));
        $this->travel(2)->hours();
        $this->assertSame(0, bccomp('170', $this->price(), 4));
    }

    /** @return array<string, mixed> */
    private function form(string $price, ?string $cap = null, ?string $perBuyer = null): array
    {
        return [
            'storefront_id' => $this->shop->id, 'name' => 'Tea hour',
            'starts_at' => now()->subMinute()->format('Y-m-d\TH:i'), 'ends_at' => now()->addHours(2)->format('Y-m-d\TH:i'),
            'lines' => [['product_id' => $this->tea->id, 'price' => $price, 'units_cap' => $cap, 'per_buyer' => $perBuyer]],
        ];
    }

    private function price(): string
    {
        return (string) app(ShopShelf::class)->lineFor($this->shop, $this->tea)->price;
    }

    private function order(Customer $buyer, int $qty): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => $buyer->id, 'fulfilment' => 'pickup', 'pickup_branch_id' => $this->shop->branch_id, 'pay_mode' => OnlineOrder::COD,
        ], [['product_id' => $this->tea->id, 'qty' => (string) $qty]]);
    }

    private function expectRefused(callable $fn): void
    {
        $before = OnlineOrder::query()->count();

        try {
            $fn();
            $this->fail('অর্ডার বসা উচিত ছিল না');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame($before, OnlineOrder::query()->count());
        }
    }
}
