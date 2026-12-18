<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\WonDeals;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Services\OpportunityService;
use App\Modules\Sales\Services\SalesQuotationService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৩ — ডিল থেকে কোটেশন, কোটেশন থেকে বিক্রয় আদেশ; ডিলের পাতায় দুটোই অবস্থাসহ।
 *
 * ⓘ কাগজ বিক্রির ([[SalesQuotationService]], [[WonDeals]]) — ডিলের পাতা শুধু দেখায় আর লিংক দেয়।
 */
final class ADealShowsItsQuoteAndTheOrderItBecameTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    public function test_the_deal_shows_its_quote_then_the_order_with_their_states(): void
    {
        $boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($boss);
        app(OpportunityService::class)->ensureStages();
        $customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        $deal = Opportunity::query()->first() ?? Opportunity::query()->forceCreate([
            'company_id' => $this->company->id, 'document_no' => 'OPP-T43', 'title' => 'Shop fit-out', 'customer_id' => $customer->id,
            'salesperson_user_id' => $boss->id,
            'stage_id' => DB::table('sal_opportunity_stages')->where('company_id', $this->company->id)->orderBy('id')->value('id'), 'estimated_value' => '1000', 'probability' => 50, 'created_by' => $boss->id,
        ]);

        $product = Product::query()->orderBy('id')->firstOrFail();
        $service = app(SalesQuotationService::class);
        $draft = $service->create([
            'customer_id' => $customer->id, 'trx_date' => now()->toDateString(), 'valid_until' => now()->addDays(10)->toDateString(),
            'header_discount' => '0',
        ], [['product_id' => $product->id, 'qty' => '2', 'rate' => '100.0000']]);
        $quotation = $service->accept($service->markSent($service->submit($draft)));
        $deal->forceFill(['sales_quotation_id' => $quotation->id])->saveQuietly();

        $this->actingAs($boss);
        $this->get(route('sales.opportunity.show', $deal->id))->assertOk()
            ->assertSee('data-deal-quotation', false)->assertSee($quotation->document_no)
            ->assertSee(route('sales.quotation.show', $quotation->id), false)
            ->assertSee(__('sales::quotation.status.'.SalesQuotation::ACCEPTED))
            ->assertSee(__('sales::crm.no_order_yet'));

        app(WonDeals::class)->win($quotation->fresh(), (int) $deal->id, (int) $boss->id);
        $order = SalesOrder::query()->where('sales_quotation_id', $quotation->id)->firstOrFail();

        $this->actingAs($boss);
        $this->get(route('sales.opportunity.show', $deal->id))->assertOk()
            ->assertSee('data-deal-order', false)->assertSee($order->document_no)
            ->assertSee(route('sales.order.show', $order->id), false)
            ->assertSee('data-order-state="'.$order->status.'"', false)
            ->assertDontSee(__('sales::crm.no_order_yet'));
    }
}
