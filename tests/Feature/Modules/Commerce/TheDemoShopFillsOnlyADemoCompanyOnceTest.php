<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Commerce\Demo\CommerceDemoBuyers;
use App\Modules\Commerce\Demo\CommerceDemoExtras;
use App\Modules\Commerce\Demo\CommerceDemoSeeder;
use App\Modules\Commerce\Models\Bundle;
use App\Modules\Commerce\Models\ContentPage;
use App\Modules\Commerce\Models\Experiment;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Models\FreeDeliveryRule;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\QuoteRequest;
use App\Modules\Commerce\Models\Referral;
use App\Modules\Commerce\Models\SearchWord;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\ShopNotice;
use App\Modules\Commerce\Models\ShopPause;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Models\TradeCatalog;
use App\Modules\Commerce\Models\TradeMember;
use App\Modules\Commerce\Services\ShopPauses;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\ShipmentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The sample online shop ([[CommerceDemoSeeder]], `commerce:demo`; CO 19 Dec 2026): only with --demo in a demo company; one live shop,
 * 20 listings, 10 orders in every state (rider-delivered parcels with their COD, shop hand-overs billed, one returned against its
 * bill), a flash sale - and a second run adds nothing.
 */
final class TheDemoShopFillsOnlyADemoCompanyOnceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('commerce.enabled', true);
        config(['abos.demo_companies' => ['TDEPOT']]);
    }

    public function test_it_refuses_without_the_flag_and_outside_a_demo_company(): void
    {
        $this->artisan('commerce:demo', ['company' => 'TDEPOT', '--user' => $this->owner->id])->assertExitCode(1);
        $this->artisan('commerce:demo', ['company' => 'FMART', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(1);
        $this->assertSame(0, Storefront::query()->where('code', 'DEMOSHOP')->count());
    }

    /**
     * Demo Company signs every challan: the demo run stopped at the first shop hand-over with "sent for approval" (CO, 19 Dec 2026).
     * The run now ends; the held orders wait for that signature (nothing is signed for anyone), the rest of the shop is in.
     */
    public function test_where_the_company_signs_challans_the_run_ends_and_those_orders_wait_for_the_signature(): void
    {
        $signer = User::query()->whereKeyNot($this->owner->id)->orderBy('id')->value('id') ?? $this->owner->id;
        $flow = ApprovalFlow::query()->create(['company_id' => CompanyContext::id(), 'module' => 'sales', 'action' => 'challan',
            'document_type' => '', 'threshold_amount' => null, 'is_active' => true]);
        ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $signer]);

        $this->artisan('commerce:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);

        $this->assertSame(10, OnlineOrder::query()->where('note', 'like', 'demo:%')->count(), 'every order is placed');
        $this->assertSame(20, StorefrontProduct::query()->count());
        $this->assertNotNull(app(SettingsService::class)->get(CommerceDemoSeeder::MARK), 'the run finished');
        $waiting = Approval::query()->where('module', 'sales')->where('action', 'challan')->where('status', Approval::PENDING)->count();
        $this->assertGreaterThan(0, $waiting, 'the held challans are in the signer\'s inbox');
        $this->assertSame(0, Approval::query()->where('module', 'sales')->where('action', 'challan')->where('status', '!=', Approval::PENDING)->count(),
            'nothing was signed for anyone');
    }

    public function test_one_run_fills_the_shop_through_the_real_paths_and_a_second_run_adds_nothing(): void
    {
        // a demo company with no cash customer gets one (the Star Line restaurant run stopped on it - CO, 19 Dec 2026)
        app(SettingsService::class)->set('sales.walkin_customer_id', 0);
        $this->artisan('commerce:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);
        $this->assertNotNull(Customer::query()->find((int) app(SettingsService::class)->get('sales.walkin_customer_id', 0)), 'the cash customer is set');

        $shop = Storefront::query()->where('code', 'DEMOSHOP')->firstOrFail();
        $this->assertSame(StorefrontStatus::LIVE, $shop->status);
        $this->assertSame(20, StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->count());

        $orders = OnlineOrder::query()->where('storefront_id', $shop->id)->get();
        $this->assertCount(10, $orders);
        $this->assertEqualsCanonicalizing(['delivery', 'pickup'], $orders->map(fn ($o) => $o->fulfilment->value)->unique()->values()->all());
        $this->assertSame(2, $orders->where('status', OnlineOrderStatus::PLACED)->count());
        $this->assertGreaterThanOrEqual(5, $orders->where('status', OnlineOrderStatus::HANDED_OVER)->count());

        $parcels = Shipment::query()->whereIn('online_order_id', $orders->pluck('id'))->get();
        $this->assertSame(3, $parcels->count(), 'three orders went out with the own rider');
        $delivered = $parcels->where('status', ShipmentStatus::DELIVERED);
        $this->assertCount(2, $delivered);
        foreach ($delivered as $parcel) {
            $this->assertNotNull($parcel->cod_voucher_id, 'the cash the rider collected is in the books');
        }

        $returned = OnlineReturn::query()->whereIn('online_order_id', $orders->pluck('id'))->get();
        $this->assertCount(1, $returned);
        $back = SalesReturn::query()->findOrFail($returned->first()->sales_return_id);
        $this->assertSame(DocumentStatus::CONFIRMED, $back->status, 'the return went back through its bill');
        $this->assertSame(DocumentStatus::CONFIRMED, SalesInvoice::query()->findOrFail($back->sales_invoice_id)->status);

        $flash = FlashSale::query()->where('storefront_id', $shop->id)->firstOrFail();
        $this->assertContains($flash->status, [FlashSale::APPROVED, FlashSale::PENDING], 'sent - live, or waiting for its signature');
        $this->assertSame(4, $flash->lines()->count());

        // second batch (demo walk, 20 Dec 2026) - the shop's set-up and marketing screens are not empty
        $this->assertNotNull(app(SettingsService::class)->get(CommerceDemoExtras::MARK), 'the second batch finished');
        $this->assertSame(1, FreeDeliveryRule::query()->where('storefront_id', $shop->id)->count());
        $this->assertSame(1, Experiment::query()->where('storefront_id', $shop->id)->where('status', Experiment::RUNNING)->count(), 'one test runs');
        $this->assertSame(1, Experiment::query()->where('storefront_id', $shop->id)->where('status', Experiment::DRAFT)->count(), 'the other waits');
        $this->assertSame(2, Bundle::query()->where('storefront_id', $shop->id)->count());
        $this->assertSame(6, Bundle::query()->where('storefront_id', $shop->id)->withCount('items')->get()->sum('items_count'));
        $this->assertSame(3, ContentPage::query()->where('storefront_id', $shop->id)->where('is_published', true)->count());
        $this->assertSame(4, SearchWord::query()->where('storefront_id', $shop->id)->count());
        $this->assertSame(1, ShopNotice::query()->where('storefront_id', $shop->id)->count());
        $this->assertSame(1, ShopPause::query()->where('storefront_id', $shop->id)->count(), 'a closing day is planned');
        $this->assertNull(app(ShopPauses::class)->current($shop), 'the demo shop stays open today');

        // third batch - the buyer-side screens, on the orders the first batch placed
        $this->assertNotNull(app(SettingsService::class)->get(CommerceDemoBuyers::MARK), 'the third batch finished');
        $referral = Referral::query()->where('storefront_id', $shop->id)->sole();
        $this->assertSame(Referral::PENDING, $referral->status, 'the friend is brought, the reward waits for the bill');
        $this->assertSame((int) $referral->referrer_id, (int) Customer::query()->findOrFail($referral->customer_id)->referred_by_id);
        $this->assertSame(1, Subscription::query()->where('storefront_id', $shop->id)->where('status', Subscription::ACTIVE)->count());
        $asked = QuoteRequest::query()->where('storefront_id', $shop->id)->sole();
        $this->assertNotNull($asked->sales_quotation_id, 'the price asked is a real quotation');
        $trade = Customer::query()->where('branch_id', $shop->branch_id)->where('is_active', true)
            ->whereHas('partyType', fn ($q) => $q->whereIn('segment', [\App\Modules\MasterData\Support\PartyKinds::B2B, \App\Modules\MasterData\Support\PartyKinds::CHANNEL]))->exists();
        $this->assertSame($trade ? 2 : 0, TradeMember::query()->count(), 'trade people only on a trade customer that is already there');
        $this->assertSame($trade ? 1 : 0, TradeCatalog::query()->where('storefront_id', $shop->id)->count());

        $counts = fn (): array => [OnlineOrder::query()->count(), Shipment::query()->count(), OnlineReturn::query()->count(), SalesInvoice::query()->count(),
            SalesReturn::query()->count(), FlashSale::query()->count(), StorefrontProduct::query()->count(), FreeDeliveryRule::query()->count(),
            Experiment::query()->count(), Bundle::query()->count(), ContentPage::query()->count(), SearchWord::query()->count(),
            ShopNotice::query()->count(), ShopPause::query()->count(), Referral::query()->count(), Subscription::query()->count(),
            QuoteRequest::query()->count(), TradeMember::query()->count(), TradeCatalog::query()->count()];
        $before = $counts();
        $this->artisan('commerce:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);
        $this->assertSame($before, $counts(), 'a second run adds nothing');

        // without the mark (a run stopped half way) every step finds what is there and goes on from it
        app(SettingsService::class)->set(CommerceDemoSeeder::MARK, '');
        app(SettingsService::class)->set(CommerceDemoExtras::MARK, '');
        app(SettingsService::class)->set(CommerceDemoBuyers::MARK, '');
        $this->artisan('commerce:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);
        $this->assertSame($before, $counts(), 'step by step, nothing twice');
    }
}
