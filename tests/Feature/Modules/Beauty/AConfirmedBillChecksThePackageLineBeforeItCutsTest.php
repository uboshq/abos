<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Tip;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ Tab2-এর review (CO, 19 ডিসেম্বর 2026) — বিল নিশ্চিত হলে প্যাকেজ কাটার আগে বিলের লাইন মেলানো ([[BeautyCheckout::settle()]]):
 *   - কাউন্টারে প্যাকেজের লাইনে দাম বসালে বা লাইনটা মুছলে কাটা হয় না, কারণ লাইনে থাকে; আজকের পাতা আর বিলের পাতায় role="alert";
 *   - "আবার চালাও" ঠিক করার পরে একবারই কাটে, আর তখন সেই বিলের কমিশন বসে (শূন্যে আগে বসেনি);
 *   - টিপের ভাউচার আটকালে কারণ টিপে; পরে বসলে posted_on = ভাউচারের তারিখ;
 *   - আটকে থাকা প্যাকেজ (নিশ্চিত বিল, কাটা বাকি) আরেক বিলে বাছা যায় না; অন্য কোম্পানির বিল গোনায় আসে না।
 */
final class AConfirmedBillChecksThePackageLineBeforeItCutsTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $customer;

    private Service $service;

    private int $warehouse;

    private Professional $pro;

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
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');

        $product = Product::query()->create([
            'code' => 'BW-FACIAL-CHK', 'name_en' => 'Facial CHK', 'is_service' => true, 'sale_price' => '1500',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'FACIAL-CHK', 'name_en' => 'Facial CHK', 'duration_min' => 60, 'price' => '1500',
            'product_id' => $product->id,
        ]);
        $this->pro = Professional::query()->create(['display_name' => 'Rina CHK', 'engagement' => 'freelance']);
        PayTerm::query()->create(['professional_id' => $this->pro->id, 'freelance_percent' => '30']);
    }

    /** @return array{0: Appointment, 1: AppointmentLine} */
    private function bookingInTheChair(): array
    {
        $at = Carbon::today()->setTime(12, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::IN_SERVICE,
            'customer_id' => $this->customer, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(),
        ]);
        $line = AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'professional_id' => $this->pro->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '1500',
        ]);

        return [$booking, $line];
    }

    private function package(): Package
    {
        $lines = [(string) $this->service->id => 3];
        $plan = PackagePlan::query()->create(['name_en' => 'Facial x3 CHK', 'price' => '3000', 'lines' => $lines]);

        return Package::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'price' => '3000',
            'units_total' => 3, 'units_left' => 3, 'lines' => $lines,
            'starts_on' => now()->toDateString(), 'expires_on' => now()->addMonth()->toDateString(), 'state' => 'active',
        ]);
    }

    private function billFrom(Appointment $booking, AppointmentLine $line, Package $package, array $extra = []): SalesInvoice
    {
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'package:'.$package->id], ...$extra])
            ->assertSessionHasNoErrors();

        return SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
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

    private function serviceLine(SalesInvoice $invoice): SalesInvoiceLine
    {
        return SalesInvoiceLine::query()->where('sales_invoice_id', $invoice->id)->where('product_id', $this->service->product_id)->firstOrFail();
    }

    private function commissionFor(SalesInvoice $invoice): int
    {
        return CommissionLine::query()->where('source_ref', BeautyCommissionFeed::ref((int) $this->serviceLine($invoice)->id))->count();
    }

    public function test_the_package_line_is_tied_to_its_bill_line_even_without_a_professional(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $line->forceFill(['professional_id' => null])->save();
        $invoice = $this->billFrom($booking, $line, $this->package());

        $row = BillLine::query()->where('sales_invoice_id', $invoice->id)->where('appointment_line_id', $line->id)->first();
        $this->assertNotNull($row, 'every booking line gets its bill-line row, the package check needs it');
        $this->assertNull($row->professional_id);
        $this->assertSame((int) $this->serviceLine($invoice)->id, (int) $row->sales_invoice_line_id);
    }

    public function test_a_price_put_on_the_package_line_at_the_counter_stops_the_cut_and_says_why(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package();
        $invoice = $this->billFrom($booking, $line, $package);
        $this->serviceLine($invoice)->forceFill(['rate' => '1500', 'amount' => '1500'])->save(); // ⓘ কাউন্টারে দাম বসল

        $this->confirm($invoice);

        $this->assertSame(3, (int) $package->fresh()->units_left, 'the customer paid in cash, the package is not cut too');
        $this->assertSame(0, PrepaidUse::query()->count());
        $this->assertSame(__('beauty::prepaid.settle_line_priced', ['amount' => \App\Core\Support\Money::format('1500.0000')]), (string) $line->fresh()->settle_failed_reason);

        $this->get(route('beauty.today'))->assertOk()->assertSee('data-settle-stuck', false)->assertSee('role="alert"', false)
            ->assertSee((string) $line->fresh()->settle_failed_reason)->assertSee('data-settle-retry', false);
        $this->get(route('beauty.checkout.booking', $booking->public_id))->assertOk()->assertSee('data-settle-stuck', false);
    }

    /** the counter cannot drop the package line: a cart without it is refused, the bill stays held and nothing is cut */
    public function test_a_package_line_removed_at_the_counter_is_not_cut(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package();
        $invoice = $this->billFrom($booking, $line, $package);
        $others = SalesInvoiceLine::query()->where('sales_invoice_id', $invoice->id)->whereKeyNot($this->serviceLine($invoice)->id)->get()
            ->map(fn ($l): array => ['product_id' => $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate])->values()->all();
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        app(\App\Modules\Sales\Services\PosService::class)->resume($invoice->fresh());

        $this->post(route('sales.pos.checkout'), ['resumed_invoice_id' => $invoice->id, 'warehouse_id' => $this->warehouse,
            'lines' => $others])->assertSessionHasErrors('lines');

        $this->assertSame(DocumentStatus::DRAFT, $invoice->fresh()->status);
        $this->assertSame(3, (int) $package->fresh()->units_left);
    }

    public function test_run_again_cuts_once_after_the_fix_and_then_the_commission_lands(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package();
        $invoice = $this->billFrom($booking, $line, $package);
        $package->forceFill(['expires_on' => now()->subDay()->toDateString()])->save(); // ⓘ বিল ধরে থাকার মধ্যে মেয়াদ ফুরাল

        $this->confirm($invoice);
        $this->assertSame(3, (int) $package->fresh()->units_left);
        $this->assertNotNull($line->fresh()->settle_failed_reason, 'the engine refused, the reason is on the line');
        $this->assertSame(0, $this->commissionFor($invoice), 'no commission on a zero line while the session is not cut');

        $package->forceFill(['expires_on' => now()->addMonth()->toDateString()])->save();
        $this->post(route('beauty.checkout.settle', $invoice->id))->assertRedirect()->assertSessionHas('status');

        $this->assertSame(2, (int) $package->fresh()->units_left);
        $this->assertNull($line->fresh()->settle_failed_reason);
        $this->assertSame(1, $this->commissionFor($invoice), 'run again also gives the bill its commission, on the session value');
        $this->assertSame('1000.0000', bcadd((string) CommissionLine::query()->where('source_ref', BeautyCommissionFeed::ref((int) $this->serviceLine($invoice)->id))->value('base'), '0', 4));

        // ⓘ আর কিছু আটকে নেই — আবার চাপলে 404, কিছুই দুবার নয়
        $this->post(route('beauty.checkout.settle', $invoice->id))->assertNotFound();
        $this->confirm($invoice);
        $this->assertSame(2, (int) $package->fresh()->units_left);
        $this->assertSame(1, PrepaidUse::query()->count());
        $this->assertSame(1, $this->commissionFor($invoice));
        $this->get(route('beauty.today'))->assertOk()->assertDontSee('data-settle-stuck', false);
    }

    public function test_a_package_stuck_on_a_confirmed_bill_cannot_be_picked_on_another(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package();
        $invoice = $this->billFrom($booking, $line, $package);
        $package->forceFill(['expires_on' => now()->subDay()->toDateString()])->save();
        $this->confirm($invoice);
        $package->forceFill(['expires_on' => now()->addMonth()->toDateString()])->save();

        [$other, $otherLine] = $this->bookingInTheChair();
        $this->post(route('beauty.checkout.booking.store', $other->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$otherLine->id => 'package:'.$package->id]])
            ->assertSessionHasErrors('prepaid.'.$otherLine->id);
    }

    public function test_a_tip_voucher_that_fails_keeps_its_reason_and_lands_dated_when_run_again(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package();
        $account = (int) app(VoucherService::class)->moneyAccounts()->first()->id;
        $invoice = $this->billFrom($booking, $line, $package, ['money_account_id' => $account, 'tips' => [['name' => 'Rina CHK', 'amount' => '200']]]);

        // ⓘ বিল ধরে থাকার মধ্যে খাতটা আর টাকার খাত নেই — ভাউচার বসে না
        Tip::unposted()->where('sales_invoice_id', $invoice->id)->update(['money_account_id' => $this->brokenAccount()]);
        $this->confirm($invoice);
        $tip = Tip::unposted()->where('sales_invoice_id', $invoice->id)->firstOrFail();
        $this->assertNull($tip->voucher_id);
        $this->assertNotNull($tip->post_failed_reason);
        $this->get(route('beauty.today'))->assertOk()->assertSee('data-settle-stuck', false);

        Tip::unposted()->whereKey($tip->id)->update(['money_account_id' => $account]);
        $this->post(route('beauty.checkout.settle', $invoice->id))->assertRedirect();
        $tip = $tip->fresh();
        $this->assertNotNull($tip->voucher_id);
        $this->assertNull($tip->post_failed_reason);
        $this->assertSame(\App\Modules\Accounts\Models\Voucher::query()->findOrFail($tip->voucher_id)->trx_date->toDateString(), $tip->posted_on?->toDateString());
    }

    public function test_a_bill_of_another_company_is_not_reachable_from_run_again(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $invoice = $this->billFrom($booking, $line, $this->package());
        $this->confirm($invoice);
        $other = Company::query()->whereKeyNot(CompanyContext::id())->firstOrFail();
        SalesInvoice::query()->withoutGlobalScopes()->whereKey($invoice->id)->update(['company_id' => $other->id]);

        $this->post(route('beauty.checkout.settle', $invoice->id))->assertNotFound();
    }

    /** ভাউচার বসাতে যে খাত ভাঙে — টাকার খাতের তালিকায় নেই এমন হিসাব (চার্টের প্রথম আয়ের হিসাব) */
    private function brokenAccount(): int
    {
        $money = app(VoucherService::class)->moneyAccounts()->pluck('id')->map(fn ($id) => (int) $id)->all();

        return (int) \App\Modules\Accounts\Models\Account::query()->whereNotIn('id', $money)->where('is_group', false)->orderBy('id')->value('id');
    }
}
