<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Beauty\Services\BeautyReceipt;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesInvoiceService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটির থার্মাল রসিদ (abos-64): [[\App\Modules\Beauty\Http\Controllers\ReceiptController]] আর [[BeautyReceipt]]।
 *
 * দাবি:
 * - প্রতি সেবা-লাইনে কে করলেন; টিপ আলাদা সারিতে, বিলের মোটে নয়, টিপসহ মোট আলাদা।
 * - পরের বুকিং (এই বুকিং নয়) রসিদে।
 * - মতামতের QR-এর ঠিকানা আবার ছাপলেও একই, bw_reviews-এ একটাই সারি, কেবল sha256; ঠিকানাটা মতামতের পাতা খোলে।
 *   উত্তর এসে গেলে আর QR নেই।
 * - রসিদ PDF, কাগজ POS-এর রসিদের সেটিং (৫৮ মিমি চাইলে সেটাই); বিউটির বিল নয় → ৪০৪।
 */
final class TheSalonReceiptNamesWhoDidItTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    private int $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
    }

    /** @return array{0: SalesInvoice, 1: Appointment, 2: Customer} */
    private function billed(): array
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $product = Product::query()->create(['code' => 'BW-FACIAL', 'name_en' => 'Facial', 'is_service' => true, 'sale_price' => '2500',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $facial = Service::query()->create(['code' => 'FACIAL', 'name_en' => 'Facial', 'duration_min' => 60, 'price' => '2500', 'product_id' => $product->id]);
        $tania = Professional::query()->create(['display_name' => 'Tania', 'home_branch_id' => $this->branchId]);
        $at = CarbonImmutable::now('Asia/Dhaka')->startOfHour()->utc(); // ⓘ শাখার আজকের দিনেই

        $a = Appointment::query()->forceCreate(['company_id' => $this->companyId, 'branch_id' => $this->branchId, 'channel' => 'desk', 'customer_id' => $customer->id,
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $at, 'ends_at' => $at->addHour()]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->companyId, 'appointment_id' => $a->id, 'service_id' => $facial->id,
            'professional_id' => $tania->id, 'starts_at' => $at, 'ends_at' => $at->addHour(), 'price' => '2500']);
        // ⓘ পরের বুকিং — কাল
        $next = Appointment::query()->forceCreate(['company_id' => $this->companyId, 'branch_id' => $this->branchId, 'channel' => 'desk', 'customer_id' => $customer->id,
            'state' => BookingFlow::CONFIRMED, 'starts_at' => $at->addDay(), 'ends_at' => $at->addDay()->addHour()]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->companyId, 'appointment_id' => $next->id, 'service_id' => $facial->id,
            'starts_at' => $at->addDay(), 'ends_at' => $at->addDay()->addHour(), 'price' => '2500']);

        $cash = (int) app(VoucherService::class)->moneyAccounts()->first()->id;
        $made = app(BeautyCheckout::class)->billBooking((int) $a->id, $this->warehouse, [], [['name' => 'Tania', 'amount' => '200', 'professional_id' => $tania->id]], $cash);

        return [$made['invoice']->fresh(), $a->fresh(), $customer];
    }

    public function test_the_receipt_names_the_stylist_keeps_the_tip_apart_and_shows_the_next_booking(): void
    {
        [$invoice] = $this->billed();
        $data = app(BeautyReceipt::class)->data($invoice);

        $facial = collect($data['lines'])->firstWhere('name', 'Facial');
        $this->assertSame('Tania', $facial['by']);
        $this->assertSame([['name' => 'Tania', 'amount' => '200.0000']], $data['tips']);
        $this->assertSame(0, bccomp($data['grand'], bcadd((string) $invoice->total, '200', 4), 4), 'টিপ বিলের মোটের বাইরে, টিপসহ মোট আলাদা');
        $this->assertNotNull($data['next'], 'কালকের বুকিং');
        $this->assertStringContainsString('Facial', $data['next']['service']);
        $this->assertIsArray($data['prepaid']);
    }

    public function test_the_review_qr_is_stable_opens_the_review_page_and_goes_once_answered(): void
    {
        [$invoice, $booking] = $this->billed();
        $first = app(BeautyReceipt::class)->data($invoice)['reviewUrl'];
        $again = app(BeautyReceipt::class)->data($invoice)['reviewUrl'];

        $this->assertNotNull($first);
        $this->assertSame($first, $again, 'আবার ছাপলেও একই QR');
        $this->assertSame(1, Review::query()->where('appointment_id', $booking->id)->count());
        $token = substr((string) $first, -40);
        $this->assertSame(hash('sha256', $token), Review::query()->where('appointment_id', $booking->id)->value('token_hash'));
        $this->get($first)->assertOk();

        Review::query()->where('appointment_id', $booking->id)->update(['rating' => 5, 'answered_at' => now()]);
        $this->assertNull(app(BeautyReceipt::class)->data($invoice)['reviewUrl'], 'উত্তর এসেছে — আর জিজ্ঞাসা নয়');
    }

    public function test_the_receipt_prints_on_the_pos_roll_and_only_for_salon_bills(): void
    {
        [$invoice] = $this->billed();
        $this->get(route('beauty.checkout.receipt', $invoice->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('beauty.checkout.receipt', ['invoice' => $invoice->id, 'paper' => '58mm']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // ⓘ বিল কাউন্টারে গেছে, টাকা নেওয়া হয়নি — "রসিদ" নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬); টাকা নিলে তবে রসিদ
        $this->get(route('beauty.today'))->assertOk()->assertDontSee('data-today-action="receipt"', false);
        $this->payAtTheCounter($invoice);
        $this->get(route('beauty.today'))->assertOk()->assertSee('data-today-action="receipt"', false);

        $invoices = app(SalesInvoiceService::class);
        $other = $invoices->create(['customer_id' => Customer::query()->orderBy('id')->value('id'), 'warehouse_id' => $this->warehouse,
            'trx_date' => now()->toDateString()], [['product_id' => Product::query()->where('code', 'BW-FACIAL')->value('id'), 'qty' => '1', 'rate' => '100']]);
        $this->get(route('beauty.checkout.receipt', $other->id))->assertNotFound();
    }

    /** ⓘ কাউন্টারে রাখা বিলের টাকা নেওয়া — কাউন্টারের আসল পথে (AConfirmedBillChecksThePackageLineBeforeItCutsTest-এর একই ধাপ) */
    private function payAtTheCounter(SalesInvoice $invoice): void
    {
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        $resumed = app(\App\Modules\Sales\Services\PosService::class)->resume($invoice->fresh());
        $lines = $resumed->lines->map(fn ($l): array => ['product_id' => $l->product_id, 'qty' => (string) $l->qty, 'rate' => (string) $l->rate,
            'discount' => (string) ($l->discount ?? '0')])->values()->all();
        $total = (string) $resumed->fresh()->total;
        $sum = $resumed->lines->reduce(fn (string $c, $l): string => bcadd($c, bcsub(bcmul((string) $l->qty, (string) $l->rate, 4), (string) ($l->discount ?? '0'), 4), 4), '0');
        $total = bccomp($sum, $total, 4) > 0 ? $sum : $total;
        $this->post(route('sales.pos.checkout'), ['resumed_invoice_id' => $invoice->id, 'warehouse_id' => $this->warehouse, 'lines' => $lines]
            + (bccomp($total, '0', 4) > 0 ? ['paid' => $total] : []))->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->fresh()->status, 'কাউন্টারে টাকা নিয়ে বিল নিশ্চিত');
    }
}
