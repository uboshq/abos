<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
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
        ])->assertRedirect(route('sales.pos.index'))->assertSessionHasNoErrors();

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
        ])->assertRedirect(route('sales.pos.index'));

        $this->assertStringNotContainsString('data-line-pieces', $this->receipt(SalesInvoice::query()->latest('id')->firstOrFail()));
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
