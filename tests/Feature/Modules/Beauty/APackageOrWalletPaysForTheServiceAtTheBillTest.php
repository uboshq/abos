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
use App\Modules\Accounts\Models\LedgerEntry;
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
 * ⭐ লয়্যালটি আর গিফট কার্ডের জোড়া, বিলের দিক ([[BeautyCheckout::payFromPrepaid()]]; পরিকল্পনা ৫৪):
 * "শেষ ও বিল"-এ সেবাটা প্যাকেজ বা ওয়ালেট থেকে — বিলের লাইন শূন্য, কাটা আগাম-ইঞ্জিনে (দায় → আয়), একবারই;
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
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => $key]])
            ->assertSessionHasNoErrors();

        $invoice = SalesInvoice::query()->findOrFail($booking->fresh()->sales_invoice_id);
        $this->assertSame(['0.00'], $invoice->lines->map(fn ($l) => bcadd((string) $l->rate, '0', 2))->all(), 'the package paid, the counter takes nothing for it');
        $this->assertSame(2, (int) $package->fresh()->units_left);
        $this->assertSame(1, PrepaidUse::query()->where('idempotency_key', 'bwline:'.$line->id)->count());
        $this->assertSame(bcadd($before, '1000', 2), $this->moved(StandardChart::SERVICE_PACKAGES, 'debit'), 'one session = 3000 / 3 out of the liability');
    }

    public function test_a_reversed_session_tells_its_listeners_where_it_was_used(): void
    {
        [$booking, $line] = $this->bookingInTheChair();
        $package = $this->package([(string) $this->service->id => 3]);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'package:'.$package->id]])
            ->assertSessionHasNoErrors();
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

    public function test_a_wallet_pays_the_line_price(): void
    {
        [$booking, $line] = $this->bookingInTheChair('1200');
        $wallet = Wallet::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'customer_id' => $this->customer, 'sold_branch_id' => $this->branch, 'loaded' => '5000', 'released' => '0', 'state' => 'active',
        ]);

        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse, 'prepaid' => [$line->id => 'wallet:'.$wallet->id]])
            ->assertSessionHasNoErrors();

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
}
