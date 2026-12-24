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
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesReturnService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ গ্যাজেট কাউন্টার — POS তালিকার ৭ আর ৬ (কোঅর্ডিনেটর, ১১ ডিসেম্বর ২০২৬)।
 *
 * ৭. ফেরত IMEI ধরে: বিলের পিসই ফেরে, পিস `returned` → দেখে গুদামে বা QC-তে; অন্য পিস মানা; বাতিলে আবার `sold`
 *    ([[ReturnedPieces]])। ⛔ আগে ফেরত পিসের খাতা ছুঁতই না — ফোন তাকে ফিরত, খাতায় "বিক্রীত" থাকত।
 * ৬. পুরনো যন্ত্র: QC পাসে গ্রেড, নিজের দাম, দোকানের ওয়ারেন্টি (দিন) বাধ্যতামূলক; কাউন্টার ঐ দামেই বেচে, ওয়ারেন্টি দিনে;
 *    QC-র আগে বেচা মানা ([[SerialNumberService::passQc()]], [[PosService::assertUsedPiecePrice()]])।
 */
final class AReturnedPhoneComesBackByItsImeiTest extends TestCase
{
    use RefreshDatabase;

    private const A1 = '356938035643809';

    private const A2 = '356938035643817';

    private const B1 = '860123456789014';

    private const C1 = '350000111122228';

    private const U1 = '490154203237518';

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

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::A1, 'no2' => self::A2], ['no' => self::B1], ['no' => self::C1]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id]);
    }

    // ── ৭. ফেরত ───────────────────────────────────────────────────────

    public function test_a_counter_return_takes_the_bills_own_piece_back_and_it_waits_for_a_decision(): void
    {
        $bill = $this->sell([self::A1, self::B1], '100');

        // ⓘ IMEI-২ দিয়ে লিখলেও একই পিস
        $this->giveBack($bill, [self::A2])->assertSessionHasNoErrors();

        $a = $this->piece(self::A1);
        $this->assertSame(SerialNumber::RETURNED, $a->status, '⛔ ফেরত পিস খাতায় এখনো "বিক্রীত"।');
        $this->assertSame((int) $this->here->id, (int) $a->warehouse_id);
        $this->assertSame(SerialNumber::SOLD, $this->piece(self::B1)->status, '⛔ যে পিস ফেরেনি সেটাও নড়ল।');
        $this->assertSame([self::A1], SalesReturn::query()->latest('id')->firstOrFail()->lines()->firstOrFail()->serials);

        // ⛔ সিদ্ধান্তের আগে আবার বেচা নয়; দেখে গুদামে নিলে বেচা যায়
        $this->assertFalse($this->lookup(self::A1)['piece']['sellable']);
        app(SerialNumberService::class)->backToStock($a);
        $this->assertTrue($this->lookup(self::A1)['piece']['sellable'], '⛔ গুদামে ফেরা পিস আবার বেচা যায় না।');
    }

    public function test_a_piece_not_sold_on_this_bill_is_refused_and_nothing_moves(): void
    {
        $bill = $this->sell([self::A1], '100');
        $other = $this->sell([self::B1], '100');
        $returns = SalesReturn::query()->count();

        $cases = [
            'return_piece_not_sold' => [[self::C1], ['no' => self::C1]],          // ⓘ তাকে আছে
            'return_piece_other_bill' => [[self::B1], ['no' => self::B1]],        // ⓘ অন্য বিলে বেচা
            'return_piece_unknown' => [['999999999999999'], ['no' => '999999999999999']],
            'return_piece_twice' => [[self::A1, self::A2], ['no' => self::A1]],   // ⓘ একই ফোনের দুই IMEI
        ];

        foreach ($cases as $key => [$serials, $with]) {
            $this->giveBack($bill, $serials, qty: $key === 'return_piece_twice' ? '2' : '1')
                ->assertSessionHasErrors(['lines' => __('sales::validation.'.$key, $with)]);
        }

        // ⛔ নম্বর ছাড়া — বিলে পিস বেরিয়েছিল, তাই নম্বর বাধ্যতামূলক
        $this->giveBack($bill, [])->assertSessionHasErrors(['lines' => __('sales::validation.return_pieces_count',
            ['product' => $this->phone->name(), 'need' => '1', 'got' => 0])]);

        $this->assertSame($returns, SalesReturn::query()->count(), '⛔ মানা ফেরতের খসড়া থেকে গেল।');
        $this->assertSame([SerialNumber::SOLD, SerialNumber::SOLD, SerialNumber::IN_STOCK],
            [$this->piece(self::A1)->status, $this->piece(self::B1)->status, $this->piece(self::C1)->status], '⛔ মানা ফেরতে পিস নড়ল।');
        $this->assertNotNull($other);
    }

    public function test_cancelling_the_return_makes_the_piece_sold_again_unless_it_moved_on(): void
    {
        $returns = app(SalesReturnService::class);
        $bill = $this->sell([self::A1, self::B1], '100');

        $this->giveBack($bill, [self::A1])->assertSessionHasNoErrors();
        $returns->cancel(SalesReturn::query()->latest('id')->firstOrFail(), 'ভুল ফেরত');
        $this->assertSame(SerialNumber::SOLD, $this->piece(self::A1)->status, '⛔ ফেরত বাতিলে পিস ক্রেতার কাছে ফেরেনি।');

        // ⛔ ফেরতের পরে গুদামে নেওয়া পিসের ফেরত বাতিল মানা — নাহলে একই ফোন তাকে আর ক্রেতার নামে দুই জায়গায়
        $this->giveBack($bill, [self::B1])->assertSessionHasNoErrors();
        app(SerialNumberService::class)->backToStock($this->piece(self::B1));

        try {
            $returns->cancel(SalesReturn::query()->latest('id')->firstOrFail(), 'ভুল ফেরত');
            $this->fail('⛔ গুদামে চলে যাওয়া পিসের ফেরত বাতিল হয়ে গেল।');
        } catch (ValidationException $e) {
            $this->assertContains(__('sales::validation.return_piece_moved_on', ['no' => self::B1]), $e->validator->errors()->all());
        }

        $this->assertSame(SerialNumber::IN_STOCK, $this->piece(self::B1)->status);
    }

    public function test_a_returned_piece_can_go_to_qc_and_then_sells_only_as_a_used_device(): void
    {
        $bill = $this->sell([self::A1], '100');
        $this->giveBack($bill, [self::A1])->assertSessionHasNoErrors();

        $svc = app(SerialNumberService::class);
        $inQc = $svc->returnedToQc($this->piece(self::A1), 'বাক্স খোলা');
        $this->assertSame([SerialNumber::IN_QC, SerialNumber::USED], [$inQc->status, $inQc->item_condition]);
        $this->assertFalse($this->lookup(self::A1)['piece']['sellable'], '⛔ QC-র পিস বেচার তালিকায়।');

        UsedGrade::ensureFor();
        $svc->passQc($inQc, UsedGrade::query()->where('code', 'A')->value('id'), null, '85', 7);
        $facts = $this->lookup(self::A1)['piece'];
        $this->assertSame([true, true, 7], [$facts['sellable'], $facts['used'], $facts['warranty_days']]);
        $this->assertSame(0, bccomp((string) $facts['price'], '85', 4));
    }

    public function test_a_bill_that_never_carried_pieces_returns_without_numbers_and_refuses_one(): void
    {
        $this->phone->forceFill(['track_serial' => false])->save();
        $bill = $this->sell([], '100');
        $this->phone->forceFill(['track_serial' => true])->save();

        $this->giveBack($bill, [self::C1])->assertSessionHasErrors(['lines' => __('sales::validation.return_piece_other_bill', ['no' => self::C1])]);
        $this->giveBack($bill, [])->assertSessionHasNoErrors();
        $this->assertSame(SerialNumber::IN_STOCK, $this->piece(self::C1)->status);
    }

    // ── ৬. পুরনো যন্ত্র ───────────────────────────────────────────────

    public function test_a_used_device_sells_only_after_qc_at_its_own_price_with_the_shops_warranty_in_days(): void
    {
        UsedGrade::ensureFor();
        $grade = UsedGrade::query()->where('code', 'B')->firstOrFail();
        $svc = app(SerialNumberService::class);
        [$used] = $svc->receive($this->phone, [['no' => self::U1]], ['kind' => 'imei', 'item_condition' => 'used',
            'grade_id' => $grade->id, 'warehouse_id' => $this->here->id]);

        // ⛔ QC-র আগে কাউন্টারে বিক্রি মানা
        $this->checkout([self::U1], '160')->assertSessionHasErrors(['serials' => __('inventory::validation.serial_waiting_qc', ['no' => self::U1])]);

        // ⛔ দাম বা ওয়ারেন্টির দিন ছাড়া QC পাস মানা
        foreach ([[null, 15, 'used_price_needed'], ['0', 15, 'used_price_needed'], ['160', null, 'used_warranty_days'], ['160', -1, 'used_warranty_days']] as [$price, $days, $key]) {
            try {
                $svc->passQc($used->fresh(), null, null, $price, $days);
                $this->fail("⛔ {$key} হওয়ার কথা ছিল।");
            } catch (ValidationException $e) {
                $this->assertContains(__('inventory::validation.'.$key), $e->validator->errors()->all());
            }
        }
        $this->assertSame(SerialNumber::IN_QC, $used->fresh()->status);

        $svc->passQc($used->fresh(), null, null, '160', 15);
        $facts = $this->lookup(self::U1)['piece'];
        $this->assertSame([true, $grade->name(), 15], [$facts['used'], $facts['grade'], $facts['warranty_days']]);

        // ⛔ অন্য দামে মানা — কম নিতে চাইলে ছাড়ের ঘরে
        $this->checkout([self::U1], '155')->assertSessionHasErrors(['lines' => __('sales::validation.used_piece_price',
            ['no' => self::U1, 'price' => \App\Core\Support\Money::format('160')])]);
        $this->assertSame(SerialNumber::IN_STOCK, $this->piece(self::U1)->status);

        // ⭐ নিজের দামে — বিক্রি, ওয়ারেন্টি দোকানের ১৫ দিন (বিলের ১২ মাস নয়)
        $this->checkout([self::U1], '160', warrantyMonths: '12')->assertSessionHasNoErrors();
        $sold = $this->piece(self::U1);
        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertSame(SerialNumber::SOLD, $sold->status);
        $this->assertSame($invoice->trx_date->copy()->addDays(15)->toDateString(), $sold->warranty_to?->toDateString(), '⛔ পুরনো যন্ত্রে দোকানের দিন খাটেনি।');
    }

    public function test_two_used_devices_at_different_prices_cannot_share_a_line(): void
    {
        UsedGrade::ensureFor();
        $svc = app(SerialNumberService::class);
        $grade = UsedGrade::query()->where('code', 'B')->value('id');
        foreach ([[self::U1, '160'], ['353456789012348', '170']] as [$no, $price]) {
            [$p] = $svc->receive($this->phone, [['no' => $no]], ['kind' => 'imei', 'item_condition' => 'used', 'grade_id' => $grade, 'warehouse_id' => $this->here->id]);
            $svc->passQc($p, null, null, $price, 7);
        }

        $this->checkout([self::U1, '353456789012348'], '160', qty: '2')
            ->assertSessionHasErrors(['lines' => __('sales::validation.used_pieces_two_prices')]);
    }

    // ── সাহায্য ──────────────────────────────────────────────────────

    /** @param list<string> $serials */
    private function checkout(array $serials, string $rate, ?string $qty = null, string $warrantyMonths = '0'): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->here->id,
            'paid' => bcmul($rate, $qty ?? (string) max(1, count($serials)), 2),
            'lines' => [['product_id' => $this->phone->id, 'qty' => $qty ?? (string) max(1, count($serials)), 'rate' => $rate,
                'serials' => $serials, 'warranty_months' => $warrantyMonths]],
        ]);
    }

    /** @param list<string> $serials */
    private function sell(array $serials, string $rate): SalesInvoice
    {
        $this->checkout($serials, $rate)->assertRedirect(route('sales.pos.index', ['counter' => 1]))->assertSessionHasNoErrors();

        return SalesInvoice::query()->latest('id')->with('lines')->firstOrFail();
    }

    /** @param list<string> $serials */
    private function giveBack(SalesInvoice $bill, array $serials, string $qty = '1'): TestResponse
    {
        $line = $bill->lines->firstOrFail();

        return $this->post(route('sales.pos.return'), [
            'document_no' => $bill->document_no,
            'warehouse_id' => $this->here->id,
            // ⓘ কাউন্টারের ফেরতে কারণ বাধ্যতামূলক ([[AReturnHadNoReasonItWasMadeToGiveTest]])
            'reason_code_id' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->where('code', 'DAMAGE')->value('id'),
            'lines' => [['product_id' => $this->phone->id, 'qty' => $qty, 'sales_invoice_line_id' => $line->id, 'serials' => $serials]],
        ]);
    }

    private function piece(string $no): SerialNumber
    {
        return SerialNumber::query()->numbered($no)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function lookup(string $no): array
    {
        return $this->getJson(route('sales.pos.lookup', ['code' => $no]))->assertOk()->json();
    }
}
