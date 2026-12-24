<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ গ্যাজেট কাউন্টারের পর্দা — মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬
 * (`মালিকের-ফাইল/POS-গ্যাজেট-কাউন্টার-নমুনা-১১-ডিসেম্বর`, s1–s3)।
 *
 * ১. বক্সের IMEI স্ক্যান করলে পণ্য আর ঠিক ঐ পিসটাই আসে ([[PosController::lookup()]])।
 * ২. Alt+I-এর তালিকা: আগে-আসা পিস আগে, QC/মেরামতের পিস দেখা যায় কিন্তু বেচা যায় না ([[PosController::pieces()]])।
 * ৩. কাউন্টারের ফর্ম (`lines[i][serials][]`, `lines[i][warranty_months]`) থেকে বিল হয়, পিস বেরোয়।
 * ৪. ৮০মিমি রসিদে IMEI আর ওয়ারেন্টি-শেষের তারিখ — ক্রেতার হাতের কাগজই ওয়ারেন্টির প্রমাণ।
 */
final class TheGadgetCounterFindsAndPrintsThePieceTest extends TestCase
{
    use RefreshDatabase;

    private const A1 = '356938035643809';

    private const A2 = '356938035643817';

    private const B1 = '860123456789014';

    private const B2 = '860123456789022';

    private const C1 = '350000111122228';

    private Product $phone;

    private Warehouse $here;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();

        $serials = app(SerialNumberService::class);
        $serials->receive($this->phone, [['no' => self::A1, 'no2' => self::A2]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id, 'received_on' => now()->subDays(20)->toDateString()]);
        $serials->receive($this->phone, [['no' => self::B1, 'no2' => self::B2]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id, 'received_on' => now()->subDays(3)->toDateString()]);
    }

    public function test_scanning_either_imei_brings_the_product_and_that_piece(): void
    {
        foreach ([self::A1 => self::A1, self::A2 => self::A1] as $scanned => $first) {
            $found = $this->getJson(route('sales.pos.lookup', ['code' => $scanned]))->assertOk()->json();

            $this->assertSame($this->phone->id, $found['id'] ?? null, "⛔ {$scanned} স্ক্যানে পণ্য আসেনি।");
            $this->assertTrue($found['serial'], '⛔ পর্দা জানে না পণ্যটা নম্বর-রাখা।');
            $this->assertSame([$first, self::A2, true], [$found['piece']['imei1'], $found['piece']['imei2'], $found['piece']['sellable']],
                "⛔ {$scanned} স্ক্যানে ভুল পিস।");
        }

        // ⓘ অচেনা ১৫ অঙ্ক — পণ্য নেই, পর্দা "পাওয়া যায়নি" দেখায়
        $this->getJson(route('sales.pos.lookup', ['code' => '490154203237518']))->assertNotFound();
    }

    public function test_the_picker_lists_first_in_first_and_shows_waiting_pieces_unsellable(): void
    {
        UsedGrade::ensureFor();
        app(SerialNumberService::class)->receive($this->phone, [['no' => self::C1]], ['kind' => 'imei', 'item_condition' => 'used',
            'grade_id' => UsedGrade::query()->where('code', 'B')->value('id'), 'warehouse_id' => $this->here->id]);

        $list = $this->getJson(route('sales.pos.pieces', ['product_id' => $this->phone->id, 'warehouse_id' => $this->here->id]))
            ->assertOk()->json();

        $byImei = collect($list)->keyBy('imei1');
        $this->assertSame([self::A1, self::B1], collect($list)->where('sellable', true)->pluck('imei1')->values()->all(),
            '⛔ বেচার যোগ্য পিসের ক্রম আগে-আসা-আগে নয়।');
        $this->assertSame(20, $byImei[self::A1]['days'], '⛔ কত দিন ধরে তাকে, ভুল।');
        $this->assertFalse($byImei[self::C1]['sellable'] ?? true, '⛔ QC বাকি পিস বেচার যোগ্য দেখাচ্ছে।');
        $this->assertSame(__('inventory::status.serial_in_qc'), $byImei[self::C1]['label']);
    }

    public function test_the_counter_form_sells_the_piece_and_the_receipt_prints_imei_and_warranty_end(): void
    {
        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->here->id,
            'paid' => '100',
            'lines' => [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'serials' => [self::A1], 'warranty_months' => '12']],
        ])->assertRedirect(route('sales.pos.index', ['counter' => 1]))->assertSessionHasNoErrors();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $piece = SerialNumber::query()->numbered(self::A1)->firstOrFail();
        $this->assertSame([SerialNumber::SOLD, $invoice->id], [$piece->status, (int) $piece->out_source_id], '⛔ ফর্মের নম্বর বিলে যায়নি।');

        $until = $invoice->trx_date->copy()->addMonths(12)->format('d-m-Y');
        $this->assertSame($until, $piece->warranty_to?->format('d-m-Y'));

        $html = $this->receipt($invoice);
        $this->assertStringContainsString('data-line-pieces', $html, '⛔ রসিদে পিসের লাইন নেই।');
        $this->assertStringContainsString(self::A1, $html, '⛔ রসিদে IMEI নেই।');
        $this->assertStringContainsString($until, $html, '⛔ রসিদে ওয়ারেন্টি-শেষের তারিখ নেই।');
        $this->assertStringNotContainsString(self::B1, $html, '⛔ না-বেচা পিসের নম্বর রসিদে।');
    }

    public function test_a_bill_without_pieces_prints_as_before(): void
    {
        $this->phone->forceFill(['track_serial' => false])->save();

        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->here->id,
            'paid' => '100',
            'lines' => [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100']],
        ])->assertRedirect(route('sales.pos.index', ['counter' => 1]));

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('data-line-pieces', $this->receipt($invoice));
    }

    /**
     * "আপনার সাশ্রয়" কেবল কাউন্টারের বিলে (কোঅর্ডিনেটর, ১১ ডিসেম্বর ২০২৬): ডিলারের বিল ৮০মিমিতে ছাপলেও এই লাইন নয়।
     * ⓘ অঙ্ক = অফার + বিলের ছাড়, কাউন্টারের কমলা বাক্সের একই; ১,১৭,৩৩৯-ধাঁচের কমা-সহ অঙ্কেও ভাঙে না।
     */
    public function test_only_a_counter_bill_prints_the_saving_and_a_direct_sale_never_does(): void
    {
        $this->post(route('sales.pos.checkout'), [
            'idempotency_key' => (string) Str::uuid(),
            'warehouse_id' => $this->here->id,
            'paid' => '100',
            'lines' => [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'serials' => [self::A1]]],
        ])->assertRedirect(route('sales.pos.index', ['counter' => 1]))->assertSessionHasNoErrors();
        $counter = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertNotNull($counter->idempotency_key, 'প্রস্তুতিটাই ভুল — কাউন্টারের বিলে চাবি বসেনি।');
        $this->assertStringNotContainsString('data-saving', $this->receipt($counter), '⛔ ছাড় ছাড়া বিলে "সাশ্রয়" ছাপা হলো।');

        // ⓘ ছাপার হিসাব কেবল — খাতা নয়; ৮৫০ অফার + ১,০০০ বিলের ছাড় = ১,৮৫০ (কমা-সহ অঙ্ক)
        $counter->forceFill(['discount' => '850', 'bill_discount' => '1000'])->saveQuietly();
        $html = $this->receipt($counter->fresh());
        $this->assertMatchesRegularExpression('/data-saving[^>]*>[^<]*1,850(\.00)?</u', $html, '⛔ কাউন্টারের রসিদে সাশ্রয় নেই বা অঙ্ক ভুল।');

        // ডিলারের সরাসরি বিল — একই ৮০মিমি নকশা, ছাড়ও আছে, কিন্তু কাউন্টারের চাবি নেই
        $direct = app(SalesInvoiceService::class)->create(
            ['customer_id' => Customer::query()->value('id'), 'warehouse_id' => $this->here->id, 'trx_date' => now()->toDateString()],
            [['product_id' => Product::query()->whereKeyNot($this->phone->id)->value('id'), 'qty' => '2', 'rate' => '1000']],
        );
        $this->assertNull($direct->idempotency_key, 'প্রস্তুতিটাই ভুল — সরাসরি বিলে কাউন্টারের চাবি।');
        // ⓘ খসড়া বিল ছাপা হয় না (SalesPrintController: isNotFinalYet → held_no_print, সেপ্টেম্বর থেকে) —
        // তাই আগে মাল বসিয়ে বিলটা নিশ্চিত করা (বাকিতে, AQuantityShowedFourZerosTest-এর মতো), তারপর ছাপা
        // (12 Dec 2026: আগে খসড়াই ছাপতে চাইত, তাই সব POS শাখায় লাল)
        $directProduct = Product::query()->findOrFail($direct->lines()->value('product_id'));
        app(StockService::class)->move($directProduct, $this->here, 'opening', (int) $directProduct->id, floor: '2');
        $direct = app(SalesInvoiceService::class)->confirm($direct);
        $this->assertFalse($direct->fresh()->isNotFinalYet(), 'প্রস্তুতিটাই ভুল — সরাসরি বিলটা নিশ্চিত হয়নি।');
        $direct->forceFill(['discount' => '500'])->saveQuietly();
        $this->assertStringNotContainsString('data-saving', $this->receipt($direct->fresh()), '⛔ ডিলারের (সরাসরি) বিলে ক্রেতার-ধাঁচের সাশ্রয় ছাপা হলো।');
    }

    /**
     * ⋮ → "অন্য শাখার মজুদ" (Alt+S): নিজের কোম্পানির সব শাখার গুদাম দেখায়, অন্য কোম্পানির মজুদ কখনো নয়,
     * আর কিছুই বদলায় না (কেবল পড়ে)। কোঅর্ডিনেটরের শর্ত, ১১ ডিসেম্বর ২০২৬।
     */
    public function test_other_branches_stock_shows_but_another_companys_never_and_nothing_changes(): void
    {
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $otherBranch = Branch::query()->where('company_id', $company->id)->whereKeyNot($company->defaultBranch()?->id)->firstOrFail();
        $far = Warehouse::query()->create(['branch_id' => $otherBranch->id, 'code' => 'GD-FAR', 'name_en' => 'Far store',
            'name_bn' => 'দূরের গুদাম', 'is_active' => true]);
        app(SerialNumberService::class)->receive($this->phone, [['no' => self::C1]], ['kind' => 'imei', 'warehouse_id' => $far->id]);
        // ⓘ তালিকা মজুদের চলাচল গোনে, পিস নয় — দূরের গুদামে সত্যি মজুদ বসানো
        app(StockService::class)->move($this->phone, $far, 'opening', (int) $this->phone->id, floor: '3');
        $hereQty = app(StockService::class)->availableQty($this->phone, $this->here);

        // ⓘ অন্য কোম্পানির গুদামে একই পণ্য-নম্বরের মজুদ বসানো — দেয়াল ভাঙলে এটা দেখা যেত
        $fmart = Company::query()->where('code', 'FMART')->firstOrFail();
        $foreign = CompanyContext::forCompany((int) $fmart->id, fn () => Warehouse::query()->create([
            'company_id' => $fmart->id, 'branch_id' => $fmart->defaultBranch()?->id, 'code' => 'GD-FOREIGN',
            'name_en' => 'Foreign store', 'name_bn' => 'অন্য কোম্পানি', 'is_active' => true]));
        $this->assertSame((int) $fmart->id, (int) $foreign->company_id, 'প্রস্তুতিটাই ভুল — অন্য কোম্পানির গুদাম হয়নি।');
        $row = (array) DB::table('inv_stock_movements')->where('warehouse_id', $this->here->id)->where('product_id', $this->phone->id)->first();
        unset($row['id']);
        DB::table('inv_stock_movements')->insert(array_merge($row, ['company_id' => $fmart->id, 'warehouse_id' => $foreign->id, 'public_id' => (string) Str::uuid()]));

        $before = DB::table('inv_stock_movements')->count();
        $list = collect($this->getJson(route('sales.pos.elsewhere', ['product_id' => $this->phone->id, 'warehouse_id' => $this->here->id]))
            ->assertOk()->json())->keyBy('warehouse_id');

        $this->assertSame(0, bccomp((string) ($list[$this->here->id]['qty'] ?? '0'), $hereQty, 4), '⛔ এই গুদামের মজুদ ভুল।');
        $this->assertTrue($list[$this->here->id]['here'] ?? false, '⛔ "এখানে" দাগ নেই।');
        $this->assertSame(0, bccomp((string) ($list[$far->id]['qty'] ?? '0'), '3', 4), '⛔ অন্য শাখার গুদাম দেখা যায়নি।');
        $this->assertSame($otherBranch->name(), $list[$far->id]['branch'] ?? null);
        $this->assertArrayNotHasKey($foreign->id, $list->all(), '⛔ অন্য কোম্পানির মজুদ কাউন্টারে দেখা গেল।');
        $this->assertSame($before, DB::table('inv_stock_movements')->count(), '⛔ দেখার ডাকে খাতা বদলেছে।');
    }

    /** ৮০মিমি রসিদ যেভাবে আঁকা হয় — PDF-এর আগের HTML */
    private function receipt(SalesInvoice $invoice): string
    {
        $view = 'sales::print.invoice-thermal_mono_light';
        $seen = null;
        View::composer($view, function ($v) use (&$seen) {
            $seen ??= $v->getData();
        });

        $this->get(route('sales.print.invoice', ['invoice' => $invoice->id, 'paper' => '80mm']))->assertOk();
        $this->assertNotNull($seen, '⛔ ৮০মিমির চলতি নকশা আঁকা হয়নি।');

        return View::make($view, $seen)->render();
    }
}
