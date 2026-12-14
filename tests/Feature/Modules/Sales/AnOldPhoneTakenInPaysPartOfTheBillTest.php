<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\TradeInService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ বদল — ক্রেতার পুরনো ফোন নতুন বিলের একটা অংশ শোধ করে (মালিক, ১১ ডিসেম্বর ২০২৬; NEXUS main a6b97665d-এর একই হিসাব)।
 *
 * ⓘ খাতায় ডেবিট মজুদ / ক্রেডিট ক্রেতার পাওনা, নাম ধরে; বিলের বাকি থেকে বদলের টাকা বাদ; ফোনটা নিজের "(পুরনো)" পণ্যে,
 *   `in_qc`, দেওয়া দামের স্তরে।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - [[SalesInvoice::tradedAmount()]] শূন্য ফেরালে — বিলের বাকি বদলের সমান থেকে যায়।
 * - [[PosService::confirmAndTakeMoney()]]-এ `$total` থেকে বদল বাদ না দিলে — ক্যাশ রসিদ পুরো বিলের, খাতা ক্রেতাকে বেশি জমা দেয়।
 * - [[TradeInService::takeIn()]]-এ বিলের বেশি দামের পাহারা সরালে — "বিলের বেশি" পরীক্ষা লাল।
 * - [[TradeInService::usedTwinOf()]]-এর বদলে মূল পণ্যে ফোন ঢোকালে — জোড়া পণ্যের পরীক্ষা লাল।
 */
final class AnOldPhoneTakenInPaysPartOfTheBillTest extends TestCase
{
    use RefreshDatabase;

    private const NEW1 = '356938035643809';

    private const NEW2 = '860123456789014';

    private const OLD1 = '350000111122228';

    private const OLD2 = '490154203237518';

    private Product $phone;

    private Warehouse $here;

    private Customer $buyer;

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
        UsedGrade::ensureFor();

        // ⓘ উঁচু গাইড — এই পরীক্ষা গাইডের নয়, তাই কোনো দামে PIN লাগে না ([[TheOldPhonesPriceFollowsItsGuideTest]])
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->create(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId, 'price' => '999999999']);
        }

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::NEW1], ['no' => self::NEW2]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id]);

        $walkIn = (int) app(\App\Core\Services\SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function oldPhone(string $price, array $change = []): array
    {
        return array_merge([
            'product_id' => $this->phone->id,
            'imei' => self::OLD1,
            'grade_id' => UsedGrade::query()->where('code', 'B')->value('id'),
            'price' => $price,
            'nid' => '1990123456789',
            'declared' => true,
            'data_wiped' => true,
            'neir_checked' => true,
            'accessories' => 'বাক্স, চার্জার',
        ], $change);
    }

    /** @return array{invoice: SalesInvoice, change: string} */
    private function sell(string $paid, ?array $tradeIn, ?int $customerId = null, string $serial = self::NEW1): array
    {
        return app(PosService::class)->checkout(
            array_filter(['warehouse_id' => $this->here->id, 'paid' => $paid, 'customer_id' => $customerId ?? $this->buyer->id,
                'trade_in' => $tradeIn], fn ($v) => $v !== null),
            [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '50000', 'serials' => [$serial], 'warranty_months' => 12]],
        );
    }

    /** বিলের মোট — ভ্যাট বা গোল করা থাকলেও আসল অঙ্ক, পরীক্ষার আগে একটা খসড়া-ছাড়া হিসাবে */
    private function billTotal(): string
    {
        $probe = $this->sell('100000', null, null, self::NEW2)['invoice'];
        $total = (string) $probe->total;
        SerialNumber::query()->numbered(self::NEW2)->firstOrFail()->update(['status' => SerialNumber::IN_STOCK]);

        return $total;
    }

    /** ক্রেতার পাওনার খাতায় জের — ডেবিট − ক্রেডিট */
    private function owed(): string
    {
        return bcadd((string) (LedgerEntry::query()
            ->where('account_id', StandardChart::accountFor(StandardChart::RECEIVABLE)->id)
            ->where('party_type', 'customer')->where('party_id', $this->buyer->id)
            ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as n')->value('n') ?? '0'), '0', 4);
    }

    private function refused(callable $act, string $field, ?string $key = null, array $with = []): void
    {
        $bills = SalesInvoice::query()->count();
        $trades = TradeIn::query()->count();

        try {
            $act();
            $this->fail("⛔ {$field} আটকানোর কথা ছিল, বিল হয়ে গেল।");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), "⛔ ভুল ঘরে আটকাল: ".json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            if ($key !== null) {
                $this->assertContains(__($key, $with), $e->validator->errors()->all());
            }
        }

        $this->assertSame($bills, SalesInvoice::query()->count(), "⛔ {$field}: আটকানো বিলের খসড়া খাতায় রয়ে গেল।");
        $this->assertSame($trades, TradeIn::query()->count(), "⛔ {$field}: আটকানো বদলের কাগজ রয়ে গেল।");
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first(), "⛔ {$field}: আটকানো বদলের ফোন মজুদে ঢুকে গেল।");
        $this->assertSame(SerialNumber::IN_STOCK, SerialNumber::query()->numbered(self::NEW1)->value('status'), "⛔ {$field}: নতুন ফোন বেরিয়ে গেল।");
    }

    /** @return array<string, array{0: string}> */
    public static function prices(): array
    {
        // ⓘ ছোট, মাঝারি, পয়সাসহ, আর পুরো বিলের সমান (নগদ শূন্য) — সূত্র সব দামে এক: বাকি = মোট − নগদ − বদল
        return ['small' => ['1'], 'typical' => ['14000'], 'paisa' => ['12345.67'], 'whole bill' => ['TOTAL']];
    }

    #[DataProvider('prices')]
    public function test_the_old_phone_pays_its_price_and_the_bill_is_settled(string $price): void
    {
        $total = $this->billTotal();
        $price = $price === 'TOTAL' ? $total : $price;
        $cash = bcsub($total, $price, 4);
        $owedBefore = $this->owed();

        $result = $this->sell($cash, $this->oldPhone($price));
        $invoice = $result['invoice'];

        // ⓘ বদলের কাগজ — EX নম্বর, এই বিলে খরচ
        $trade = TradeIn::query()->sole();
        $this->assertStringStartsWith('EX', (string) $trade->document_no);
        $this->assertSame([TradeIn::SPENT, (int) $invoice->id, (int) $this->buyer->id], [$trade->status, (int) $trade->sales_invoice_id, (int) $trade->customer_id]);
        $this->assertSame(0, bccomp($price, (string) $trade->price, 4));
        $this->assertSame((int) auth()->id(), (int) $trade->neir_checked_by, '⛔ NEIR কে দেখলেন, লেখা নেই।');

        // ⭐ বিলের বাকি শূন্য — একক পাতা, তালিকার পথ আর ভারী তালিকার পথ, তিনটাই একই কথা বলে
        $this->assertSame('0.0000', $invoice->fresh()->dueAmount(), '⛔ বদলে শোধ অংশ বিলের বাকিতে রয়ে গেল।');
        $this->assertSame('0.0000', SalesInvoice::query()->withCollected()->findOrFail($invoice->id)->dueAmount(), '⛔ তালিকায় বাকি দেখায়।');
        $primed = SalesInvoice::query()->findOrFail($invoice->id);
        SalesInvoice::primeDue([$primed]);
        $this->assertSame('0.0000', $primed->dueAmount(), '⛔ ভারী তালিকার পথে বাকি দেখায়।');
        $this->assertSame('0.0000', $result['change']);

        // ⭐ খাতা — ডেবিট মজুদ / ক্রেডিট ক্রেতার পাওনা, বদলের দামে; ক্রেতার পাওনার খাতা মিলে শূন্য
        $legs = LedgerEntry::query()->where('source_type', TradeIn::STOCK_SOURCE)->where('source_id', $trade->id)->get();
        $inventory = StandardChart::accountFor(StandardChart::INVENTORY)->id;
        $receivable = StandardChart::accountFor(StandardChart::RECEIVABLE)->id;
        $this->assertSame(0, bccomp($price, (string) $legs->where('account_id', $inventory)->sum('debit'), 4), '⛔ মজুদে বদলের দাম বসেনি।');
        $toCustomer = $legs->where('account_id', $receivable)->where('party_type', 'customer')->where('party_id', $this->buyer->id);
        $this->assertSame(0, bccomp($price, (string) $toCustomer->sum('credit'), 4), '⛔ ক্রেতার পাওনায় বদলের জমা বসেনি।');

        $this->assertSame(0, bccomp($this->owed(), $owedBefore, 4), '⛔ বিল আর বদলের পরে ক্রেতার পাওনা বদলে গেল — কোথাও দুবার বা কম বসল।');

        // ⭐ ফোন — নিজের "(পুরনো)" পণ্যে, পুরনো, গ্রেড B, QC বাকি, দেওয়া দামের স্তরে
        $piece = SerialNumber::query()->numbered(self::OLD1)->firstOrFail();
        $used = Product::query()->findOrFail($piece->product_id);
        $this->assertSame([(int) $this->phone->id, SerialNumber::USED, SerialNumber::IN_QC], [(int) $used->used_twin_of, $piece->item_condition, $piece->status],
            '⛔ পুরনো ফোন নতুনের পণ্যে বা বেচার জন্য তৈরি অবস্থায় ঢুকল।');
        $this->assertStringEndsWith(TradeInService::USED_SUFFIX, (string) $used->code);
        $this->assertSame((int) $trade->serial_number_id, (int) $piece->id);
        $layer = CostLayer::query()->where('product_id', $used->id)->where('source_type', TradeIn::STOCK_SOURCE)->sole();
        $this->assertSame(0, bccomp($price, (string) $layer->unit_cost, 4), '⛔ পুরনো ফোনের খরচ দেওয়া দাম নয়।');

        // ⓘ অডিটে বদল
        $this->assertTrue(\App\Models\AuditTrail::query()->forRecord(TradeIn::class, (int) $trade->id)->where('action', 'trade_in_taken')->exists());
    }

    /**
     * ⭐ ক্রেতা বাকির চেয়ে বেশি নগদ দেন (গোল অঙ্ক) — ফেরত = নগদ − (মোট − বদল), রসিদ কেবল বাকিটুকু।
     * ⓘ হাতে: বাকি = মোট − ১৪,০০০; ক্রেতা দেন বাকি + ৫০০ → ফেরত ৳৫০০, রসিদ = বাকি, বিলের বাকি ০, পাওনা আগের মতো।
     * ⛔ ফেরত বিলের পুরো মোট ধরে গুনলে ৫০০ ফেরত হত না, রসিদে বেশি বসত আর ক্রেতার নামে ৫০০ জমা দেখাত (Mac run exch3, plant cashWhole)।
     */
    public function test_more_cash_than_the_rest_gives_change_after_the_old_phone(): void
    {
        $total = $this->billTotal();
        $rest = bcsub($total, '14000', 4);
        $owedBefore = $this->owed();

        $result = $this->sell(bcadd($rest, '500', 4), $this->oldPhone('14000'));

        $this->assertSame(0, bccomp($result['change'], '500', 4), '⛔ ফেরত ৫০০ নয় — বদলের অংশ বাদ না দিয়ে গোনা হয়েছে।');
        $this->assertSame('0.0000', $result['invoice']->fresh()->dueAmount());
        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->where('against_id', $result['invoice']->id)->sole();
        $this->assertSame(0, bccomp((string) $receipt->amount, $rest, 4), '⛔ রসিদে বাকির বেশি বসেছে — ফেরতের টাকাও খাতায় উঠেছে।');
        $this->assertSame(0, bccomp($this->owed(), $owedBefore, 4), '⛔ ক্রেতার নামে ফেরতের টাকা জমা দেখাচ্ছে।');
    }

    public function test_the_second_old_phone_of_a_model_reuses_its_used_twin(): void
    {
        $this->sell('30000', $this->oldPhone('14000'));
        $this->sell('30000', $this->oldPhone('15000', ['imei' => self::OLD2]), null, self::NEW2);

        $this->assertSame(1, Product::query()->where('used_twin_of', $this->phone->id)->count(), '⛔ একই মডেলের দুই পুরনো ফোনে দুই আলাদা পণ্য।');
        $this->assertSame([2, 1], [TradeIn::query()->count(), TradeIn::query()->distinct()->count('used_product_id')]);
        $this->assertSame(2, SerialNumber::query()->where('status', SerialNumber::IN_QC)->count());
    }

    public function test_an_exchange_without_its_papers_is_refused_and_nothing_moves(): void
    {
        $walkIn = (int) app(\App\Core\Services\SettingsService::class)->get('sales.walkin_customer_id', 0);

        $this->refused(fn () => $this->sell('40000', $this->oldPhone('14000'), $walkIn), 'trade_in.customer', 'sales::trade_in.needs_customer');
        $this->refused(fn () => $this->sell('40000', $this->oldPhone('14000', ['nid' => ' '])), 'trade_in.nid', 'sales::trade_in.needs_nid');
        $this->refused(fn () => $this->sell('40000', $this->oldPhone('14000', ['declared' => false])), 'trade_in.declared', 'sales::trade_in.needs_declaration');
        $this->refused(fn () => $this->sell('40000', $this->oldPhone('14000', ['data_wiped' => false])), 'trade_in.data_wiped', 'sales::trade_in.needs_wipe');
        $this->refused(fn () => $this->sell('40000', $this->oldPhone('14000', ['neir_checked' => false])), 'trade_in.neir_checked', 'sales::trade_in.needs_neir');
        $this->refused(fn () => $this->sell('40000', $this->oldPhone('0')), 'trade_in.price', 'sales::trade_in.needs_price');
        $this->refused(fn () => $this->sell('40000', $this->oldPhone('14000', ['grade_id' => 999999])), 'trade_in.grade_id', 'sales::trade_in.needs_grade');
    }

    public function test_an_exchange_worth_more_than_the_bill_is_refused(): void
    {
        $total = $this->billTotal();
        $over = bcadd($total, '1', 4);

        $this->refused(fn () => $this->sell('0', $this->oldPhone($over)), 'trade_in.price', 'sales::trade_in.over_bill', ['price' => $over, 'total' => $total]);
    }

    public function test_a_number_already_in_our_books_is_not_taken_in_again(): void
    {
        // ⛔ দোকানের নিজের গুদামের ফোনের IMEI বদলে "পুরনো" হয়ে আবার ঢোকে না — পুরো বিল ফেরে
        $bills = SalesInvoice::query()->count();

        try {
            $this->sell('40000', $this->oldPhone('14000', ['imei' => self::NEW2]));
            $this->fail('⛔ খাতার নম্বর বদলে আবার ঢুকল।');
        } catch (ValidationException) {
            // ⓘ বার্তা [[SerialNumberService::receive()]]-এর নিজের, বাংলায়
        }

        $this->assertSame($bills, SalesInvoice::query()->count(), '⛔ আটকানো বিলের খসড়া রয়ে গেল।');
        $this->assertSame(0, TradeIn::query()->count());
        $this->assertSame(SerialNumber::IN_STOCK, SerialNumber::query()->numbered(self::NEW1)->value('status'), '⛔ ফেরা বিলে নতুন ফোন বেরিয়ে গেল।');
        $this->assertSame(1, SerialNumber::query()->numbered(self::NEW2)->count());
    }
}
