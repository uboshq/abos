<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারে ফোন বেচা মানে একটা নির্দিষ্ট IMEI বেচা — মালিক, ১১ ডিসেম্বর ২০২৬ (গ্যাজেট কাউন্টার)।
 *
 * ⛔ আগে কাউন্টারে নম্বর-রাখা পণ্য বেচলে পিসের খাতা নড়ত না: মজুদ কমত, কোন IMEI গেল কেউ জানত না, আর ঐ নম্বরটাই আবার
 *   বেচা যেত। এখন প্রতিটা পিসের নম্বর লাগে, পরিমাণের সমান; বিল পাকা হওয়ার একই লেনদেনে পিস বেরোয়, আর একটা না মিললে
 *   পুরো বিল ফেরে ([[PosService::assertSerialsCover()]], [[PosService::issueSerials()]])।
 */
final class TheCounterSellsAPhoneByItsImeiTest extends TestCase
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

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::A1, 'no2' => self::A2], ['no' => self::B1, 'no2' => self::B2]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id]);
    }

    /** @param  list<string>  $serials */
    private function sell(array $serials, string $qty, ?Product $product = null): array
    {
        return app(PosService::class)->checkout(
            ['warehouse_id' => $this->here->id, 'paid' => '100000'],
            [['product_id' => ($product ?? $this->phone)->id, 'qty' => $qty, 'rate' => '100', 'serials' => $serials, 'warranty_months' => 12]],
        );
    }

    private function refused(callable $act, string $key, array $with = []): void
    {
        $bills = SalesInvoice::query()->count();

        try {
            $act();
            $this->fail("⛔ {$key} হওয়ার কথা ছিল, বিল হয়ে গেল।");
        } catch (ValidationException $e) {
            $this->assertContains(__($key, $with), $e->validator->errors()->all());
        }

        $this->assertSame($bills, SalesInvoice::query()->count(), "⛔ {$key}: আটকানো বিলের খসড়া খাতায় রয়ে গেল।");
    }

    public function test_a_phone_sells_only_with_one_number_per_piece(): void
    {
        $this->refused(fn () => $this->sell([], '1'), 'sales::validation.serials_must_match',
            ['product' => $this->phone->name(), 'qty' => '1', 'given' => 0]);
        $this->refused(fn () => $this->sell([self::A1], '2'), 'sales::validation.serials_must_match',
            ['product' => $this->phone->name(), 'qty' => '2', 'given' => 1]);
        $this->refused(fn () => $this->sell([self::A1], '1.5'), 'sales::validation.serials_must_match',
            ['product' => $this->phone->name(), 'qty' => '1.5', 'given' => 1]);

        $this->assertSame(2, SerialNumber::query()->where('status', SerialNumber::IN_STOCK)->count(), '⛔ আটকানো বিলে পিস বেরিয়ে গেল।');
    }

    public function test_the_bill_takes_the_pieces_out_with_their_warranty(): void
    {
        // ⓘ একটা ফোনের IMEI-১, আরেকটার IMEI-২ — দুইটাই নিজের পিস খুঁজে পায়
        $invoice = $this->sell([self::A1, self::B2], '2')['invoice'];

        foreach ([self::A1, self::B1] as $no) {
            $piece = SerialNumber::query()->numbered($no)->firstOrFail();
            $this->assertSame(SerialNumber::SOLD, $piece->status, "⛔ {$no} বিলের পরেও গুদামে।");
            $this->assertSame([SalesInvoice::drillSourceType(), $invoice->id], [$piece->out_source_type, (int) $piece->out_source_id],
                "⛔ {$no} কোন বিলে গেল, লেখা নেই।");
            $this->assertNotNull($piece->sold_to, '⛔ কার কাছে গেল, লেখা নেই।');
            $this->assertSame($invoice->trx_date->copy()->addMonths(12)->toDateString(), $piece->warranty_to?->toDateString());
        }

        // ⛔ বেচা নম্বর আবার নয় — আর পুরো বিল ফেরে
        $this->refused(fn () => $this->sell([self::A2], '1'), 'inventory::validation.serial_already_out', ['no' => self::A2]);
    }

    public function test_a_wrong_piece_turns_the_whole_bill_back(): void
    {
        // ⛔ পুরনো কেনা, QC বাকি
        UsedGrade::ensureFor();
        app(SerialNumberService::class)->receive($this->phone, [['no' => self::C1]], ['kind' => 'imei', 'item_condition' => 'used',
            'grade_id' => UsedGrade::query()->where('code', 'B')->value('id'), 'warehouse_id' => $this->here->id]);
        $this->refused(fn () => $this->sell([self::A1, self::C1], '2'), 'inventory::validation.serial_waiting_qc', ['no' => self::C1]);
        $this->assertSame(SerialNumber::IN_STOCK, SerialNumber::query()->numbered(self::A1)->value('status'),
            '⛔ বিল ফিরল, কিন্তু ভালো পিসটা "বেচা" হয়ে রইল।');

        // ⛔ অন্য গুদামের তাকের পিস
        $there = Warehouse::query()->create(['code' => 'GD-FAR', 'name_en' => 'Far shelf', 'is_active' => true,
            'branch_id' => $this->here->branch_id]);
        SerialNumber::query()->numbered(self::B1)->firstOrFail()->update(['warehouse_id' => $there->id]);
        $this->refused(fn () => $this->sell([self::B1], '1'), 'inventory::validation.serial_other_warehouse', ['no' => self::B1]);

        // ⛔ আরেক পণ্যের নম্বর এই পণ্যের সারিতে
        $other = Product::query()->whereKeyNot($this->phone->id)->firstOrFail();
        $other->forceFill(['track_serial' => true])->save();
        $this->refused(fn () => $this->sell([self::A1], '1', $other), 'inventory::validation.serial_other_product', ['no' => self::A1]);

        // ⛔ নম্বর-না-রাখা পণ্যে নম্বর
        $other->forceFill(['track_serial' => false])->save();
        $this->refused(fn () => $this->sell([self::A1], '1', $other), 'sales::validation.serials_not_tracked', ['product' => $other->name()]);

        // ⓘ ঠিক পিসে বিল হয় — বাক্সের IMEI-২ স্ক্যান করেও
        $this->sell([self::A2], '1');
        $this->assertSame(SerialNumber::SOLD, SerialNumber::query()->numbered(self::A1)->value('status'));
    }

    /**
     * ⭐ কার্টে বদলানো পিস খাতায় থাকে — মালিক, ১১ ডিসেম্বর ২০২৬ (⋮ → সম্পাদনা → অন্য পিস → আপডেট)।
     *
     * ⛔ আগে কার্টে পিস বদলালে চিহ্ন থাকত না: কোন বাক্স ভুল স্ক্যান হয়ে সরল, কেউ জানত না।
     */
    public function test_a_swapped_piece_stays_in_the_bills_log(): void
    {
        $invoice = app(PosService::class)->checkout(
            ['warehouse_id' => $this->here->id, 'paid' => '100000',
                'piece_swaps' => [['product_id' => $this->phone->id, 'from' => [self::A1], 'to' => [self::B1], 'reason' => 'ভুল বাক্স স্ক্যান']]],
            [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'serials' => [self::B1], 'warranty_months' => 12]],
        )['invoice'];

        $swap = \App\Models\AuditTrail::query()->forRecord(SalesInvoice::class, (int) $invoice->id)->where('action', 'pos_piece_swapped')->sole();
        $this->assertSame(__('sales::validation.swap_note', ['product' => $this->phone->name(), 'from' => self::A1, 'to' => self::B1, 'reason' => 'ভুল বাক্স স্ক্যান']),
            (string) $swap->reason, '⛔ কোন পিস থেকে কোন পিসে, কেন — খাতায় নেই।');
        $this->assertSame((int) auth()->id(), (int) $swap->user_id, '⛔ কে বদলাল, খাতায় নেই।');

        // ⓘ বদলের আগের পিস গুদামেই, নতুনটা বেরোল
        $this->assertSame(SerialNumber::IN_STOCK, SerialNumber::query()->numbered(self::A1)->value('status'));
        $this->assertSame(SerialNumber::SOLD, SerialNumber::query()->numbered(self::B1)->value('status'));

        // ⛔ বিলে না-থাকা পিসে "বদলে দিলাম" লেখা যায় না — আর পুরো বিল ফেরে
        $this->refused(fn () => app(PosService::class)->checkout(
            ['warehouse_id' => $this->here->id, 'paid' => '100000',
                'piece_swaps' => [['product_id' => $this->phone->id, 'from' => [self::B2], 'to' => [self::A2]]]],
            [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'serials' => [self::A1], 'warranty_months' => 12]],
        ), 'sales::validation.swap_not_on_bill');
        $this->assertSame(SerialNumber::IN_STOCK, SerialNumber::query()->numbered(self::A1)->value('status'), '⛔ ফেরা বিলে পিস বেরিয়ে গেল।');
    }
}
