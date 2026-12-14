<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\RmaCase;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\RmaService;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Inventory\Services\StockService;
use Closure;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ওয়ারেন্টি-দাবি (RMA) IMEI ধরে — কোঅর্ডিনেটর, POS warranty/RMA, ১২ ডিসেম্বর ২০২৬ ([[RmaService]])।
 *
 * ⛔ আগে গ্রাহক নষ্ট ফোন আনলে কোথাও লেখা থাকত না: পিস "বিক্রীত", সার্ভিসে গেল কি না অজানা, আর বদলে দেওয়া ফোনের
 *   খাতায় কোনো গ্রাহক নেই — আবার "গুদামে" দেখাত। ওয়ারেন্টির মধ্যে কি না, সেটাও মানুষ মনে করে বলতেন।
 *
 * ⭐ এখন: বিক্রীত পিসেই দাবি; ওয়ারেন্টি খোলার দিনে নিজে ঠিক হয় (নতুন মালে পণ্যের দিন বা কাউন্টারের মাস, পুরনোয়
 *   দোকানের দিন); ধাপ কেবল সামনে; বদলে একই পণ্যের পিস, পুরনোটার বাকি ওয়ারেন্টি নিয়ে; টাকা-খাতা ছোঁয় না।
 */
final class AWarrantyClaimFollowsThePhoneByItsImeiTest extends TestCase
{
    use RefreshDatabase;

    private const A1 = '351450123456719';

    private const A2 = '351450123456727';

    private const B1 = '351450123456735';

    private const C1 = '351450123456743';

    private const D1 = '351450123456750';

    private const E1 = '351450123456768';

    private Product $phone;

    private Warehouse $here;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        Carbon::setTestNow('2027-06-01 10:00:00');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true, 'warranty_days' => 365])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::A1, 'no2' => self::A2], ['no' => self::B1], ['no' => self::C1], ['no' => self::D1]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_products_warranty_days_start_on_the_sale_day_and_the_counters_months_win(): void
    {
        $this->sell(self::A1, '2027-01-10');
        $this->assertSame('2028-01-10', $this->piece(self::A1)->warranty_to?->toDateString(), '⛔ মাস না লিখলে পণ্যের ৩৬৫ দিন বসেনি।');
        $this->assertSame('2027-01-10', $this->piece(self::A1)->warranty_from?->toDateString());

        $this->sell(self::B1, '2027-01-10', months: 6);
        $this->assertSame('2027-07-10', $this->piece(self::B1)->warranty_to?->toDateString(), '⛔ কাউন্টারের লেখা মাস পণ্যের দিনকে হারায়নি।');

        $this->phone->forceFill(['warranty_days' => 0])->save();
        $this->sell(self::C1, '2027-01-10');
        $this->assertNull($this->piece(self::C1)->warranty_to, '⛔ পণ্যের ০ দিন মানে ওয়ারেন্টি নেই — তারিখ বসল।');
        $this->assertNull($this->piece(self::C1)->warranty_from);
    }

    public function test_a_claim_opens_by_either_imei_and_decides_the_warranty_by_itself(): void
    {
        $this->sell(self::A1, '2027-01-10', to: 'Rahim');           // ⓘ ৩৬৫ দিন → ২০২৮-০১-১০ পর্যন্ত
        $this->phone->forceFill(['warranty_days' => null])->save();
        $this->sell(self::B1, '2027-01-10', to: 'Karim');           // ⓘ ওয়ারেন্টি নেই

        // ⓘ IMEI-২ দিয়ে খুললেও একই পিস
        $case = $this->rma()->open(self::A2, ['problem' => 'Screen dead', 'warehouse_id' => $this->here->id, 'customer_phone' => ' 01711000000 ']);

        $this->assertTrue($case->within_warranty, '⛔ ওয়ারেন্টির মধ্যে, অথচ "না" বসল।');
        $this->assertSame('2028-01-10', $case->warranty_to?->toDateString());
        $this->assertSame(RmaCase::RECEIVED, $case->status);
        $this->assertStringStartsWith('RMA', $case->case_no, '⛔ দাবির নিজের সিরিজ নেই।');
        $this->assertSame(['Rahim', '01711000000', '2027-01-10', '2027-06-01'],
            [$case->customer_name, $case->customer_phone, $case->sold_on?->toDateString(), $case->received_on->toDateString()]);
        $this->assertSame(SerialNumber::IN_RMA, $this->piece(self::A1)->status, '⛔ দাবির পিস খাতায় এখনো "বিক্রীত"।');
        $this->assertSame((int) $this->here->id, (int) $this->piece(self::A1)->warehouse_id);

        $outside = $this->rma()->open(self::B1, ['problem' => 'No sound', 'warehouse_id' => $this->here->id]);
        $this->assertFalse($outside->within_warranty, '⛔ ওয়ারেন্টি নেই, অথচ "আছে" বসল।');
        $this->assertNull($outside->warranty_to);

        // ⛔ দাবির পিস বেচা যায় না
        $this->refused(fn () => app(SerialNumberService::class)->issue([self::A1], ['sold_to' => 'X']),
            'serials', __('inventory::validation.serial_waiting_decision', ['no' => self::A1]));
    }

    public function test_the_last_day_of_the_warranty_is_still_inside_and_the_next_day_is_not(): void
    {
        $this->piece(self::C1)->forceFill(['item_condition' => SerialNumber::USED, 'shop_warranty_days' => 15])->save();
        $this->sell(self::C1, '2027-05-17');                       // ⓘ পুরনো মাল: দোকানের ১৫ দিন → ২০২৭-০৬-০১
        $this->assertSame('2027-06-01', $this->piece(self::C1)->warranty_to?->toDateString());

        $this->assertTrue($this->rma()->open(self::C1, ['problem' => 'Battery', 'warehouse_id' => $this->here->id])->within_warranty,
            '⛔ শেষ দিনেও ওয়ারেন্টি থাকে।');

        $this->sell(self::D1, '2026-06-01');                       // ⓘ নতুন মাল, ৩৬৫ দিন → ২০২৭-০৬-০১
        Carbon::setTestNow('2027-06-02 09:00:00');
        $this->assertFalse($this->rma()->open(self::D1, ['problem' => 'Battery', 'warehouse_id' => $this->here->id])->within_warranty,
            '⛔ শেষ দিনের পরের দিনেও "ওয়ারেন্টিতে" বসল।');
    }

    public function test_a_claim_is_refused_on_a_piece_that_is_not_with_a_customer_or_already_claimed(): void
    {
        $this->sell(self::A1, '2027-01-10');
        $open = fn (string $no, array $more = []) => fn () => $this->rma()->open($no, $more + ['problem' => 'Dead', 'warehouse_id' => $this->here->id]);

        $this->refused($open(self::B1), 'serial', __('inventory::validation.rma_not_sold', ['no' => self::B1]));
        $this->refused($open('999999999999999'), 'serial', __('inventory::validation.serial_unknown', ['no' => '999999999999999']));
        $this->refused($open(self::A1, ['problem' => '  ']), 'problem', __('inventory::validation.rma_problem_needed'));
        $this->refused($open(self::A1, ['received_on' => '2027-01-09']), 'received_on', __('inventory::validation.rma_before_sale'));
        $this->refused($open(self::A1, ['received_on' => '2027-06-02']), 'received_on', __('inventory::validation.rma_future_date'));
        $this->refused($open(self::A1, ['warehouse_id' => 999999]), 'warehouse_id', __('inventory::validation.rma_warehouse_needed'));
        $this->assertSame(0, RmaCase::query()->count(), '⛔ মানা দাবির সারি থেকে গেল।');
        $this->assertSame(SerialNumber::SOLD, $this->piece(self::A1)->status);

        $this->rma()->open(self::A1, ['problem' => 'Dead', 'warehouse_id' => $this->here->id]);
        $this->refused($open(self::A2), 'serial', __('inventory::validation.rma_already_open', ['no' => self::A1]));
        $this->assertSame(1, RmaCase::query()->count());
    }

    public function test_the_steps_only_go_forward_and_a_repaired_phone_goes_back_to_its_customer(): void
    {
        $this->sell(self::A1, '2027-01-10', to: 'Rahim');
        $case = $this->rma()->open(self::A1, ['problem' => 'Dead', 'warehouse_id' => $this->here->id, 'received_on' => '2027-05-20']);
        $wrong = fn (string $now, string $to) => __('inventory::validation.rma_wrong_step', ['no' => $case->case_no,
            'now' => __('inventory::status.rma_'.$now), 'to' => __('inventory::status.rma_'.$to)]);

        $this->refused(fn () => $this->rma()->back($case), 'status', $wrong(RmaCase::RECEIVED, RmaCase::BACK));
        $this->refused(fn () => $this->rma()->sendOut($case, 'friend', 'Samsung care'), 'sent_to_kind', __('inventory::validation.rma_sent_to_kind'));
        $this->refused(fn () => $this->rma()->sendOut($case, RmaCase::TO_SERVICE, ' '), 'sent_to_name', __('inventory::validation.rma_sent_to_name'));
        $this->refused(fn () => $this->rma()->sendOut($case, RmaCase::TO_SERVICE, 'Samsung care', '2027-05-19'), 'date', __('inventory::validation.rma_date_before_step'));

        $case = $this->rma()->sendOut($case, RmaCase::TO_SERVICE, ' Samsung care ', '2027-05-21');
        $this->assertSame([RmaCase::SENT_OUT, 'service', 'Samsung care', '2027-05-21'],
            [$case->status, $case->sent_to_kind, $case->sent_to_name, $case->sent_on?->toDateString()]);
        $this->assertSame(SerialNumber::IN_RMA, $this->piece(self::A1)->status, '⛔ সার্ভিসে থাকা পিস দাবি থেকে বেরিয়ে গেল।');

        $this->refused(fn () => $this->rma()->sendOut($case, RmaCase::TO_VENDOR, 'Other'), 'status', $wrong(RmaCase::SENT_OUT, RmaCase::SENT_OUT));
        $this->refused(fn () => $this->rma()->returnToCustomer($case), 'status', $wrong(RmaCase::SENT_OUT, RmaCase::RETURNED));
        $this->refused(fn () => $this->rma()->replace($case, self::B1), 'status', $wrong(RmaCase::SENT_OUT, RmaCase::REPLACED));

        $case = $this->rma()->back($case, 'Board changed', '2027-05-30');
        $this->assertSame([RmaCase::BACK, '2027-05-30', 'Board changed'], [$case->status, $case->back_on?->toDateString(), $case->back_note]);

        $case = $this->rma()->returnToCustomer($case);
        $this->assertSame([RmaCase::RETURNED, '2027-06-01'], [$case->status, $case->closed_on?->toDateString()]);
        $piece = $this->piece(self::A1);
        $this->assertSame([SerialNumber::SOLD, 'Rahim', '2028-01-10'], [$piece->status, $piece->sold_to, $piece->warranty_to?->toDateString()],
            '⛔ সারানো ফোন গ্রাহকের খাতায় ফেরেনি, বা ওয়ারেন্টি বদলাল।');

        foreach ([fn () => $this->rma()->back($case), fn () => $this->rma()->returnToCustomer($case), fn () => $this->rma()->replace($case, self::B1)] as $step) {
            $this->assertThrows($step, ValidationException::class);
        }
    }

    public function test_a_replacement_gives_another_piece_of_the_same_product_with_the_rest_of_the_warranty(): void
    {
        $other = Product::query()->whereKeyNot($this->phone->id)->firstOrFail();
        $other->forceFill(['track_serial' => true])->save();
        app(SerialNumberService::class)->receive($other, [['no' => self::E1]], ['kind' => 'imei', 'warehouse_id' => $this->here->id]);

        $this->sell(self::A1, '2027-01-10', to: 'Rahim');
        $this->sell(self::D1, '2027-01-10', to: 'Someone');
        $case = $this->rma()->open(self::A1, ['problem' => 'Dead', 'warehouse_id' => $this->here->id]);

        $this->refused(fn () => $this->rma()->replace($case, self::E1), 'replacement', __('inventory::validation.rma_other_product', ['no' => self::E1]));
        $this->refused(fn () => $this->rma()->replace($case, self::D1), 'replacement', __('inventory::validation.rma_replacement_not_in_stock', ['no' => self::D1]));
        $this->refused(fn () => $this->rma()->replace($case, '999999999999999'), 'replacement', __('inventory::validation.serial_unknown', ['no' => '999999999999999']));
        $this->assertSame(0, $this->movements($case)->count(), '⛔ মানা বদলেও মজুদ নড়ল।');

        $stock = app(StockService::class);
        $before = $stock->statesFor($this->phone, $this->here);

        $case = $this->rma()->replace($case, self::B1);

        $new = $this->piece(self::B1);
        $this->assertSame([SerialNumber::SOLD, 'Rahim', RmaService::SOURCE, (int) $case->id, '2027-06-01', '2028-01-10'],
            [$new->status, $new->sold_to, $new->out_source_type, (int) $new->out_source_id, $new->issued_on?->toDateString(), $new->warranty_to?->toDateString()],
            '⛔ বদলের পিস গ্রাহকের নামে বসেনি, বা নতুন ওয়ারেন্টির ঘড়ি শুরু হল।');
        $this->assertSame(SerialNumber::RETURNED, $this->piece(self::A1)->status, '⛔ বদলে নেওয়া পুরনো পিস দোকানে "ফেরত" হয়নি।');
        $this->assertSame([RmaCase::REPLACED, (int) $new->id, '2027-06-01'], [$case->status, (int) $case->replacement_serial_id, $case->closed_on?->toDateString()]);

        // ⭐ দুইটা চলাচল — পুরনোটা ঢুকল, নতুনটা বেরোল; পরিমাণ অপরিবর্তিত
        $rows = $this->movements($case)->orderBy('id')->get();
        $this->assertSame(['1.0000', '-1.0000'], $rows->map(fn (StockMovement $m) => (string) $m->floor_change)->all());
        $this->assertSame([self::A1, self::B1], $rows->pluck('narration')->all());
        $this->assertEquals($before, $stock->statesFor($this->phone, $this->here), '⛔ বদলে গুদামের মজুদ বদলাল।');

        // ⓘ পুরনো পিস দেখে গুদামে বা QC-তে — আগের পথেই
        app(SerialNumberService::class)->returnedToQc($this->piece(self::A1));
        $this->assertSame(SerialNumber::IN_QC, $this->piece(self::A1)->status);
    }

    // ── সাহায্য ─────────────────────────────────────────────────────

    private function rma(): RmaService
    {
        return app(RmaService::class);
    }

    private function sell(string $no, string $on, int $months = 0, string $to = 'Walk-in'): void
    {
        app(SerialNumberService::class)->issue([$no], ['issued_on' => $on, 'sold_to' => $to, 'warranty_months' => $months]);
    }

    private function piece(string $no): SerialNumber
    {
        return SerialNumber::query()->numbered($no)->firstOrFail();
    }

    private function movements(RmaCase $case): \Illuminate\Database\Eloquent\Builder
    {
        return StockMovement::query()->withoutGlobalScopes(StockService::VIEW_WALLS)
            ->where('source_type', RmaService::SOURCE)->where('source_id', $case->id);
    }

    private function refused(Closure $act, string $field, string $message): void
    {
        try {
            $act();
        } catch (ValidationException $e) {
            $this->assertSame([$message], $e->errors()[$field] ?? null, '⛔ ভুল বার্তা: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));

            return;
        }

        $this->fail('⛔ মানা হয়নি: '.$message);
    }
}
