<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Services\PosService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি — কাউন্টার রাখা বিল খুলে শেষ করলেও "কে করলেন" থাকে (Tab4-এর ধরা বাগ, CO ১৯ ডিসেম্বর)।
 *
 * ⛔ আগে: কাউন্টারের checkout রাখা বিলের লাইন নতুন করে লেখে (SalesInvoiceService::update → replaceLines → lines()->delete()),
 *   আর bw_bill_lines-এর FK cascadeOnDelete সারিগুলো মুছে দিত — কমিশন, রিপোর্ট, রসিদ কর্মী হারাত।
 *
 * দাবি (আসল কাউন্টারের পথ — park → resume → checkout):
 * - নিশ্চিত হওয়ার পরে প্রতিটা সেবা-লাইনের কর্মী বিলের **নতুন** লাইনে বাঁধা ([[BillLine::rebind()]], InvoiceConfirmed-এর প্রথম listener)।
 * - কাউন্টার লাইনের ক্রম উল্টে দিলেও কর্মী নিজের সেবার সাথেই থাকে।
 * - rebind আবার ডাকলে কিছু বদলায় না।
 */
final class TheCounterKeepsWhoDidTheWorkTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    private int $warehouse;

    /** @var array<string, array{product: Product, pro: Professional, service: Service}> */
    private array $work = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        // ⓘ সেলুনের বিল কাউন্টারে শেষ হয় — সেলুনের ধরনে কাউন্টার চালু (PlatformModules), ডিপোর নমুনা কোম্পানিতে হাতে (bq2: POST /sales/pos 404)
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
        foreach (['FACIAL' => ['Tania', '2500'], 'CUT' => ['Rumana', '800']] as $code => [$who, $price]) {
            $product = Product::query()->create(['code' => 'BW-'.$code, 'name_en' => $code, 'is_service' => true, 'sale_price' => $price,
                'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            $this->work[$code] = [
                'product' => $product,
                'pro' => Professional::query()->create(['display_name' => $who, 'home_branch_id' => $this->branchId]),
                'service' => Service::query()->create(['code' => $code, 'name_en' => $code, 'duration_min' => 30, 'price' => $price, 'product_id' => $product->id]),
            ];
        }
    }

    /** বুকিংয়ের বিল কাউন্টারে রাখা — দুই সেবা, দুই কর্মী */
    private function parked(): SalesInvoice
    {
        $at = CarbonImmutable::now('UTC')->startOfHour();
        $a = Appointment::query()->forceCreate(['company_id' => $this->companyId, 'branch_id' => $this->branchId, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $at, 'ends_at' => $at->addHour()]);
        foreach (['FACIAL', 'CUT'] as $i => $code) {
            AppointmentLine::query()->forceCreate(['company_id' => $this->companyId, 'appointment_id' => $a->id, 'service_id' => $this->work[$code]['service']->id,
                'professional_id' => $this->work[$code]['pro']->id, 'starts_at' => $at->addMinutes(30 * $i), 'ends_at' => $at->addMinutes(30 * ($i + 1)),
                'price' => (string) $this->work[$code]['product']->sale_price]);
        }
        $invoice = app(BeautyCheckout::class)->billBooking((int) $a->id, $this->warehouse)['invoice'];
        $this->assertSame(2, BillLine::query()->where('sales_invoice_id', $invoice->id)->whereNotNull('sales_invoice_line_id')->count());

        return $invoice;
    }

    /** কাউন্টার: খোলা, তারপর এই ক্রমে লাইন পাঠিয়ে শেষ — আসল checkout রুট */
    private function finishAtTheCounter(SalesInvoice $invoice, array $order): SalesInvoice
    {
        $resumed = app(PosService::class)->resume($invoice->fresh());
        $lines = [];
        $total = '0';
        foreach ($order as $code) {
            $line = $resumed->lines->firstWhere('product_id', $this->work[$code]['product']->id);
            $lines[] = ['product_id' => $line->product_id, 'qty' => '1', 'rate' => (string) $line->rate];
            $total = bcadd($total, (string) $line->rate, 4);
        }
        // ⓘ ভুল হলে আসল কারণটাই দেখাক (500 বা অন্য পথে থামলেও) — Mac রান bq1-এ কেবল "খসড়া রয়ে গেল" দেখা গিয়েছিল
        $this->withoutExceptionHandling();
        $this->post(route('sales.pos.checkout'), [
            'resumed_invoice_id' => $invoice->id,
            'warehouse_id' => $this->warehouse,
            'paid' => $total,
            'lines' => $lines,
        ])->assertSessionHasNoErrors()->assertSessionHas('saved');
        $this->withExceptionHandling();

        $done = $invoice->fresh();
        $this->assertContains($done->status, DocumentStatus::POSTED, 'বিল নিশ্চিত');

        return $done;
    }

    /** @return array<string, string> পণ্যের কোড => কর্মী, বিলের এখনকার লাইন ধরে */
    private function whoDid(SalesInvoice $invoice): array
    {
        $out = [];
        foreach (SalesInvoiceLine::query()->where('sales_invoice_id', $invoice->id)->get() as $line) {
            $row = BillLine::query()->where('sales_invoice_line_id', $line->id)->first();
            $code = substr((string) Product::query()->whereKey($line->product_id)->value('code'), 3);
            $out[$code] = (string) Professional::query()->whereKey($row?->professional_id)->value('display_name');
        }
        ksort($out);

        return $out;
    }

    public function test_finishing_a_held_bill_at_the_counter_keeps_each_stylist_on_her_line(): void
    {
        $done = $this->finishAtTheCounter($this->parked(), ['FACIAL', 'CUT']);

        $this->assertSame(['CUT' => 'Rumana', 'FACIAL' => 'Tania'], $this->whoDid($done));
        $this->assertSame(0, BillLine::query()->where('sales_invoice_id', $done->id)->whereNull('sales_invoice_line_id')->count());
        $this->assertSame(0, BillLine::rebind((int) $done->id), 'আবার ডাকলে কিছু বদলায় না');
    }

    public function test_the_counter_may_reorder_the_lines_and_the_stylist_follows_her_service(): void
    {
        $done = $this->finishAtTheCounter($this->parked(), ['CUT', 'FACIAL']);

        $this->assertSame(['CUT' => 'Rumana', 'FACIAL' => 'Tania'], $this->whoDid($done));
        $this->assertSame(2, BillLine::query()->where('sales_invoice_id', $done->id)->whereNotNull('sales_invoice_line_id')->count());
    }
}
