<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Events\PrepaidUseReversed;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Models\LedgerEntry;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Wallet;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Tax;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * ⭐ লয়্যালটি আর গিফট কার্ডের জোড়া, বিলের দিক ([[BeautyCheckout::checkPrepaid()]], [[BeautyCheckout::settle()]]; পরিকল্পনা ৫৪):
 * "শেষ ও বিল"-এ সেবাটা প্যাকেজ বা ওয়ালেট থেকে — বিলের লাইন শূন্য; কাটা আগাম-ইঞ্জিনে (দায় → আয়) কেবল বিল নিশ্চিত হলে, একবারই;
 * ধরে রাখা বিল ফেলে দিলে কিছুই নড়ে না আর বুকিং আবার বিল হয়; একই প্যাকেজ দুই বেঁচে থাকা ধরে রাখা বিলে নয় (Tab3-এর review, ১৯ ডিসেম্বর);
 * যে প্যাকেজে সেবাটা নেই সেটা থামে আর কিছুই নড়ে না; গিফট কার্ড আর পয়েন্টের জের ফর্মে দেখায় (কাটা কাউন্টারে)।
 */
final class APackageOrWalletPaysForTheServiceAtTheBillTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $customer;

    private Service $service;

    private int $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        // ⛔ বিক্রির দাম-নিয়ম কড়া (নিচে নয়, 0%) — প্যাকেজ/সদস্যের দাম বিউটির ইঞ্জিনের, তবু বিল যায় ([[\App\Core\Contracts\BillPricedElsewhere::pricedLine()]])
        $rule = app(\App\Core\Services\SettingsService::class);
        $rule->set(\App\Modules\Sales\Models\PricingRule::POLICY, \App\Modules\Sales\Models\PricingRule::BLOCK);
        $rule->set(\App\Modules\Sales\Models\PricingRule::BELOW, true);
        $rule->set(\App\Modules\Sales\Models\PricingRule::TOLERANCE, '0');
        $rule->flush();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = (int) Customer::query()->orderBy('id')->value('id');
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');

        $product = Product::query()->create([
            'code' => 'BW-FACIAL-PPX', 'name_en' => 'Facial PPX', 'is_service' => true, 'sale_price' => '1500',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'FACIAL-PPX', 'name_en' => 'Facial PPX', 'duration_min' => 60, 'price' => '1500',
            'product_id' => $product->id,
        ]);
    }

    private function bookingInTheChair(string $price = '1500'): array
    {
        $at = Carbon::today()->setTime(12, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::IN_SERVICE,
            'customer_id' => $this->customer, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(),
        ]);
        $line = AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => $price,
        ]);

        return [$booking, $line];
    }

    private function package(array $lines): Package
    {
        $plan = PackagePlan::query()->create(['name_en' => 'Facial x3 PPX', 'price' => '3000', 'lines' => $lines]);

        return Package::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'price' => '3000',
            'units_total' => 3, 'units_left' => 3, 'lines' => $lines,
            'starts_on' => now()->toDateString(), 'expires_on' => now()->addMonth()->toDateString(), 'state' => 'active',
        ]);
    }

    private function moved(string $code, string $side): string
    {
        return bcadd((string) LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id)->sum($side), '0', 2);
    }

    /**
     * The cashier finishes the held bill on the counter - the real checkout route, nothing to pay when the package covered
     * it all (a zero bill reaches the books when every line was paid before; Abos CO, 19 Dec 2026). Called again on a
     * confirmed bill it only repeats the event, to show the listener takes each session once.
     */
    private function confirmed(Appointment $booking): SalesInvoice
    {
        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
        if ($invoice->status !== DocumentStatus::DRAFT) {
            event(\App\Modules\Sales\Events\InvoiceConfirmed::from($invoice->fresh()));

            return $invoice->fresh();
        }
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        $resumed = app(\App\Modules\Sales\Services\PosService::class)->resume($invoice->fresh());
        $lines = $resumed->lines->map(fn ($l): array => ['product_id' => $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate,
            'discount' => (string) ($l->discount ?? '0')])->values()->all();
        $total = (string) $resumed->fresh()->total;
        $this->post(route('sales.pos.checkout'), ['resumed_invoice_id' => $invoice->id, 'warehouse_id' => $this->warehouse, 'lines' => $lines]
            + (bccomp($total, '0', 4) > 0 ? ['paid' => $total] : []))->assertSessionHasNoErrors();
        $invoice = $invoice->fresh();
        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status, 'confirmed through the counter');

        return $invoice;
    }

    private function owed(string $code): string
    {
        return bcsub($this->moved($code, 'credit'), $this->moved($code, 'debit'), 2);
    }

    public function test_a_package_session_pays_for_the_service_and_the_bill_line_is_zero(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package([(string) $this->service->id => 3]);
        $key = 'package:'.$package->id;

        $this->get(route('beauty.checkout.booking', $booking->public_id))->assertOk()
            ->assertSee('data-checkout-prepaid="'.$line->id.'"', false)->assertSee($key, false)->assertSee('data-checkout-balances', false);

        $before = $this->moved(StandardChart::SERVICE_PACKAGES, 'debit');
        $sales = $this->moved(StandardChart::SALES, 'credit');
        $receivable = $this->moved(StandardChart::RECEIVABLE, 'debit');
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => $key]])
            ->assertSessionHasNoErrors();

        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
        $this->assertSame(['0.00'], $invoice->lines->map(fn ($l) => bcadd((string) $l->rate, '0', 2))->all(), 'the package paid, the counter takes nothing for it');
        $this->assertSame(3, (int) $package->fresh()->units_left, 'a held bill spends nothing');
        $this->assertSame(0, PrepaidUse::query()->count());
        $this->assertSame($before, $this->moved(StandardChart::SERVICE_PACKAGES, 'debit'));
        $this->assertSame($key, (string) $line->fresh()->prepaid_pick);

        $this->confirmed($booking);
        $this->confirmed($booking); // ⓘ দুবার শুনলেও একবারই
        $this->assertSame(2, (int) $package->fresh()->units_left);
        $this->assertSame(1, PrepaidUse::query()->where('idempotency_key', 'bwline:'.$line->id)->count());
        $this->assertSame(bcadd($before, '1000', 2), $this->moved(StandardChart::SERVICE_PACKAGES, 'debit'), 'one session = 3000 / 3 out of the liability');
        $this->assertSame(bcadd($sales, '1000', 2), $this->moved(StandardChart::SALES, 'credit'), 'the income comes from the liability, once');
        $this->assertSame(0, LedgerEntry::query()->where('source_type', SalesInvoice::drillSourceType())->where('source_id', $invoice->id)->count(),
            'a bill worth nothing with no goods: no receivable, no sale, no voucher');
        $this->assertNotSame('', (string) $invoice->fresh()->document_no);
        $this->assertSame($receivable, $this->moved(StandardChart::RECEIVABLE, 'debit'));
    }

    public function test_a_reversed_session_tells_its_listeners_where_it_was_used(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package([(string) $this->service->id => 3]);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'package:'.$package->id]])
            ->assertSessionHasNoErrors();
        $this->confirmed($booking);
        $use = PrepaidUse::query()->where('idempotency_key', 'bwline:'.$line->id)->firstOrFail();

        $heard = [];
        Event::listen(PrepaidUseReversed::class, function (PrepaidUseReversed $e) use (&$heard): void {
            $heard[] = $e->payload;
        });
        app(PrepaidEngine::class)->reverse((int) $use->id, 'wrong guest');

        $this->assertCount(1, $heard, 'one event, after the commit');
        $this->assertSame((int) $use->id, $heard[0]['use_id']);
        $this->assertSame('beauty_appointment_line', $heard[0]['source_type']);
        $this->assertSame((int) $line->id, $heard[0]['source_id']);
        $this->assertSame('1000.0000', $heard[0]['value']);
        $this->assertSame(3, (int) $package->fresh()->units_left, 'the session came back');
    }

    /** the bill page names the booked service in the reader's language (demo walk, 19 Dec 2026: "Blow-dry" on a Bengali screen) */
    public function test_the_bill_page_names_the_service_in_bengali_for_a_bengali_reader(): void
    {
        [$booking] = $this->bookingInTheChair();
        $this->service->forceFill(['name_bn' => 'ফেসিয়াল পিপিএক্স'])->save();
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $owner->forceFill(['locale' => 'bn'])->save();
        $this->actingAs($owner->fresh());

        $this->get(route('beauty.checkout.booking', $booking->public_id))->assertOk()->assertSee('ফেসিয়াল পিপিএক্স');
    }

    public function test_a_wallet_pays_the_line_price(): void
    {
        [$booking, $line] = $this->bookingInTheChair('1200');
        $wallet = Wallet::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'loaded' => '5000', 'released' => '0', 'state' => 'active',
        ]);

        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'wallet:'.$wallet->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame('0.00', bcadd((string) $wallet->fresh()->released, '0', 2), 'nothing leaves the wallet on a held bill');
        $this->confirmed($booking);

        $this->assertSame('1200.00', bcadd((string) $wallet->fresh()->released, '0', 2));
        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
        $this->assertSame('0.00', bcadd((string) $invoice->lines->first()->rate, '0', 2));
    }

    public function test_a_wallet_service_splits_out_its_vat_on_the_service_day_with_the_paisa_on_the_net(): void
    {
        $tax = Tax::query()->create(['company_id' => CompanyContext::id(), 'code' => 'VAT15-PPX', 'name_en' => 'VAT 15 PPX', 'rate' => '15',
            'kind' => 'vat', 'is_inclusive' => true, 'is_active' => true]);
        $this->service->forceFill(['vat_rate_id' => $tax->id])->save();
        $wallet = Wallet::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'loaded' => '5000', 'released' => '0', 'state' => 'active',
        ]);
        [$sales, $vat, $liability] = [$this->moved(StandardChart::SALES, 'credit'), $this->moved(StandardChart::VAT_PAYABLE, 'credit'), $this->moved(StandardChart::GIFT_CARD_LIABILITY, 'debit')];

        [$vatOwed, $salesOwed] = [$this->owed(StandardChart::VAT_PAYABLE), $this->owed(StandardChart::SALES)];

        [$booking, $line] = $this->bookingInTheChair('1000');
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'wallet:'.$wallet->id]])
            ->assertSessionHasNoErrors();
        $this->confirmed($booking);

        // 1000 × 15 ÷ 115 = 130.4347… → 130.43 VAT; the paisa stays on the net: 869.57
        $this->assertSame(bcadd($liability, '1000', 2), $this->moved(StandardChart::GIFT_CARD_LIABILITY, 'debit'), 'the whole amount leaves the wallet liability');
        $this->assertSame(bcadd($vat, '130.43', 2), $this->moved(StandardChart::VAT_PAYABLE, 'credit'));
        $this->assertSame(bcadd($sales, '869.57', 2), $this->moved(StandardChart::SALES, 'credit'));

        $use = PrepaidUse::query()->where('idempotency_key', 'bwline:'.$line->id)->firstOrFail();
        app(PrepaidEngine::class)->reverse((int) $use->id, 'wrong guest');
        $this->assertSame($vatOwed, $this->owed(StandardChart::VAT_PAYABLE), 'the reversal takes the VAT back too');
        $this->assertSame($salesOwed, $this->owed(StandardChart::SALES), 'and the net sale');
    }

    public function test_a_package_without_this_service_stops_the_bill_and_nothing_moves(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package(['999999' => 3]);

        $this->get(route('beauty.checkout.booking', $booking->public_id))->assertOk()->assertDontSee('package:'.$package->id, false);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'package:'.$package->id]])
            ->assertSessionHasErrors('prepaid.'.$line->id);

        $this->assertSame(BookingFlow::IN_SERVICE, $booking->fresh()->state, 'the whole bill rolled back');
        $this->assertNull($booking->fresh()->sales_invoice_id);
        $this->assertSame(3, (int) $package->fresh()->units_left);
        $this->assertSame(0, PrepaidUse::query()->count());
    }

    public function test_a_dropped_held_bill_spends_nothing_and_the_booking_bills_again(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package([(string) $this->service->id => 3]);
        $key = 'package:'.$package->id;
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => $key]])
            ->assertSessionHasNoErrors();
        $first = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);

        // ⓘ আরেক অতিথির বুকিং — একই প্যাকেজ, প্রথম বিল এখনো ধরে রাখা: না
        [$other, $otherLine] = $this->bookingInTheChair();
        $this->post(route('beauty.checkout.booking.store', $other->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$otherLine->id => $key]])
            ->assertSessionHasErrors('prepaid.'.$otherLine->id);

        $first->delete(); // ক্যাশিয়ার ধরে রাখা বিলটা ফেলে দিলেন
        $this->assertSame(3, (int) $package->fresh()->units_left);
        $this->assertSame(0, PrepaidUse::query()->count());

        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => $key]])
            ->assertSessionHasNoErrors();
        $second = (int) $booking->fresh()->sales_invoice_id;
        $this->assertNotSame((int) $first->id, $second, 'a new bill for the same booking');
        $this->assertSame($second, (int) $line->fresh()->sales_invoice_id);
        $this->confirmed($booking);
        $this->assertSame(2, (int) $package->fresh()->units_left);
        $this->assertSame(1, PrepaidUse::query()->count());
    }

    /**
     * ⭐ abos-64-এর review ৩ (CO, ১৯ ডিসেম্বর ২০২৬): আগাম থেকে দেওয়া সেবার বিল ফেরত হলে সেশন ফেরে, আয় থেকে দায়ে ফেরে;
     *   একই ফেরত আবার শুনলেও একবারই।
     */
    public function test_a_returned_bill_gives_the_package_session_and_the_liability_back_once(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package([(string) $this->service->id => 3]);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'package:'.$package->id]])
            ->assertSessionHasNoErrors();
        $invoice = $this->confirmed($booking);
        $this->assertSame(2, (int) $package->fresh()->units_left);
        $owedAfterUse = $this->owed(StandardChart::SERVICE_PACKAGES);

        $returns = app(\App\Modules\Sales\Services\SalesReturnService::class);
        $return = $returns->confirm($returns->create([
            'customer_id' => $invoice->customer_id, 'warehouse_id' => $invoice->warehouse_id, 'sales_invoice_id' => $invoice->id,
            'reason_code_id' => \App\Modules\MasterData\Models\ReasonCode::query()->inContext(\App\Modules\MasterData\Models\ReasonCode::SALES_RETURN)->value('id'),
            'trx_date' => Carbon::today()->toDateString(),
        ], [['product_id' => $this->service->product_id, 'sales_invoice_line_id' => $invoice->lines()->orderBy('line_no')->value('id'), 'qty' => '1']]));

        $this->assertSame(3, (int) $package->fresh()->units_left, 'the session came back');
        $this->assertSame(1, PrepaidUse::query()->where('reason', 'reversal')->count());
        $this->assertSame(bcadd($owedAfterUse, '1000', 2), $this->owed(StandardChart::SERVICE_PACKAGES), 'the session value is owed again');

        $this->assertSame(0, app(\App\Modules\Beauty\Prepaid\PrepaidReturns::class)->salesReturn($return->fresh()), 'heard twice, given back once');
        $this->assertSame(1, PrepaidUse::query()->where('reason', 'reversal')->count());
    }

    /**
     * A bill paid in full from a package, confirmed at the counter with nothing to pay, then cancelled by its cancellation
     * paper: the session comes back and the income turns back, once; the bill left no voucher of its own to reverse
     * (Abos CO, 19 Dec 2026). The counter's own zero sale stays refused
     * ([[TheSalonBillGoesToTheCounterTest]]).
     */
    public function test_a_package_bill_worth_nothing_is_cancelled_and_the_session_and_the_income_come_back_once(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package([(string) $this->service->id => 3]);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'package:'.$package->id]])
            ->assertSessionHasNoErrors();
        $owedBefore = $this->owed(StandardChart::SERVICE_PACKAGES);
        $sales = $this->owed(StandardChart::SALES);
        $invoice = $this->confirmed($booking);
        $this->assertSame(2, (int) $package->fresh()->units_left);
        $this->assertSame(bcadd($sales, '1000', 2), $this->owed(StandardChart::SALES));

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        app(\App\Modules\Sales\Services\SalesInvoiceCancellationService::class)->request($invoice->fresh(), $owner, 'wrong guest');
        $this->assertSame(DocumentStatus::CANCELLED, $invoice->fresh()->status);
        $this->assertSame(3, (int) $package->fresh()->units_left, 'the session came back');
        $this->assertSame($owedBefore, $this->owed(StandardChart::SERVICE_PACKAGES), 'owed again in full');
        $this->assertSame($sales, $this->owed(StandardChart::SALES), 'the income turned back');
        $this->assertSame(0, app(\App\Modules\Beauty\Prepaid\PrepaidReturns::class)->cancelled((int) $invoice->id, 'again'), 'heard twice, given back once');

    }

    /**
     * ⭐ CO, ১৯ ডিসেম্বর ২০২৬: ফেরত মেলে `bw_bill_lines.appointment_line_id` ধরে, ক্রম ধরে নয় — কাউন্টারে লাইনের ক্রম বদলালেও
     *   যে সেবার লাইন ফেরত হল, ঠিক সেই সেশনটাই ফেরে।
     */
    public function test_a_returned_line_gives_back_its_own_session_even_when_the_bill_lines_were_reordered(): void
    {
        [$booking, $first] = $this->bookingInTheChair();
        $product = Product::query()->create([
            'code' => 'BW-HAIR-PPX', 'name_en' => 'Hair PPX', 'is_service' => true, 'sale_price' => '900',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $hair = Service::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'code' => 'HAIR-PPX', 'name_en' => 'Hair PPX', 'duration_min' => 30, 'price' => '900',
            'product_id' => $product->id,
        ]);
        $at = Carbon::today()->setTime(13, 0);
        $second = AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $hair->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30), 'price' => '900',
        ]);
        $package = $this->package([(string) $this->service->id => 3, (string) $hair->id => 3]);
        $key = 'package:'.$package->id;
        $this->post(route('beauty.checkout.booking.store', $booking->public_id),
            ['warehouse_id' => $this->warehouse, 'prepaid' => [$first->id => $key, $second->id => $key]])->assertSessionHasNoErrors();
        $invoice = $this->confirmed($booking);
        $this->assertSame(2, (int) ((array) $package->fresh()->lines)[(string) $hair->id], 'both sessions were spent at the bill');

        // ⓘ কাউন্টারে ক্রম বদল — চুলের লাইন এখন প্রথমে
        $lines = $invoice->lines()->orderBy('line_no')->get();
        $this->assertCount(2, $lines);
        [$a, $b] = [$lines[0], $lines[1]];
        $aNo = (int) $a->line_no;
        $a->forceFill(['line_no' => 900])->save();
        $b->forceFill(['line_no' => $aNo])->save();
        $a->forceFill(['line_no' => $aNo + 1])->save();
        $hairInvoiceLine = $invoice->lines()->where('product_id', $product->id)->value('id');

        $returns = app(\App\Modules\Sales\Services\SalesReturnService::class);
        $returns->confirm($returns->create([
            'customer_id' => $invoice->customer_id, 'warehouse_id' => $invoice->warehouse_id, 'sales_invoice_id' => $invoice->id,
            'reason_code_id' => \App\Modules\MasterData\Models\ReasonCode::query()->inContext(\App\Modules\MasterData\Models\ReasonCode::SALES_RETURN)->value('id'),
            'trx_date' => Carbon::today()->toDateString(),
        ], [['product_id' => $product->id, 'sales_invoice_line_id' => $hairInvoiceLine, 'qty' => '1']]));

        $left = (array) $package->fresh()->lines;
        $this->assertSame(3, (int) $left[(string) $hair->id], 'the hair session came back');
        $this->assertSame(2, (int) $left[(string) $this->service->id], 'the facial session stays spent');
        $reversed = PrepaidUse::query()->where('reason', 'reversal')->get();
        $this->assertCount(1, $reversed);
        $this->assertSame((int) $second->id, (int) PrepaidUse::query()->where('source_type', 'beauty_appointment_line')
            ->where('reason', 'use')->where('source_id', $second->id)->value('source_id'));
        $this->assertSame((int) $hair->id, (int) $reversed->first()->service_id);
    }
}
