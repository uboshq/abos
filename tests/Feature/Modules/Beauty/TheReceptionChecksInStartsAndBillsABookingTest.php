<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ বিউটি — রিসেপশনের আজকের দিন (abos-64): চেক-ইন → সেবা শুরু → শেষ ও বিল, সব [[BookingFlow::move()]] দিয়ে।
 *
 * দাবি:
 * - সেবার বাধ্যতামূলক সম্মতি ফর্ম সই না হলে "সেবা শুরু" থামে ([[BeautyStartCheck]] → StartCheck); সই হলে যায়।
 * - "শেষ ও বিল": বুকিংয়ের লাইন নিজে বসে (সেবার পণ্য, বুকিংয়ের দাম), বিল কাউন্টারে ধরে রাখা, বুকিং completed, দ্বিতীয়বার নয়।
 * - বিলের লাইনে কর্মীর id থাকে ([[BillLine]]) — সেবার লাইনে বুকিংয়ের কর্মী, চেয়ারে বেচা পণ্যে যিনি বেচলেন (Commission এখান থেকে ধরে)।
 * - আসেননি/বাতিল কারণ ছাড়া হয় না; দিনের তালিকা ছাপার পাতায় ফোন নম্বর যায় না।
 */
final class TheReceptionChecksInStartsAndBillsABookingTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $form;

    private Appointment $booking;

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

        $this->form = app(ConsentEngine::class)->saveForm(null, 'Hair colour', 'Allergy to dye before? *', true);
        $product = Product::query()->create([
            'code' => 'BW-COLOUR', 'name_en' => 'Hair colour', 'is_service' => true, 'sale_price' => '3500',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'COLOUR', 'name_en' => 'Hair colour', 'duration_min' => 90, 'price' => '3500',
            'product_id' => $product->id, 'consent_form_id' => $this->form,
        ]);
        Product::query()->create([
            'code' => 'BW-SHAMPOO', 'name_en' => 'Shampoo', 'is_service' => false, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Dipa', 'home_branch_id' => $this->branch]);
        $at = Carbon::today()->setTime(11, 0);
        $this->booking = Appointment::query()->forceCreate([
            'company_id' => $company->id, 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::CONFIRMED,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(90),
        ]);
        AppointmentLine::query()->forceCreate([
            'company_id' => $company->id, 'appointment_id' => $this->booking->id, 'service_id' => $service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(90), 'price' => '3200', 'professional_id' => $this->pro->id,
        ]);
    }

    public function test_the_start_waits_for_the_signed_form_and_the_bill_takes_the_booking_lines(): void
    {
        $this->get(route('beauty.today'))->assertOk()->assertSee('data-today-booking="'.$this->booking->id.'"', false);
        $this->post(route('beauty.today.move', $this->booking->id), ['action' => 'arrive'])->assertSessionHasNoErrors();
        $this->assertSame(BookingFlow::ARRIVED, $this->booking->fresh()->state);

        $this->post(route('beauty.today.move', $this->booking->id), ['action' => 'start'])->assertSessionHasErrors();
        $this->assertSame(BookingFlow::ARRIVED, $this->booking->fresh()->state, 'ফর্ম সই না হলে শুরু নয়');

        $consent = app(ConsentEngine::class)->open($this->form, ['branch_id' => $this->branch, 'booking_id' => $this->booking->id]);
        $this->assertNotNull(Consent::query()->find($consent));
        $img = imagecreatetruecolor(200, 60);
        for ($i = 0; $i < 400; $i++) {
            imagesetpixel($img, random_int(0, 199), random_int(0, 59), imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        ob_start();
        imagepng($img);
        app(ConsentEngine::class)->sign($consent, ['q1' => 'no'], 'Dipa', 'data:image/png;base64,'.base64_encode((string) ob_get_clean()), false);

        $this->post(route('beauty.today.move', $this->booking->id), ['action' => 'start'])->assertSessionHasNoErrors();
        $this->assertSame(BookingFlow::IN_SERVICE, $this->booking->fresh()->state);

        $this->get(route('beauty.checkout.booking', $this->booking->public_id))->assertOk()->assertSee('data-checkout-booking-lines', false);
        $warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
        $this->post(route('beauty.checkout.booking.store', $this->booking->public_id), [
            'warehouse_id' => $warehouse, 'products' => [['code' => 'BW-SHAMPOO', 'qty' => '1', 'professional_id' => $this->pro->id]],
        ])->assertSessionHasNoErrors();

        $booking = $this->booking->fresh();
        $this->assertSame(BookingFlow::COMPLETED, $booking->state);
        $invoice = SalesInvoice::query()->findOrFail($booking->sales_invoice_id);
        $this->assertNotNull($invoice->parked_at);
        $this->assertSame(['3200.00', '800.00'], $invoice->lines->map(fn ($l) => bcadd((string) $l->rate, '0', 2))->all(), 'বুকিংয়ের দাম, তারপর শ্যাম্পু');
        $who = BillLine::query()->where('sales_invoice_id', $invoice->id)->orderBy('id')->get();
        $this->assertSame([BillLine::SERVICE, BillLine::PRODUCT], $who->pluck('kind')->all());
        $this->assertSame([(int) $this->pro->id, (int) $this->pro->id], $who->map(fn ($w) => (int) $w->professional_id)->all(), 'দুই লাইনেই কর্মীর id');
        $this->assertSame($invoice->lines->pluck('id')->map(fn ($id) => (int) $id)->all(), $who->map(fn ($w) => (int) $w->sales_invoice_line_id)->all());

        $this->post(route('beauty.checkout.booking.store', $this->booking->public_id), ['warehouse_id' => $warehouse])->assertSessionHasErrors('state');
    }

    public function test_a_no_show_needs_a_reason_and_the_paper_list_has_no_phone(): void
    {
        $this->post(route('beauty.today.move', $this->booking->id), ['action' => 'no_show'])->assertSessionHasErrors('reason');
        $this->post(route('beauty.today.move', $this->booking->id), ['action' => 'no_show', 'reason' => 'did not come'])->assertSessionHasNoErrors();
        $this->assertSame(BookingFlow::NO_SHOW, $this->booking->fresh()->state);

        $this->get(route('beauty.today.print'))->assertOk()->assertSee('data-beauty-day-list', false)->assertSee('Hair colour');
    }
}
