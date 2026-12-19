<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Backbar\BackbarEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesReturnService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ বিউটি — ব্যাকবার, ওয়াক-ইন আর ফেরতের পথ (abos-64): একই [[BackbarEngine]]।
 *
 * দাবি:
 * - ওয়াক-ইন টোকেনের বিল হলে (টোকেন শেষ → TicketDone) বিলের সেবার রেসিপির মাল একবারই মজুদ থেকে কমে; আবার ডাকলে কিছু বাড়ে না।
 * - বুকিংয়ের বিল ফেরত হলে (আসল SalesReturnService নিশ্চিত → SalesReturnConfirmed) মাল মজুদে ফেরে — বের হওয়ার দরে,
 *   মাঝখানে নতুন দামি মাল এলেও; ফেরত দুবার চললেও একবারই।
 * - ওয়াক-ইনের বিল ফেরত হলেও টোকেনের মাল ফেরে।
 * - ধরে রাখা ওয়াক-ইন বিল ফেলে দিলে মাল ফেরে না (CO, সিদ্ধান্ত ক) — কেবল টোকেনের ইতিহাসে একবার "বিল ফেলা হয়েছে, মাল খরচ হয়েছে"।
 */
final class AWalkInsTubesLeaveOnceAndComeBackWithTheBillTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private int $branch;

    private Warehouse $warehouse;

    private Product $colourSale;

    private Service $service;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->withoutGlobalScopes()->where('company_id', $this->company)->whereNull('deleted_at')->where('branch_id', $this->branch)->orderByDesc('is_default')->orderBy('id')->first()
            ?? Warehouse::query()->withoutGlobalScopes()->where('company_id', $this->company)->whereNull('deleted_at')->orderByDesc('is_default')->orderBy('id')->firstOrFail();
        foreach (['DYE' => '500', 'DEV' => '1000'] as $code => $stock) {
            $this->p[$code] = Product::query()->create(['code' => 'BW-'.$code, 'name_en' => $code, 'is_service' => false, 'sale_price' => '0',
                'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            $this->stockIn($code, $stock, '2');
        }
        $this->colourSale = Product::query()->create(['code' => 'BW-COLOUR', 'name_en' => 'Colour', 'is_service' => true, 'sale_price' => '3000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->create(['code' => 'COLOUR', 'name_en' => 'Colour', 'duration_min' => 60, 'price' => '3000', 'product_id' => $this->colourSale->id]);
        foreach ([['DYE', '60', 'colour'], ['DEV', '90', 'developer']] as [$code, $qty, $role]) {
            ServiceRecipe::query()->create(['service_id' => $this->service->id, 'product_id' => $this->p[$code]->id, 'qty' => $qty, 'unit' => 'g', 'role' => $role]);
        }
    }

    private function stockIn(string $code, string $qty, string $cost): void
    {
        app(StockAdjustmentService::class)->settle($this->p[$code], $this->warehouse, $qty,
            ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->firstOrFail(), null, null, $cost);
    }

    private function onHand(string $code): string
    {
        return bcadd(app(StockService::class)->floorQty($this->p[$code], $this->warehouse), '0', 2);
    }

    /** আসল নিশ্চিত বিল — সেবা-পণ্য ১টা */
    private function confirmedBill(): SalesInvoice
    {
        $invoices = app(SalesInvoiceService::class);

        return $invoices->confirm($invoices->create([
            'customer_id' => Customer::query()->orderBy('id')->value('id'),
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => Carbon::today()->toDateString(),
        ], [['product_id' => $this->colourSale->id, 'qty' => '1', 'rate' => '3000']]))->fresh('lines');
    }

    private function giveBack(SalesInvoice $bill): void
    {
        $returns = app(SalesReturnService::class);
        $returns->confirm($returns->create([
            'customer_id' => $bill->customer_id,
            'warehouse_id' => $bill->warehouse_id,
            'sales_invoice_id' => $bill->id,
            'reason_code_id' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->value('id'),
            'trx_date' => Carbon::today()->toDateString(),
        ], [['product_id' => $this->colourSale->id, 'sales_invoice_line_id' => $bill->lines->first()->id, 'qty' => '1']]));
    }

    /**
     * 🔴 Tab3-এর ধরা (১৯ ডিসেম্বর): মজুদ থাকলে কাটার closure-এ $ticket ছিল না → ErrorException → rollback, আর
     * ServiceDone/TicketDone-এর report() ভুলটা গিলে ফেলত। এখানে ইঞ্জিন সরাসরি ডাকা — ভুল গিলে ফেলার কেউ নেই।
     * সঙ্গে: রেসিপিতে একই মাল দুই সারিতে → এক কাটায় যোগফল (দ্বিতীয় সারি "একবারই" দেয়ালে আটকে কম কাটত)।
     */
    public function test_the_tubes_really_leave_the_stock_and_a_doubled_recipe_row_is_cut_as_one_sum(): void
    {
        ServiceRecipe::query()->create(['service_id' => $this->service->id, 'product_id' => $this->p['DYE']->id, 'qty' => '15', 'unit' => 'g', 'role' => null]);
        $at = Carbon::now()->startOfHour();
        $a = Appointment::query()->forceCreate(['company_id' => $this->company, 'branch_id' => $this->branch, 'channel' => 'desk',
            'customer_id' => Customer::query()->orderBy('id')->value('id'), 'state' => BookingFlow::COMPLETED, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour()]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->company, 'appointment_id' => $a->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '3000']);

        $this->assertSame(['used' => 2, 'short' => 0], app(BackbarEngine::class)->consume((int) $a->id), 'DYE এক কাটা (৬০+১৫), DEV এক কাটা');
        $this->assertSame('425.00', $this->onHand('DYE'), '৫০০ − ৭৫');
        $this->assertSame('910.00', $this->onHand('DEV'));
        $dye = BackbarUse::query()->where('appointment_id', $a->id)->where('product_id', $this->p['DYE']->id)->sole();
        $this->assertSame(BackbarUse::USED, $dye->state);
        $this->assertSame(0, bccomp((string) $dye->qty, '75', 4));
        $this->assertNotNull($dye->stock_movement_id);
        $this->assertSame([[(int) $this->p['DYE']->id, '75.0000', 'recipe'], [(int) $this->p['DEV']->id, '90.0000', 'recipe']],
            BackbarEngine::quantities([
                ['product_id' => $this->p['DYE']->id, 'qty' => '60', 'role' => 'colour'],
                ['product_id' => $this->p['DEV']->id, 'qty' => '90', 'role' => 'developer'],
                ['product_id' => $this->p['DYE']->id, 'qty' => '15', 'role' => null],
            ], null));
    }

    public function test_a_walk_in_colour_takes_the_recipe_once_when_the_ticket_is_billed(): void
    {
        $desk = app(QueueEngine::class);
        $id = $desk->issue($this->branch, ['name' => 'Sharmin', 'services' => ['Colour']]);
        $desk->serve($id, 'Chair 2');

        app(BeautyCheckout::class)->bill(QueueTicket::query()->findOrFail($id), (int) $this->warehouse->id, [['product_id' => $this->colourSale->id]]);

        $this->assertSame(QueueTicket::DONE, QueueTicket::query()->findOrFail($id)->state);
        $this->assertSame('440.00', $this->onHand('DYE'));
        $this->assertSame('910.00', $this->onHand('DEV'));
        $this->assertSame(2, BackbarUse::query()->where('queue_ticket_id', $id)->whereNull('appointment_line_id')->where('state', BackbarUse::USED)->whereNotNull('stock_movement_id')->count());

        app(BackbarEngine::class)->consumeTicket($id);
        $this->assertSame('440.00', $this->onHand('DYE'), 'দ্বিতীয়বার নয়');
        $this->assertSame(2, BackbarUse::query()->where('queue_ticket_id', $id)->count());
    }

    public function test_a_returned_bill_puts_the_tubes_back_at_the_rate_they_left_at(): void
    {
        $at = Carbon::today()->setTime(11, 0);
        $a = Appointment::query()->forceCreate(['company_id' => $this->company, 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour()]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->company, 'appointment_id' => $a->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '3000']);
        app(BookingFlow::class)->move((int) $a->id, BookingFlow::COMPLETED, null);
        $this->assertSame('440.00', $this->onHand('DYE'));
        $left = BackbarUse::query()->where('appointment_id', $a->id)->where('product_id', $this->p['DYE']->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $left->unit_cost, '2', 4), 'বের হলো ২ টাকা দরের স্তর থেকে');

        // ⓘ মাঝখানে দামি মাল এলো — ফেরত তবু ২ টাকায়, আজকের ৫-এ নয়
        $this->stockIn('DYE', '100', '5');
        $bill = $this->confirmedBill();
        $a->forceFill(['sales_invoice_id' => $bill->id])->save();

        $this->giveBack($bill);

        $this->assertSame('600.00', $this->onHand('DYE'), '৪৪০ + ১০০ নতুন + ৬০ ফেরত');
        $this->assertSame('1000.00', $this->onHand('DEV'));
        $back = $left->fresh();
        $this->assertSame(BackbarUse::RETURNED, $back->state);
        $this->assertNotNull($back->reversal_movement_id);
        $layer = CostLayer::query()->where('product_id', $this->p['DYE']->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame(0, bccomp((string) $layer->qty_in, '60', 4));
        $this->assertSame(0, bccomp((string) $layer->unit_cost, '2', 4), 'ফেরতের স্তর বের হওয়ার দরে');

        $this->assertSame(0, app(BackbarEngine::class)->salesReturn((int) SalesReturn::query()->latest('id')->value('id')), 'দুবার নয়');
        $this->assertSame('600.00', $this->onHand('DYE'));
    }

    public function test_a_returned_walk_in_bill_puts_its_tubes_back_too(): void
    {
        $desk = app(QueueEngine::class);
        $id = $desk->issue($this->branch, ['name' => 'Rubina', 'services' => ['COLOUR']]);
        $desk->serve($id, 'Chair 1');
        $desk->finish($id);
        $this->assertSame('440.00', $this->onHand('DYE'), 'বিল ছাড়া শেষ — টোকেনের কোড মিলিয়ে');

        $bill = $this->confirmedBill();
        QueueTicket::query()->whereKey($id)->update(['sales_invoice_id' => $bill->id]);
        $this->giveBack($bill);

        $this->assertSame('500.00', $this->onHand('DYE'));
        $this->assertSame('1000.00', $this->onHand('DEV'));
        $this->assertSame(2, BackbarUse::query()->where('queue_ticket_id', $id)->where('state', BackbarUse::RETURNED)->count());
    }

    public function test_a_dropped_walk_in_bill_keeps_the_tubes_used_and_says_so_once_in_the_token_history(): void
    {
        $desk = app(QueueEngine::class);
        $id = $desk->issue($this->branch, ['name' => 'Nasrin', 'services' => ['COLOUR']]);
        $desk->serve($id, 'Chair 3');
        $bill = app(BeautyCheckout::class)->bill(QueueTicket::query()->findOrFail($id), (int) $this->warehouse->id, [['product_id' => $this->colourSale->id]])['invoice'];
        $this->assertSame(DocumentStatus::DRAFT, $bill->fresh()->status, 'ধরে রাখা বিল');
        $this->assertSame('440.00', $this->onHand('DYE'));

        $this->get(route('beauty.queue.index'))->assertOk();
        $this->assertSame(0, AuditTrail::query()->forRecord(QueueTicket::class, $id)->where('action', 'bill_dropped')->count(), 'বিল বেঁচে আছে — কিছু লেখা নয়');

        app(SalesInvoiceService::class)->cancel($bill->fresh(), 'guest walked away');
        $this->get(route('beauty.queue.index'))->assertOk();
        $this->get(route('beauty.queue.index'))->assertOk();

        $notes = AuditTrail::query()->forRecord(QueueTicket::class, $id)->where('action', 'bill_dropped')->get();
        $this->assertCount(1, $notes, 'একবারই, পর্দা দুবার খুললেও');
        $this->assertStringContainsString((string) $bill->document_no, (string) $notes->first()->reason);
        $this->assertSame('440.00', $this->onHand('DYE'), 'মাল ফেরে না — সেবায় খরচ হয়েছে');
        $this->assertSame('910.00', $this->onHand('DEV'));
        $this->assertSame(2, BackbarUse::query()->where('queue_ticket_id', $id)->where('state', BackbarUse::USED)->count());
        $this->assertSame(QueueTicket::DONE, QueueTicket::query()->findOrFail($id)->state);
    }
}
