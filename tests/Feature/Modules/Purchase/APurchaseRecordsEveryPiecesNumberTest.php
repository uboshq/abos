<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\Imei;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseReceipt;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Purchase\Services\PurchaseBillService;
use App\Modules\Purchase\Services\PurchaseReceiptService;
use App\Modules\Purchase\Services\PurchaseReturnService;
use App\Modules\Purchase\Services\PurchaseSerials;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ক্রয়ে প্রতিটা পিসের IMEI/সিরিয়াল ([[PurchaseSerials]]) — রিটেইল পরিকল্পনা অংশ ৬, কাজ ২ (কোঅর্ডিনেটর, 12 Dec 2026)।
 *
 * ⓘ কোঅর্ডিনেটরের চার শর্ত: পাকা করার মুহূর্তে আবার যাচাই (দুই খসড়ার দৌড়), ইতিহাস মোছে না, দ্বিতীয় IMEI-ও যাচাই ও একক,
 * আর অডিটে নম্বরের সংখ্যা ও কাগজ। ⛔ পরিমাণের হিসাব StockService-এর — এখানে কেবল "কোন পিস"।
 */
final class APurchaseRecordsEveryPiecesNumberTest extends TestCase
{
    use RefreshDatabase;

    private Product $phone;

    private Warehouse $warehouse;

    private Supplier $supplier;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();
        $this->phone = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('qc_required', false)->orderBy('id')->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
    }

    public function test_a_direct_purchase_records_every_piece_free_ones_too_and_writes_the_audit(): void
    {
        [$a, $b, $c] = [$this->imei(), $this->imei(), $this->imei()];
        $a2 = $this->imei();

        $bill = $this->directBuy([['no' => $a, 'no2' => $a2], $b, $c], qty: '2', free: '1');

        $pieces = SerialNumber::query()->where('in_source_type', PurchaseBill::STOCK_SOURCE)->where('in_source_id', $bill->id)->get();
        $this->assertCount(3, $pieces, '⛔ ফ্রি সহ তিন পিস — খাতায় সব ওঠেনি।');
        $this->assertSame([$a, $b, $c], $pieces->sortBy('id')->pluck('serial_no')->values()->all());
        $this->assertTrue($pieces->every(fn (SerialNumber $p) => $p->status === SerialNumber::IN_STOCK && (int) $p->warehouse_id === $this->warehouse->id));
        $this->assertSame($pieces->firstWhere('serial_no', $a)?->id, SerialNumber::query()->numbered($a2)->value('id'), '⛔ দ্বিতীয় IMEI দিয়ে পিসটা পাওয়া গেল না।');

        $audit = AuditTrail::query()->where('action', 'serials_in')->where('auditable_id', $bill->id)->latest('id')->first();
        $this->assertNotNull($audit, '⛔ অডিটে "পিসের নম্বর খাতায়" নেই।');
        $this->assertStringContainsString('3', (string) $audit->reason, '⛔ অডিটে পিসের সংখ্যা নেই।');
        $this->assertStringContainsString($a, (string) $audit->reason);
    }

    public function test_the_count_kind_and_check_digit_are_checked_and_nothing_is_left_behind(): void
    {
        $bills = PurchaseBill::query()->count();
        $pieces = SerialNumber::query()->withTrashed()->count();

        foreach ([
            'কম নম্বর' => [[$this->imei()], '2', '0'],
            'ফ্রি গোনা হয়নি' => [[$this->imei(), $this->imei()], '2', '1'],
            'ভুল শেষ অঙ্ক' => [[$this->badImei(), $this->imei()], '2', '0'],
            'দ্বিতীয় IMEI-র ভুল শেষ অঙ্ক' => [[['no' => $this->imei(), 'no2' => $this->badImei()], $this->imei()], '2', '0'],
        ] as $why => [$serials, $qty, $free]) {
            try {
                $this->directBuy($serials, qty: $qty, free: $free);
                $this->fail("⛔ {$why} — তবু ক্রয় হয়ে গেল।");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('serials', $e->errors(), "{$why}: অন্য কারণে থামল।");
            }
        }

        // ⛔ একই কাগজে একই নম্বর দুই পিসে — IMEI-১ আর আরেকটার IMEI-২ মিলেও
        $same = $this->imei();
        foreach ([[$same, $same], [['no' => $this->imei(), 'no2' => $same], $same]] as $twice) {
            try {
                $this->directBuy($twice, qty: '2');
                $this->fail('⛔ একই নম্বর দুই পিসে — তবু ক্রয় হলো।');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('serials', $e->errors());
            }
        }

        $this->assertSame($bills, PurchaseBill::query()->count(), '⛔ থামা ক্রয় একটা বিল ফেলে গেল।');
        $this->assertSame($pieces, SerialNumber::query()->withTrashed()->count(), '⛔ থামা ক্রয়ের পিস খাতায় রয়ে গেল।');
    }

    public function test_a_number_already_in_the_company_is_refused_and_an_untracked_product_takes_none(): void
    {
        $x = $this->imei();
        $this->directBuy([$x], qty: '1');

        try {
            $this->directBuy([$x], qty: '1');
            $this->fail('⛔ কোম্পানিতে থাকা IMEI আবার কেনা গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serials', $e->errors());
        }

        $plain = Product::query()->whereKeyNot($this->phone->id)->where('track_serial', false)->orderBy('id')->firstOrFail();
        $seen = [];
        $this->expectException(ValidationException::class);
        app(PurchaseSerials::class)->forLine($plain, [$this->imei()], 'imei', '1', '0', $seen);
    }

    /** ⛔ কোঅর্ডিনেটরের শর্ত ১ — দুই খসড়া একই IMEI নিয়ে খসড়া-যাচাই পার হয়; দ্বিতীয়টা পাকা হওয়ার মুহূর্তে থামে আর খসড়াই থাকে */
    public function test_two_drafts_with_the_same_imei_only_one_becomes_final(): void
    {
        $x = $this->imei();
        $receipts = app(PurchaseReceiptService::class);
        $first = $this->receiptDraft([$x]);
        $second = $this->receiptDraft([$x]);

        $receipts->confirm($first);

        try {
            $receipts->confirm($second->fresh());
            $this->fail('⛔ একই IMEI দুই চালানে পাকা হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serials', $e->errors(), 'অন্য কারণে থামল।');
            $this->assertStringContainsString($x, implode(' ', $e->validator->errors()->all()), '⛔ কোন নম্বর, বলা হলো না।');
        }

        $this->assertSame(DocumentStatus::DRAFT, $second->fresh()->status, '⛔ থামা চালান খসড়া রইল না।');
        $this->assertSame(1, SerialNumber::query()->numbered($x)->count());
        $this->assertSame(PurchaseReceipt::STOCK_SOURCE, SerialNumber::query()->numbered($x)->value('in_source_type'));
    }

    /** ⛔ বাতিল: পিস নামে কিন্তু ইতিহাস থাকে; একটা পিস বেচা হয়ে গেলে বাতিল থামে, কিছুই নড়ে না */
    public function test_a_cancel_takes_the_pieces_off_keeps_their_history_and_stops_if_one_was_sold(): void
    {
        [$a, $b] = [$this->imei(), $this->imei()];
        $bill = $this->directBuy([$a, $b], qty: '2');
        $bills = app(PurchaseBillService::class);

        SerialNumber::query()->numbered($b)->firstOrFail()->update(['status' => SerialNumber::SOLD]);

        try {
            $bills->cancel($bill->fresh(), 'ভুল বিল');
            $this->fail('⛔ বেচা পিসের ক্রয় বাতিল হলো।');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($b, implode(' ', $e->validator->errors()->all()));
        }
        $this->assertSame(DocumentStatus::CONFIRMED, $bill->fresh()->status, '⛔ থামা বাতিল বিলটা বদলে দিল।');
        $this->assertSame(2, SerialNumber::query()->whereIn('serial_no', [$a, $b])->count(), '⛔ থামা বাতিল পিস নামিয়ে দিল।');

        SerialNumber::query()->numbered($b)->firstOrFail()->update(['status' => SerialNumber::IN_STOCK]);
        $bills->cancel($bill->fresh(), 'ভুল বিল');

        $this->assertSame(0, SerialNumber::query()->whereIn('serial_no', [$a, $b])->count(), '⛔ বাতিলের পরেও পিস মজুদে।');
        $gone = SerialNumber::query()->withTrashed()->where('serial_no', $a)->firstOrFail();
        $this->assertSame(PurchaseBill::STOCK_SOURCE.':cancel', $gone->out_source_type, '⛔ কোন কাগজে নামল, লেখা নেই।');
        $this->assertSame($bill->id, (int) $gone->out_source_id);
        $this->assertSame((string) $bill->id, (string) $gone->in_source_id, '⛔ কোথা থেকে এসেছিল, মুছে গেল।');
        $this->assertTrue(AuditTrail::query()->where('action', 'serials_taken_back')->where('auditable_id', $bill->id)->exists(), '⛔ অডিটে বাতিলের পিস নেই।');

        // ⓘ একই ফোন আবার কেনা যায় — মোছা পিসটাই ফেরে, নতুন কাগজকে উৎস করে
        $again = $this->directBuy([$a], qty: '1');
        $back = SerialNumber::query()->numbered($a)->firstOrFail();
        $this->assertSame($gone->id, $back->id, '⛔ নতুন সারি হলো — আগের ইতিহাস ছিঁড়ে গেল।');
        $this->assertSame($again->id, (int) $back->in_source_id);
        $this->assertSame(SerialNumber::IN_STOCK, $back->status);
    }

    /** ⭐ সরবরাহকারীকে ফেরত — পিস নামে (ইতিহাসসহ), ফেরত বাতিলে ফেরে; মজুদে না থাকা পিস ফেরত হয় না */
    public function test_a_purchase_return_sends_the_named_pieces_back_and_its_cancel_brings_them_back(): void
    {
        [$a, $b] = [$this->imei(), $this->imei()];
        $bill = $this->directBuy([$a, $b], qty: '2');
        $returns = app(PurchaseReturnService::class);
        $line = $bill->lines()->firstOrFail();
        $head = ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'purchase_bill_id' => $bill->id, 'trx_date' => now()->toDateString()];

        try {
            $returns->create($head, [['product_id' => $this->phone->id, 'qty' => '1', 'purchase_bill_line_id' => $line->id, 'serials' => [$this->imei()]]]);
            $this->fail('⛔ খাতায় নেই এমন নম্বর ফেরত লেখা গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('serials', $e->errors());
        }

        $return = $returns->confirm($returns->create($head, [['product_id' => $this->phone->id, 'qty' => '1', 'purchase_bill_line_id' => $line->id, 'serials' => [$a]]]));

        $this->assertNull(SerialNumber::query()->numbered($a)->first(), '⛔ ফেরত যাওয়া পিস এখনো মজুদে।');
        $this->assertNotNull(SerialNumber::query()->numbered($b)->first(), '⛔ ফেরত না যাওয়া পিসও নামল।');
        $gone = SerialNumber::query()->withTrashed()->where('serial_no', $a)->firstOrFail();
        $this->assertSame('purchase_return', $gone->out_source_type);
        $this->assertSame($return->id, (int) $gone->out_source_id);
        $this->assertTrue(AuditTrail::query()->where('action', 'serials_to_supplier')->where('auditable_id', $return->id)->exists());

        $returns->cancel($return->fresh(), 'ভুল ফেরত');
        $back = SerialNumber::query()->numbered($a)->first();
        $this->assertNotNull($back, '⛔ ফেরত বাতিলে পিস ফিরল না।');
        $this->assertSame(SerialNumber::IN_STOCK, $back->status);
        $this->assertTrue(AuditTrail::query()->where('action', 'serials_back_from_supplier')->where('auditable_id', $return->id)->exists());
    }

    /** ⛔ অন্য কোম্পানির দেয়াল — ওদের খাতায় একই IMEI নেই, তাই ওদের খসড়ায় চলে; আমাদের পিস ওদের কাছে অদৃশ্য */
    public function test_another_company_does_not_see_our_pieces(): void
    {
        $x = $this->imei();
        $this->directBuy([$x], qty: '1');

        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        CompanyContext::forCompany((int) $other->id, function () use ($x, $other): void {
            $this->assertNull(SerialNumber::query()->numbered($x)->first(), '⛔ অন্য কোম্পানির পিস দেখা গেল।');

            $theirs = $this->phone->replicate();
            $theirs->forceFill(['company_id' => $other->id, 'code' => 'FM-PHONE-1', 'barcode' => null, 'public_id' => (string) Str::uuid(), 'track_serial' => true])->save();
            $seen = [];
            $ok = app(PurchaseSerials::class)->forLine($theirs, [$x], 'imei', '1', '0', $seen);
            $this->assertSame($x, $ok['pieces'][0]['no'] ?? null, '⛔ আমাদের খাতার নম্বর ওদের কেনা আটকাল।');
        });
    }

    /** @param list<string|array{no: string, no2?: string}> $serials */
    private function directBuy(array $serials, string $qty, string $free = '0'): PurchaseBill
    {
        return app(DirectPurchaseService::class)->complete([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'SER-'.(++$this->n),
        ], [[
            'product_id' => $this->phone->id, 'unit_id' => $this->phone->unit_id,
            'qty' => $qty, 'free_qty' => $free, 'rate' => '100', 'sales_price' => '120',
            'serials' => $serials, 'serial_kind' => 'imei',
        ]])['bill'];
    }

    /** @param list<string> $serials */
    private function receiptDraft(array $serials): PurchaseReceipt
    {
        return app(PurchaseReceiptService::class)->create(
            ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString()],
            [['product_id' => $this->phone->id, 'received_qty' => (string) count($serials), 'rate' => '100', 'serials' => $serials, 'serial_kind' => 'imei']],
        )->fresh();
    }

    /** একটা ঠিক IMEI — ১৪ অঙ্ক + Luhn শেষ অঙ্ক, প্রতিবার আলাদা */
    private function imei(): string
    {
        $body = '35'.str_pad((string) (++$this->n * 7919 + 1000), 12, '0', STR_PAD_LEFT);

        return $body.Imei::checkDigit($body);
    }

    private function badImei(): string
    {
        $good = $this->imei();

        return substr($good, 0, 14).(((int) $good[14] + 1) % 10);
    }
}
