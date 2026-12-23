<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Services\TradeInService;
use App\Modules\Sales\Support\BuyBackChecks;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ বদলের পর্দা (নমুনা v2 s3, মালিক ১৮ ডিসেম্বর ২০২৬) — গ্রাহকের ফোন আমাদের খাতায় খোঁজা, আমাদেরই বিক্রি করা ফোন ফেরত
 *   নেওয়া, অবস্থার যাচাই আর ছবি।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - [[CounterTradeLookupController]] মজুদের পিসে `in_stock` না দিলে, বা বিক্রি পিসে মূল বিল না দিলে — খোঁজার পরীক্ষা লাল।
 * - `can:sales.pos` সরালে — অনুমতিহীন লোকও IMEI ধরে কার কাছে কবে কত দামে বেচা হয়েছে দেখে ফেলে।
 * - [[TradeInService::intake()]]-এ বিক্রি পিস আবার নতুন করে `receive` করলে — "নম্বর আগেই খাতায়" বলে বদল থামে, বা দুটো পিস হয়।
 * - বিক্রির সূত্র (`out_source_*`) না মুছলে — মূল বিলের ফেরত দোকানে ফেরা পিসটাই আবার ধরে।
 * - [[TradeInService::checksOf()]] অচেনা ঘর রাখলে বা ৪০ অক্ষরে না কাটলে — যাচাইয়ের পরীক্ষা লাল।
 * - পুরনো কেনায় বদলের ৬ ঘর বসালে ([[BuyBackChecks]]-এর ১২ ঘরের বদলে) — পুরনো কেনার যাচাইয়ের পরীক্ষা লাল।
 * - [[PosController::keepTradePhotos()]] ছবি বদলের কাগজে না রাখলে, বা বদল ছাড়া বিলে কিছু রাখলে — ছবির পরীক্ষা লাল।
 */
final class TheSwapScreenFindsThePhoneInOurBooksTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const NEW1 = '356938035643809';

    private const NEW2 = '860123456789014';

    private const OLD1 = '350000111122228';

    private User $owner;

    private Product $phone;

    private Warehouse $here;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);
        Storage::fake('local');

        $till = app(CashTillService::class)->create(['name_en' => 'Counter S3', 'name_bn' => 'কাউন্টার S3', 'holder_id' => $this->owner->id]);
        app(ShiftService::class)->open($till, '0');
        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');
        // ⓘ কেনার টাকা যায় খোলা শিফটের নিজের ড্রয়ার থেকে ([[PosService::tillAccount()]]) — হাতের টাকা শূন্যের নিচে নামে না, তাই ওটাতেও টাকা
        $this->putMoneyIn(Account::query()->findOrFail($till->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
        UsedGrade::ensureFor();

        // ⓘ উঁচু গাইড — এই পরীক্ষা গাইডের নয়, তাই কোনো দামে PIN লাগে না
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->create(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId, 'price' => '999999999']);
        }

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::NEW1], ['no' => self::NEW2]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id]);

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function oldPhone(string $imei, array $change = []): array
    {
        return array_merge([
            'product_id' => $this->phone->id,
            'imei' => $imei,
            'grade_id' => UsedGrade::query()->where('code', 'B')->value('id'),
            'price' => '14000',
            'nid' => '1990123456789',
            'declared' => true,
            'data_wiped' => true,
            'neir_checked' => true,
        ], $change);
    }

    private function sell(string $serial, ?array $tradeIn = null): SalesInvoice
    {
        return app(PosService::class)->checkout(
            array_filter(['warehouse_id' => $this->here->id, 'paid' => '50000', 'customer_id' => $this->buyer->id,
                'trade_in' => $tradeIn], fn ($v) => $v !== null),
            [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '50000', 'serials' => [$serial], 'warranty_months' => 12]],
        )['invoice'];
    }

    /** @return array<string, mixed> */
    private function lookup(string $imei, ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->owner)->getJson(route('sales.pos.trade_lookup', ['imei' => $imei]))->assertOk()->json();
    }

    // ══ (১) IMEI খোঁজা ═════════════════════════════════════════════════════

    public function test_a_number_we_never_saw_is_not_found(): void
    {
        $this->assertSame(['found' => false], $this->lookup('111122223333444'), '⛔ খাতায় নেই এমন IMEI-তে কিছু পাওয়া গেল।');
    }

    public function test_a_phone_we_sold_brings_its_bill_price_and_model(): void
    {
        $invoice = $this->sell(self::NEW1);

        $found = $this->lookup(self::NEW1);

        $this->assertTrue($found['found']);
        $this->assertFalse($found['in_stock'], '⛔ বিক্রি হয়ে যাওয়া পিসকে মজুদে বলল।');
        $this->assertSame((string) $this->phone->id, $found['model_id'], '⛔ মডেল ঠিক বসেনি।');
        $this->assertIsArray($found['bill'], '⛔ আমাদের বিক্রি পিসে মূল বিল নেই।');
        $this->assertSame((string) $invoice->document_no, $found['bill']['no']);
        $this->assertSame(0, bccomp('50000', (string) $found['bill']['paid'], 4), '⛔ মূল বিলের দাম ভুল।');
        $this->assertSame((string) $this->buyer->id, $found['bill']['customer_id']);
        $this->assertSame(0, $found['bill']['days']);
    }

    public function test_a_piece_still_in_our_stock_is_flagged(): void
    {
        $found = $this->lookup(self::NEW2);

        $this->assertTrue($found['found']);
        $this->assertTrue($found['in_stock'], '⛔ মজুদের পিসকে গ্রাহকের ফোন বলে নেওয়া যেত।');
        $this->assertNull($found['bill']);
    }

    public function test_someone_without_the_counter_key_cannot_look_up_a_phone(): void
    {
        $this->sell(self::NEW1);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $stranger = User::factory()->create();
        $stranger->companies()->attach($company, ['is_active' => true]);
        $stranger->forceFill(['current_company_id' => $company->id])->save();

        $this->actingAs($stranger)->getJson(route('sales.pos.trade_lookup', ['imei' => self::NEW1]))->assertForbidden();
    }

    // ══ (২) আমাদেরই বিক্রি করা ফোন বদলে ফেরত ════════════════════════════

    public function test_a_phone_we_sold_comes_back_as_the_same_piece_in_qc(): void
    {
        $first = $this->sell(self::NEW1);
        $pieceId = (int) SerialNumber::query()->numbered(self::NEW1)->value('id');
        // ⓘ ফেরতের দিনের (sales.own_sale_return_days, ৭) পরে ফিরল — তখনই এটা সত্যিই পুরনো কেনা ([[TradeInService::assertNotARecentOwnSale()]];
        //   ভিতরে এলে বিক্রয় ফেরত, নিচের আলাদা দাবি)। বিলের তারিখ সরাসরি পেছানো — মডেলের পাকা-কাগজের পাহারা পেরিয়ে, শুধু পরীক্ষায়।
        SalesInvoice::query()->whereKey($first->id)->update(['trx_date' => now()->subDays(8)->toDateString()]);

        $second = $this->sell(self::NEW2, $this->oldPhone(self::NEW1));

        $trade = TradeIn::query()->sole();
        $this->assertSame((int) $second->id, (int) $trade->sales_invoice_id);
        $this->assertSame(1, SerialNumber::query()->numbered(self::NEW1)->count(), '⛔ ফেরত ফোনের জন্য দ্বিতীয় পিস বানানো হলো।');

        $piece = SerialNumber::query()->findOrFail($pieceId);
        $used = app(TradeInService::class)->usedTwinOf($this->phone);
        $this->assertSame((int) $used->id, (int) $piece->product_id, '⛔ ফেরত ফোন পুরনো-জোড়া পণ্যে যায়নি।');
        $this->assertSame([SerialNumber::IN_QC, SerialNumber::USED], [$piece->status, $piece->item_condition]);
        $this->assertNull($piece->out_source_type, '⛔ বিক্রির সূত্র রয়ে গেল — মূল বিলের ফেরত এই পিস আবার ধরবে।');
        $this->assertNull($piece->out_source_id);
        $this->assertSame([TradeIn::STOCK_SOURCE, (int) $trade->id], [$piece->in_source_type, (int) $piece->in_source_id]);
        $this->assertSame($pieceId, (int) $trade->serial_number_id);
        $this->assertSame((string) $first->document_no, $trade->origin_bill_no, '⛔ বদলের কাগজে মূল বিল বসেনি।');
        $this->assertStringContainsString((string) $first->document_no, (string) $piece->remarks);
    }

    public function test_a_phone_we_sold_inside_the_return_days_is_sent_to_the_return_not_bought(): void
    {
        $first = $this->sell(self::NEW1);

        try {
            $this->sell(self::NEW2, $this->oldPhone(self::NEW1));
            $this->fail('⛔ ৭ দিনের ভিতরে আমাদেরই বেচা ফোন পুরনো কেনা হয়ে বসল — আয় খাতায় থেকে মজুদ আর লাভ দুটোই বেশি।');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('trade_in.imei', $e->errors());
            $this->assertStringContainsString((string) $first->document_no, $e->errors()['trade_in.imei'][0]);
        }

        $this->assertSame(0, TradeIn::query()->count(), '⛔ ফেরানো বদলের কাগজ রয়ে গেল।');
        $this->assertSame(SerialNumber::SOLD, SerialNumber::query()->numbered(self::NEW1)->value('status'), '⛔ ফেরানো বদলে পিস নড়ল।');
    }

    public function test_a_phone_from_outside_has_no_origin_bill(): void
    {
        $this->sell(self::NEW1, $this->oldPhone(self::OLD1));

        $trade = TradeIn::query()->sole();
        $this->assertNull($trade->origin_bill_no, '⛔ বাইরের ফোনে মূল বিল বসল।');
        $this->assertSame(SerialNumber::IN_QC, SerialNumber::query()->numbered(self::OLD1)->value('status'));
    }

    // ══ (৩) অবস্থার যাচাই ══════════════════════════════════════════════════

    public function test_only_the_known_checks_are_kept_and_each_is_cut_to_forty(): void
    {
        $this->sell(self::NEW1, $this->oldPhone(self::OLD1, ['checks' => [
            'box' => '',
            'battery' => ' 87 ',
            'evil' => 'drop table',
            'screen' => 'ok',
            'body' => str_repeat('দাগ', 20),
        ]]));

        $kept = TradeIn::query()->sole()->checks;

        $this->assertSame(['screen', 'body', 'battery'], array_keys((array) $kept), '⛔ অচেনা বা খালি ঘর জমল, বা ক্রম বদলাল।');
        $this->assertSame('ok', $kept['screen']);
        $this->assertSame('87', $kept['battery']);
        $this->assertSame(40, mb_strlen($kept['body']), '⛔ লম্বা লেখা ৪০ অক্ষরে কাটা হয়নি।');
        $this->assertSubset(TradeInService::CHECKS, array_keys((array) $kept));
    }

    public function test_no_checks_leaves_the_column_empty(): void
    {
        $this->sell(self::NEW1, $this->oldPhone(self::OLD1, ['checks' => ['screen' => '  ', 'evil' => 'x']]));

        $this->assertNull(TradeIn::query()->sole()->checks);
    }

    public function test_a_buy_back_keeps_its_twelve_answers_not_the_swaps_six(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '50000');
        $answers = array_map(fn (array $a) => $a === [] ? '91' : $a[0], BuyBackChecks::QUESTIONS);
        $answers['screen'] = 'marks';

        $this->post(route('sales.pos.buy_back', ['counter' => 1]), [
            'customer_id' => $this->buyer->id,
            'trade_in' => $this->oldPhone(self::OLD1, ['price' => '15000', 'checks' => $answers + ['charging' => 'ok']]),
            'photos' => ['nid' => UploadedFile::fake()->image('nid.jpg', 640, 400)],
        ])->assertSessionHasNoErrors();

        $kept = (array) TradeIn::query()->where('kind', TradeIn::KIND_BUY_BACK)->sole()->checks;

        $this->assertSame(array_keys(BuyBackChecks::QUESTIONS), array_keys($kept), '⛔ পুরনো কেনায় ১২ ঘরের উত্তর জমেনি (বা বদলের ঘর ঢুকল)।');
        $this->assertArrayNotHasKey('charging', $kept, '⛔ বদলের ঘর পুরনো কেনায় ঢুকল।');
        $this->assertSame('marks', $kept['screen']);
        $this->assertSame('91', $kept[BuyBackChecks::BATTERY]);
    }

    // ══ (৪) ছবি ════════════════════════════════════════════════════════════

    /** @return array<string, mixed> */
    private function bill(?array $tradeIn, array $photos = []): array
    {
        return array_filter([
            'warehouse_id' => $this->here->id,
            'paid' => '50000',
            'customer_id' => $this->buyer->id,
            'lines' => [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '50000', 'serials' => [self::NEW1], 'warranty_months' => 12]],
            'trade_in' => $tradeIn,
            'trade_photos' => $photos,
        ], fn ($v) => $v !== null && $v !== []);
    }

    public function test_photos_sent_with_a_swap_bill_are_kept_on_the_trade_in(): void
    {
        $this->post(route('sales.pos.checkout'), $this->bill($this->oldPhone(self::OLD1), [
            UploadedFile::fake()->image('front.jpg', 640, 900),
            UploadedFile::fake()->image('nid.jpg', 640, 400),
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $trade = TradeIn::query()->sole();
        $kept = app(AttachmentEngine::class)->listFor('sales', TradeIn::drillSourceType(), (int) $trade->id);
        $this->assertCount(2, $kept, '⛔ বদলের ছবি বদলের কাগজে সংযুক্তি হয়নি।');
    }

    public function test_a_swap_bill_without_photos_goes_through_as_before(): void
    {
        $this->post(route('sales.pos.checkout'), $this->bill($this->oldPhone(self::OLD1)))->assertSessionHasNoErrors()->assertRedirect();

        $trade = TradeIn::query()->sole();
        $this->assertCount(0, app(AttachmentEngine::class)->listFor('sales', TradeIn::drillSourceType(), (int) $trade->id));
        $this->assertSame(1, SalesInvoice::query()->whereKey((int) $trade->sales_invoice_id)->count());
    }

    public function test_photos_on_a_bill_with_no_swap_are_not_kept_anywhere(): void
    {
        $attachments = Attachment::query()->count();

        $this->post(route('sales.pos.checkout'), $this->bill(null, [UploadedFile::fake()->image('front.jpg')]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(0, TradeIn::query()->count());
        $this->assertSame($attachments, Attachment::query()->count(), '⛔ বদল ছাড়া বিলের ছবি কোথাও জমে গেল।');
    }

    public function test_a_file_that_is_not_a_picture_stops_the_bill(): void
    {
        $bills = SalesInvoice::query()->count();

        $this->post(route('sales.pos.checkout'), $this->bill($this->oldPhone(self::OLD1), [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]))
            ->assertSessionHasErrors('trade_photos.0');

        $this->assertSame($bills, SalesInvoice::query()->count());
        $this->assertSame(0, TradeIn::query()->count());
    }

    /** @param list<string> $allowed */
    private function assertSubset(array $allowed, array $keys): void
    {
        $this->assertSame([], array_values(array_diff($keys, $allowed)));
    }
}
