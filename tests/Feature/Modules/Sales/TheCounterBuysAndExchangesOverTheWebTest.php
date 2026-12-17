<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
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
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের পর্দা থেকে — ওয়েবের পথে — পুরনো ফোন কেনা আর বদল (মালিক, ১১–১৭ ডিসেম্বর ২০২৬)।
 * ⓘ হিসাবের খুঁটিনাটি সেবার স্তরে আগেই ঢাকা ([[AnOldPhoneTakenInPaysPartOfTheBillTest]],
 *   [[AnOldPhoneBoughtIsPaidFromTheDrawerTest]]); এখানে পর্দা, রুট আর ফর্মের পথ।
 *
 * ভাঙার উপায়:
 * - top-bar বা #pos-buyform পর্দা থেকে সরালে — পর্দার পরীক্ষা লাল।
 * - `?mode=buy` পর্দায় না পৌঁছালে — কেনার মোডের পরীক্ষা লাল।
 * - [[PosController::buyBack()]] খুচরা ক্রেতায় না থামলে — buy-back পরীক্ষা লাল।
 * - [[PosController::checkout()]] `trade_in` ফেলে দিলে — EX/পরিশোধের পরীক্ষা লাল।
 */
final class TheCounterBuysAndExchangesOverTheWebTest extends TestCase
{
    use RefreshDatabase;

    private const NEW1 = '356938035643809';

    private const OLD1 = '350000111122228';

    private Product $phone;

    private Warehouse $here;

    private Customer $buyer;

    private int $walkIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $till = app(CashTillService::class)->create(['name_en' => 'Counter X', 'name_bn' => 'কাউন্টার X', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
        UsedGrade::ensureFor();

        // ⓘ উঁচু গাইড — কোনো দামে PIN লাগে না ([[TheOldPhonesPriceFollowsItsGuideTest]])
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->create(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId, 'price' => '999999999']);
        }

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::NEW1]], ['kind' => 'imei', 'warehouse_id' => $this->here->id]);

        $this->walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($this->walkIn)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function oldPhone(string $price): array
    {
        return [
            'product_id' => $this->phone->id,
            'imei' => self::OLD1,
            'grade_id' => UsedGrade::query()->where('code', 'B')->value('id'),
            'price' => $price,
            'nid' => '1990123456789',
            'declared' => '1',
            'data_wiped' => '1',
            'neir_checked' => '1',
        ];
    }

    public function test_the_counter_page_has_the_top_bar_and_the_buy_form(): void
    {
        $html = (string) $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->assertViewIs('sales::pos.counter')->getContent();

        $this->assertStringContainsString('data-pos-top', $html, '⛔ কাউন্টারের ওপরের পট্টি নেই।');
        $this->assertStringContainsString('id="pos-buyform"', $html, '⛔ পুরনো কেনার ফর্ম নেই।');
        $this->assertStringContainsString(e(route('sales.pos.buy_back', ['counter' => 1])), $html, '⛔ কেনার ফর্ম কাউন্টার মোড হারায়।');
    }

    public function test_mode_buy_opens_the_counter_in_buy_mode(): void
    {
        $html = (string) $this->get(route('sales.pos.index', ['counter' => 1, 'mode' => 'buy']))->assertOk()->assertViewIs('sales::pos.counter')->getContent();

        // ⓘ @js() বৈশিষ্ট্যের ভিতরে "buy" লেখে, HTML-এ &quot;buy&quot; — উদ্ধৃতিচিহ্ন যেটাই হোক
        $this->assertMatchesRegularExpression('/startMode: (\'|&quot;|")buy\1/', $html, '⛔ ?mode=buy পর্দায় কেনার মোডে পৌঁছায় না।');
    }

    public function test_a_buy_back_from_the_walk_in_customer_is_refused(): void
    {
        $this->from(route('sales.pos.index', ['counter' => 1]))
            ->post(route('sales.pos.buy_back', ['counter' => 1]), ['customer_id' => $this->walkIn, 'trade_in' => $this->oldPhone('5000')])
            ->assertSessionHasErrors('trade_in.customer');

        $this->assertSame(0, TradeIn::query()->count(), '⛔ খুচরা ক্রেতার কাছ থেকে কেনার কাগজ বসে গেল।');
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first(), '⛔ খুচরা ক্রেতার ফোন মজুদে ঢুকল।');
    }

    public function test_a_checkout_with_an_old_phone_makes_an_ex_paper_that_pays_part_of_the_bill(): void
    {
        $price = '14000';
        $paid = '100000';

        $response = $this->post(route('sales.pos.checkout', ['counter' => 1]), [
            'warehouse_id' => $this->here->id,
            'customer_id' => $this->buyer->id,
            'paid' => $paid,
            'idempotency_key' => 'test-web-exchange',
            'lines' => [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '50000', 'serials' => [self::NEW1], 'warranty_months' => 12]],
            'trade_in' => $this->oldPhone($price),
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales.pos.index', ['counter' => 1]));

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $trade = TradeIn::query()->sole();

        $this->assertStringStartsWith('EX', (string) $trade->document_no, '⛔ বদলের কাগজে EX নম্বর বসেনি।');
        $this->assertSame([TradeIn::SPENT, (int) $invoice->id], [$trade->status, (int) $trade->sales_invoice_id], '⛔ বদল এই বিলে খরচ হয়নি।');
        $this->assertSame(0, bccomp($price, $invoice->tradedAmount(), 4), '⛔ বিলে বদলের দাম পরিশোধ হিসেবে বসেনি।');
        $this->assertSame('0.0000', $invoice->fresh()->dueAmount(), '⛔ বদলের পরেও বিলে বাকি থেকে গেল।');

        // ⭐ ফেরত = নগদ − (মোট − বদল) — বদল না গুনলে ৳১৪,০০০ কম ফেরত দেখাত
        $change = bcsub($paid, bcsub((string) $invoice->total, $price, 4), 4);
        $response->assertSessionHas('saved', fn ($said) => str_contains((string) $said, Money::format($change)));
    }
}
