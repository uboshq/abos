<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ প্যাকেজের পণ্য-সারি বিলে খরচ হয় (CO, ১৯ ডিসেম্বর ২০২৬ — "প্যাকেজে পণ্য থাকলে বিলে সেটাও কাটা চাই, নইলে প্যাকেজ অসম্পূর্ণ"):
 *   - বুকিংয়ের বিলে পণ্যের লাইনে "প্যাকেজ থেকে" — বাকি পণ্যসহ প্যাকেজটা তালিকায়;
 *   - লাইন শূন্য দামে, প্যাকেজ কাটে বিল নিশ্চিত হলে — এককপ্রতি এক সারি, পণ্যের id আর বিক্রির দিনের প্রতি-একক মূল্যে; একবারই;
 *   - বাকির বেশি, আধা পরিমাণ বা পণ্যহীন প্যাকেজ — বিলই হয় না;
 *   - কাউন্টারে দাম বসালে কাটা হয় না, কারণ সারিতে; ঠিক করে "আবার চালাও" — একবারই কাটে;
 *   - একটা ব্যবহার ফেরালে পণ্যের সারিই ফেরে;
 *   - বিক্রেতার কমিশন সেবার মতোই — বিক্রির দিনের প্রতি-একক মূল্যে (CO ২০ ডিসেম্বর): শ্যাম্পু ×২ = ২ × ৫০০ × ৩০%; একক ফেরালে সেই অংশ উল্টো।
 */
final class APackageShampooIsGivenAtTheBillAndCountedOffThePackageTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $customer;

    private Service $service;

    private Product $shampoo;

    private int $warehouse;

    private Professional $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = (int) Customer::query()->orderBy('id')->value('id');
        $this->warehouse = (int) Warehouse::query()->where('branch_id', $this->branch)->orderByDesc('is_default')->value('id');

        $product = Product::query()->create([
            'code' => 'BW-FACIAL-PKP', 'name_en' => 'Facial PKP', 'is_service' => true, 'sale_price' => '2000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'FACIAL-PKP', 'name_en' => 'Facial PKP', 'duration_min' => 60, 'price' => '2000',
            'product_id' => $product->id,
        ]);
        $this->shampoo = Product::query()->create([
            'code' => 'SHAMPOO-PKP', 'name_en' => 'Shampoo PKP', 'sale_price' => '600',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        // the shampoo is on the shelf - a bill takes only what can be sold (Mac run bq3: "Shampoo PKP ... available 0")
        app(StockAdjustmentService::class)->settle($this->shampoo, Warehouse::query()->findOrFail($this->warehouse), '20',
            ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->firstOrFail(), null, null, '300');
        $this->seller = Professional::query()->create(['display_name' => 'Mita PKP', 'engagement' => 'freelance']);
        PayTerm::query()->create(['professional_id' => $this->seller->id, 'freelance_percent' => '30']);
    }

    private function booking(): Appointment
    {
        $at = Carbon::today()->setTime(12, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::IN_SERVICE,
            'customer_id' => $this->customer, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(),
        ]);
        AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'professional_id' => Professional::query()->create(['display_name' => 'Rina PKP', 'engagement' => 'freelance'])->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '2000',
        ]);

        return $booking;
    }

    /** ফেসিয়াল ×১ + শ্যাম্পু ×২, ৩০০০ টাকায় — প্রতি-একক মূল্য বিক্রির দিনে বসা (ফেসিয়াল ২০০০, শ্যাম্পু ৫০০) */
    private function package(bool $withShampoo = true): Package
    {
        $lines = [(string) $this->service->id => 1, ...($withShampoo ? ['p'.$this->shampoo->id => 2] : [])];
        $plan = PackagePlan::query()->create(['name_en' => 'Glow PKP', 'price' => '3000', 'lines' => $lines]);

        return Package::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'price' => '3000',
            'units_total' => array_sum($lines), 'units_left' => array_sum($lines), 'lines' => $lines,
            'unit_values' => [(string) $this->service->id => '2000.0000', ...($withShampoo ? ['p'.$this->shampoo->id => '500.0000'] : [])],
            'starts_on' => now()->toDateString(), 'expires_on' => now()->addMonth()->toDateString(), 'state' => 'active',
        ]);
    }

    private function billShampoo(Appointment $booking, Package $package, string $qty = '2'): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('beauty.checkout.booking.store', $booking->public_id), [
            'warehouse_id' => $this->warehouse,
            'products' => [['code' => 'SHAMPOO-PKP', 'qty' => $qty, 'prepaid' => 'package:'.$package->id, 'professional_id' => $this->seller->id]],
        ]);
    }

    /**
     * The cashier finishes the held bill on the counter - the real checkout route, with the lines as they stand and the
     * money they come to (nothing when the package covered it all); a forceFill(CONFIRMED) here skipped the counter and the
     * books (Abos CO, 19 Dec 2026).
     */
    private function confirm(SalesInvoice $invoice): void
    {
        if ($invoice->fresh()->status !== DocumentStatus::DRAFT) { // a bill already done: the counter will not take it again, the event comes twice at most
            event(\App\Modules\Sales\Events\InvoiceConfirmed::from($invoice->fresh()));

            return;
        }
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        $resumed = app(\App\Modules\Sales\Services\PosService::class)->resume($invoice->fresh());
        $lines = $resumed->lines->map(fn ($l): array => ['product_id' => $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate,
            'discount' => (string) ($l->discount ?? '0')])->values()->all();
        $total = (string) $resumed->fresh()->total;
        $sum = $resumed->lines->reduce(fn (string $c, $l): string => bcadd($c, bcsub(bcmul((string) $l->qty, (string) $l->rate, 4), (string) ($l->discount ?? '0'), 4), 4), '0');
        $total = bccomp($sum, $total, 4) > 0 ? $sum : $total; // a price put on a line pays for what the line now says
        $this->post(route('sales.pos.checkout'), ['resumed_invoice_id' => $invoice->id, 'warehouse_id' => $this->warehouse, 'lines' => $lines]
            + (bccomp($total, '0', 4) > 0 ? ['paid' => $total] : []))->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->fresh()->status, 'confirmed through the counter');
    }

    private function shampooLine(SalesInvoice $invoice): SalesInvoiceLine
    {
        return SalesInvoiceLine::query()->where('sales_invoice_id', $invoice->id)->where('product_id', $this->shampoo->id)->firstOrFail();
    }

    public function test_the_bill_page_offers_the_package_that_still_has_the_product(): void
    {
        $booking = $this->booking();
        $package = $this->package();
        $this->package(false); // ⓘ পণ্যহীন প্যাকেজ — পণ্যের তালিকায় আসে না

        $this->get(route('beauty.checkout.booking', $booking->public_id))->assertOk()
            ->assertSee('data-checkout-product-prepaid', false)
            ->assertSee('package:'.$package->id, false)
            ->assertSee('Shampoo PKP ×2');
    }

    public function test_the_shampoo_goes_at_zero_and_the_package_is_cut_once_when_the_bill_is_confirmed(): void
    {
        $booking = $this->booking();
        $package = $this->package();
        $this->billShampoo($booking, $package)->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);

        $line = $this->shampooLine($invoice);
        $this->assertSame(0, bccomp((string) $line->amount, '0', 4), 'the shampoo line is free, the package pays');
        $this->assertSame(0, bccomp((string) $line->qty, '2', 4));
        $row = BillLine::query()->where('sales_invoice_id', $invoice->id)->where('product_id', $this->shampoo->id)->firstOrFail();
        $this->assertSame('package:'.$package->id, (string) $row->prepaid_pick);
        $this->assertSame(2, (int) $row->prepaid_units);
        $this->assertSame(3, (int) $package->fresh()->units_left, 'nothing is cut while the bill is held');
        $this->assertSame(0, PrepaidUse::query()->count());

        $this->confirm($invoice);

        $package = $package->fresh();
        $this->assertSame(1, (int) $package->units_left);
        $this->assertSame(0, (int) $package->lines['p'.$this->shampoo->id]);
        $this->assertSame(1, (int) $package->lines[(string) $this->service->id], 'the facial is still there');
        $this->assertSame('1000.0000', bcadd((string) $package->released, '0', 4), 'two shampoos at 500 each');
        $uses = PrepaidUse::query()->orderBy('id')->get();
        $this->assertCount(2, $uses);
        foreach ($uses as $use) {
            $this->assertSame($this->shampoo->id, (int) $use->product_id);
            $this->assertNull($use->service_id);
            $this->assertSame('500.0000', bcadd((string) $use->value, '0', 4));
            $this->assertSame('beauty_bill_line', (string) $use->source_type);
        }
        $this->assertNull($row->fresh()->settle_failed_reason);

        // ⭐ বিক্রেতার কমিশন — ২ × ৫০০ (বিক্রির দিনের প্রতি-একক মূল্য) × ৩০%, শূন্যের ওপর নয়
        $commission = CommissionLine::query()->where('source_ref', BeautyCommissionFeed::ref((int) $line->id))->get();
        $this->assertCount(1, $commission);
        $this->assertSame($this->seller->id, (int) $commission[0]->professional_id);
        $this->assertSame('1000.0000', bcadd((string) $commission[0]->base, '0', 4));
        $this->assertSame(bcmul(bcmul('2', '500', 4), '0.30', 4), bcadd((string) $commission[0]->amount, '0', 4));

        $this->confirm($invoice); // ⓘ দুবার নিশ্চিত — কাটা একবারই, কমিশনও একবারই
        $this->assertSame(2, PrepaidUse::query()->count());
        $this->assertSame(1, (int) $package->fresh()->units_left);
        $this->assertSame(1, CommissionLine::query()->where('source_ref', BeautyCommissionFeed::ref((int) $line->id))->count());

        // ⓘ একটা একক ফেরালে কমিশনের সেই অর্ধেক উল্টো (−১৫০)
        app(PrepaidEngine::class)->reverse((int) $uses[0]->id, 'one shampoo came back');
        $back = CommissionLine::query()->where('source_ref', 'like', 'prepaid-rev:%@'.BeautyCommissionFeed::ref((int) $line->id))->get();
        $this->assertCount(1, $back);
        $this->assertSame('-150.0000', bcadd((string) $back[0]->amount, '0', 4));
    }

    public function test_more_than_is_left_half_a_unit_or_a_package_without_the_product_is_refused(): void
    {
        $booking = $this->booking();
        $package = $this->package();

        $this->billShampoo($booking, $package, '3')->assertSessionHasErrors('products');
        $this->billShampoo($booking, $package, '1.5')->assertSessionHasErrors('products');
        $this->billShampoo($booking, $this->package(false), '1')->assertSessionHasErrors('products');

        $this->assertNull($booking->fresh()->sales_invoice_id, 'no bill was made');
        $this->assertSame(0, PrepaidUse::query()->count());
        $this->assertSame(3, (int) $package->fresh()->units_left);
    }

    public function test_a_price_put_on_the_line_stops_the_cut_and_run_again_cuts_once_after_the_fix(): void
    {
        $booking = $this->booking();
        $package = $this->package();
        $this->billShampoo($booking, $package)->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
        $this->shampooLine($invoice)->forceFill(['rate' => '600', 'amount' => '1200'])->save(); // ⓘ কাউন্টারে দাম বসল

        $this->confirm($invoice);

        $row = BillLine::query()->where('sales_invoice_id', $invoice->id)->where('product_id', $this->shampoo->id)->firstOrFail();
        $this->assertSame(__('beauty::prepaid.settle_product_priced', ['amount' => \App\Core\Support\Money::format('1200.0000')]), (string) $row->settle_failed_reason);
        $this->assertSame(3, (int) $package->fresh()->units_left, 'the customer paid, the package is not cut too');
        $this->get(route('beauty.checkout.booking', $booking->public_id))->assertOk()->assertSee('data-settle-stuck', false)->assertSee('Shampoo PKP');

        $this->shampooLine($invoice)->forceFill(['rate' => '0', 'amount' => '0'])->save();
        $this->post(route('beauty.checkout.settle', $invoice->id))->assertRedirect()->assertSessionHas('status');

        $this->assertSame(1, (int) $package->fresh()->units_left);
        $this->assertNull($row->fresh()->settle_failed_reason);
        $this->post(route('beauty.checkout.settle', $invoice->id))->assertNotFound();
        $this->assertSame(2, PrepaidUse::query()->count());
    }

    public function test_a_shampoo_given_by_mistake_goes_back_to_the_package(): void
    {
        $booking = $this->booking();
        $package = $this->package();
        $this->billShampoo($booking, $package, '1')->assertSessionHasNoErrors();
        $this->confirm(SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id));
        $this->assertSame(1, (int) $package->fresh()->lines['p'.$this->shampoo->id]);

        $use = (int) PrepaidUse::query()->where('product_id', $this->shampoo->id)->value('id');
        app(PrepaidEngine::class)->reverse($use, 'given by mistake');

        $package = $package->fresh();
        $this->assertSame(2, (int) $package->lines['p'.$this->shampoo->id]);
        $this->assertSame(3, (int) $package->units_left);
        $this->assertSame($this->shampoo->id, (int) PrepaidUse::query()->where('reversal_of', $use)->value('product_id'));
    }

    public function test_a_wallet_cannot_be_used_for_a_product_through_the_engine(): void
    {
        $this->expectException(\App\Core\Engines\Prepaid\PrepaidRefused::class);
        app(PrepaidEngine::class)->use('wallet', 1, $this->customer, $this->branch, null, 'wallet-product-pkp', '100', null, null, null, null, $this->shampoo->id);
    }
}
