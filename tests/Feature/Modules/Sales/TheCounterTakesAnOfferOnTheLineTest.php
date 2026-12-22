<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionApplication;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionCondition;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Models\PromotionCouponRedemption;
use App\Modules\Promotion\Services\CouponDesk;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের "অফারে" চিপ — অফার বিলের সারিতে বসে, ইঞ্জিনের দামে (মালিকের ok করা নমুনা, ৮ ডিসেম্বর ২০২৬; [[CounterOffers]])।
 *
 * ── হাতে মেলানো ──────────────────────────────────────────────────────
 * 3 × ৳150 = ৳450; 10% অফার → ছাড় ৳45; বিল ৳405।
 *
 * ⛔ যা ভাঙলে লাল:
 * - পর্দা দেখায় এক ছাড়, বিলে বসে আরেক (ইঞ্জিনের দাম আর বসানো না মিললে);
 * - না-খাটা অফার পর্দার পাঠানো আইডিতে বসে যায়;
 * - প্রচার বন্ধ, তবু অফার বসে;
 * - অফারের ছাড় `promotion_discount`-এ আলাদা না বসে (হাতের ছাড়ের সীমায় গোনা হত)।
 *
 * ⓘ অফার, কুপন আর পয়েন্টের ছাড়ও প্রতিটা বিলে মালিকের সই চায় — মালিক, ৫ অক্টোবর ২০২৬: "অফার-ছাড়ে সই মালিক দেবেন"
 *   ([[SalesInvoiceService::discountAwaitingSignature()]])। তাই বিক্রির ফর্মে মালিক কাউন্টারেই সই দেন (`approver_*`);
 *   সই ছাড়া বিল খসড়ায় ঝুলে থাকে — [[test_an_offer_bill_waits_for_the_owner_and_earns_no_points_until_signed()]]।
 */
final class TheCounterTakesAnOfferOnTheLineTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashTill $till;

    private Product $product;

    private Warehouse $warehouse;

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

        $this->till = app(CashTillService::class)->create(['name_en' => 'Counter 2', 'name_bn' => 'কাউন্টার 2', 'holder_id' => $this->owner->id]);
        $this->product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        app(ShiftService::class)->open($this->till, '0');
    }

    public function test_the_screen_is_told_which_offer_fits_and_for_how_much(): void
    {
        $offer = $this->offer('1');

        $found = $this->getJson(route('sales.pos.offers', [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150']],
        ]))->assertOk()->json('lines');

        $this->assertCount(1, $found);
        $this->assertSame([(int) $offer->id], array_column($found[0], 'id'), '⛔ খাটা অফার চিপে নেই');
        $this->assertSame(0, bccomp((string) $found[0][0]['worth'], '45', 4), '⛔ চিপের ছাড় 450-এর 10% = 45 নয়');
    }

    public function test_the_offer_sits_on_the_bill_line_at_the_engines_price(): void
    {
        $offer = $this->offer('1');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([(int) $offer->id], '405', 'test-offer'))
            ->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-offer')->firstOrFail();
        $line = $bill->lines()->firstOrFail();

        // ⓘ হাতে: 3 × 150 = 450 − 45 = 405
        $this->assertSame(0, bccomp((string) $bill->total, '405', 4), '⛔ বিলের মোট 405 নয়');
        $this->assertSame(0, bccomp((string) $line->promotion_discount, '45', 4), '⛔ সারির অফারের ছাড় 45 নয়');
        $this->assertSame(0, bccomp((string) $line->discount, '45', 4), '⛔ সারির মোট ছাড়ে অফার নেই');

        $applied = PromotionApplication::query()->where('source_type', SalesInvoice::drillSourceType())
            ->where('source_id', $bill->id)->whereNull('reversed_at')->get();
        $this->assertCount(1, $applied, '⛔ অফারের খাতায় প্রয়োগ নেই');
        $this->assertSame((int) $line->id, (int) $applied[0]->source_line_id, '⛔ প্রয়োগ অন্য সারিতে বাঁধা');
        $this->assertSame(0, bccomp((string) $applied[0]->worth, '45', 4), '⛔ বিলে এক ছাড়, অফারের খাতায় আরেক');
    }

    public function test_an_offer_that_does_not_fit_the_line_is_refused_and_nothing_is_billed(): void
    {
        // ⓘ 5 পিস থেকে খাটে — 3 পিসে নয়
        $offer = $this->offer('5');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([(int) $offer->id], '405', 'test-unfit'))
            ->assertSessionHasErrors('lines');

        $this->assertNull(SalesInvoice::query()->where('idempotency_key', 'test-unfit')->first(), '⛔ না-খাটা অফারে বিল বসল');
        $this->assertSame(0, PromotionApplication::query()->count(), '⛔ না-খাটা অফার খাতায় বসল');
    }

    public function test_with_promotions_off_the_chip_is_empty_and_an_offer_is_refused(): void
    {
        $offer = $this->offer('1');
        app(SettingsService::class)->set('promotion.enabled', false);

        $found = $this->getJson(route('sales.pos.offers', [
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150']],
        ]))->assertOk()->json('lines');
        $this->assertSame([[]], $found, '⛔ প্রচার বন্ধ, তবু চিপে অফার');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([(int) $offer->id], '405', 'test-off'))
            ->assertSessionHasErrors('lines');
        $this->assertSame(0, PromotionApplication::query()->count(), '⛔ প্রচার বন্ধ, তবু অফার বসল');
    }

    public function test_a_bill_without_offers_is_billed_as_before(): void
    {
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([], '450', 'test-plain'))->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-plain')->firstOrFail();
        $this->assertSame(0, bccomp((string) $bill->total, '450', 4));
        $this->assertSame(0, bccomp((string) $bill->lines()->firstOrFail()->promotion_discount, '0', 4));
    }

    /** ⭐ F7 — পর্দা জানে কোন সারিতে কত; ভুল কোডে 422, কিছু বসে না */
    public function test_f7_tells_the_screen_where_the_coupon_fits(): void
    {
        $this->coupon('SAVE10', 1);

        $found = $this->getJson(route('sales.pos.coupon', [
            'code' => ' save10 ',
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150']],
        ]))->assertOk()->json();
        $this->assertSame(0, bccomp((string) $found['lines'][0], '45', 4), '⛔ কুপনের ছাড় 450-এর 10% = 45 নয়');

        // ⓘ পর্দার F7-এ অচেনা কোড — বার্তায় কোডটা (PosController::coupon → coupon_unknown)
        $refused = $this->getJson(route('sales.pos.coupon', [
            'code' => 'NOPE',
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150']],
        ]))->assertStatus(422)->json('message');
        $this->assertSame(__('sales::offers.coupon_unknown', ['code' => 'NOPE']), $refused);

        // ⓘ বিল পাকা করার সময় সারিতে না-খাটা কুপন — বার্তায় কোড আর পণ্যের নাম, ক্যাশিয়ার জানেন কোন সারিতে খাটেনি; বিল হয় না
        //   (Infection 37ba25ccd: CounterOffers:138 ArrayItem — Mac q8b: আগের লেখা পর্দার পথে এই বার্তা খুঁজত, সেখানে আসে না)
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([], '450', 'test-nope', 'NOPE'))
            ->assertSessionHasErrors(['coupon' => __('sales::offers.coupon_not_here', ['code' => 'NOPE', 'product' => $this->product->name()])]);
        $this->assertSame(0, SalesInvoice::query()->where('idempotency_key', 'test-nope')->count(), '⛔ না-খাটা কুপনে বিল হল');
    }

    /** ⭐ কুপন বিলের সারিতে: হাতে 450 − 45 = 405; ব্যবহার লেখা; একবারের কুপন দ্বিতীয় বিলে খাটে না */
    public function test_a_coupon_comes_off_the_bill_line_and_a_single_use_coupon_works_once(): void
    {
        $this->coupon('SAVE10', 1);

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([], '405', 'test-coupon', 'SAVE10'))->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-coupon')->firstOrFail();
        $this->assertSame(0, bccomp((string) $bill->total, '405', 4), '⛔ কুপনের বিল 405 নয়');
        $this->assertSame(0, bccomp((string) $bill->lines()->firstOrFail()->promotion_discount, '45', 4), '⛔ কুপনের ছাড় সারিতে নেই');
        $this->assertSame(1, (int) PromotionCoupon::query()->where('code', 'SAVE10')->value('used_count'), '⛔ কুপনের ব্যবহার লেখা হয়নি');
        $this->assertSame(1, PromotionCouponRedemption::query()->where('source_id', $bill->id)->whereNull('reversed_at')->count());

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $this->form([], '405', 'test-coupon-2', 'SAVE10'))->assertSessionHasErrors();
        $this->assertNull(SalesInvoice::query()->where('idempotency_key', 'test-coupon-2')->first(), '⛔ শেষ হওয়া কুপনে দ্বিতীয় বিল বসল');
        $this->assertSame(1, (int) PromotionCoupon::query()->where('code', 'SAVE10')->value('used_count'), '⛔ ব্যর্থ বিলেও কুপনের ব্যবহার বাড়ল');
    }

    /**
     * ⭐ কাউন্টারের খরচ আর রাউন্ডিং খাতায় বসে (মালিক, ১৯ ডিসেম্বর ২০২৬) — 450-এর বিলে 50 খরচ = 500; খরচ বিক্রয় নয়, নিজের আয়ের খাতে।
     * ⛔ আগে রাউন্ডিং খাতায় বসত না — পর্দা গোল মোট দেখাত, বিল পয়সাসহ।
     */
    public function test_a_charge_and_the_rounding_land_on_the_counter_bill(): void
    {
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '500', 'chg-50'), 'charge_amount' => '50', 'charge_note' => 'ডেলিভারি'])
            ->assertSessionHasNoErrors();
        $bill = SalesInvoice::query()->where('idempotency_key', 'chg-50')->firstOrFail();
        $this->assertSame(0, bccomp((string) $bill->freight_charge, '50', 4), '⛔ খরচ বিলে বসেনি');
        $this->assertSame(0, bccomp((string) $bill->total, '500', 4), '⛔ খরচসহ মোট 500 নয়');

        // ⓘ ২০ ডিসেম্বর ২০২৬ থেকে রাউন্ডিং খাতা নিজে কষে — 450 পূর্ণ টাকা, তাই পর্দার −0.25 অমিল, বিল ফেরে
        //   (পয়সাসহ বিলের রাউন্ডিং: [[TheCounterRoundsItsOwnBillTest]])
        app(SettingsService::class)->set('sales.pos_rounding', true);
        $this->from(route('sales.pos.index'))->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '450', 'rnd-25'), 'rounding_amount' => '-0.25'])
            ->assertSessionHasErrors('rounding_amount');
        $this->assertNull(SalesInvoice::query()->where('idempotency_key', 'rnd-25')->first(), '⛔ খাতার সাথে না-মেলা রাউন্ডিংয়ে বিল বসল');
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '450', 'rnd-0'), 'rounding_amount' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp((string) SalesInvoice::query()->where('idempotency_key', 'rnd-0')->firstOrFail()->total, '450', 4));
    }

    /**
     * ⭐ পয়েন্ট ভাঙাতে গ্রাহকের সম্মতি (মালিক, ১৯ ডিসেম্বর ২০২৬) — খাতার মোবাইলে কোড যায়; কোড না মিললে বিলে পয়েন্ট খাটে না।
     * ⛔ অন্য নম্বরে কোড যায় না, ভুল কোডে সম্মতি হয় না।
     */
    public function test_points_need_the_code_sent_to_the_customers_own_mobile(): void
    {
        app(SettingsService::class)->set('sales.points_otp', true);
        $this->offer('1', PromotionType::QUANTITY_SLAB, 'PROM-POS-OTP', BenefitKind::POINTS, '50');
        $customer = Customer::query()->whereKeyNot((int) app(SettingsService::class)->get('sales.walkin_customer_id', 0))->firstOrFail();
        $customer->forceFill(['phone' => '01711000111', 'email' => null])->save();
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '450', 'otp-earn'), 'customer_id' => $customer->id])->assertSessionHasNoErrors();

        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '420', 'otp-none'), 'customer_id' => $customer->id, 'points' => '30'])
            ->assertSessionHasErrors('points');
        $this->assertFalse(SalesInvoice::query()->where('idempotency_key', 'otp-none')->exists(), '⛔ কোড ছাড়াই পয়েন্টের বিল হল');

        $this->postJson(route('sales.pos.points_otp'), ['customer_id' => $customer->id, 'phone' => '01999000222'])->assertStatus(422);
        $this->postJson(route('sales.pos.points_otp'), ['customer_id' => $customer->id, 'phone' => '+8801711000111'])->assertOk()->assertJson(['ok' => true]);
        $sms = \App\Models\SmsOutbox::query()->where('source', 'points_otp')->latest('id')->firstOrFail();
        $this->assertSame('01711000111', $sms->phone, '⛔ কোড খাতার নম্বরে যায়নি');
        $this->assertSame(1, preg_match('/\d{6}/', (string) $sms->body, $m));

        $wrong = $m[0] === '000000' ? '111111' : '000000';
        $this->postJson(route('sales.pos.points_verify'), ['customer_id' => $customer->id, 'code' => $wrong])->assertOk()->assertJson(['ok' => false]);
        $this->postJson(route('sales.pos.points_verify'), ['customer_id' => $customer->id, 'code' => $m[0]])->assertOk()->assertJson(['ok' => true]);

        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '420', 'otp-ok'), 'customer_id' => $customer->id, 'points' => '30'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(SalesInvoice::query()->where('idempotency_key', 'otp-ok')->exists(), '⛔ কোড মেলার পরেও বিল হল না');
    }

    /**
     * ⭐ পয়েন্ট — নামের ক্রেতা বিলে 50 পয়েন্ট পান; পরের বিলে 30 খরচ করলে (১ পয়েন্ট = ৳1) বিল 450 − 30 = 420, আর আবার 50 জমে:
     * ব্যালান্স 50 − 30 + 50 = 70। ব্যালান্সের বেশি খরচে বিল নেই; খুচরা বিলে পয়েন্ট নেই।
     */
    public function test_points_are_earned_on_a_named_bill_and_spent_off_the_next(): void
    {
        $this->offer('1', PromotionType::QUANTITY_SLAB, 'PROM-POS-PTS', BenefitKind::POINTS, '50');
        $customer = Customer::query()->whereKeyNot((int) app(SettingsService::class)->get('sales.walkin_customer_id', 0))->firstOrFail();
        $ledger = app(LoyaltyLedger::class);

        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '450', 'test-earn'), 'customer_id' => $customer->id])->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp($ledger->balance((int) $customer->id), '50', 4), '⛔ নামের বিলে পয়েন্ট জমেনি');

        $screen = $this->getJson(route('sales.pos.offers', [
            'customer_id' => $customer->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150']],
        ]))->assertOk()->json('points');
        $this->assertSame(0, bccomp((string) $screen['points'], '50', 4), '⛔ পর্দায় ব্যালান্স নেই');
        $this->assertSame(0, bccomp((string) $screen['earn'], '50', 4), '⛔ পর্দায় "এই বিলে জমবে" নেই');

        \Illuminate\Support\Facades\Cache::put(\App\Modules\Sales\Services\PointsOtp::okKey((int) auth()->id(), (int) $customer->id), true, 600);
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '420', 'test-spend'), 'customer_id' => $customer->id, 'points' => '30'])
            ->assertSessionHasNoErrors();
        $bill = SalesInvoice::query()->where('idempotency_key', 'test-spend')->firstOrFail();
        $this->assertSame(0, bccomp((string) $bill->total, '420', 4), '⛔ পয়েন্টের বিল 420 নয়');
        $this->assertSame(0, bccomp((string) $bill->lines()->firstOrFail()->promotion_discount, '30', 4), '⛔ পয়েন্টের ছাড় সারিতে নেই');
        $this->assertSame(0, bccomp($ledger->balance((int) $customer->id), '70', 4), '⛔ ব্যালান্স 50 − 30 + 50 = 70 নয়');

        // ⛔ ব্যালান্সের বেশি — বিল নেই, ব্যালান্স অটুট
        \Illuminate\Support\Facades\Cache::put(\App\Modules\Sales\Services\PointsOtp::okKey((int) auth()->id(), (int) $customer->id), true, 600);
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '370', 'test-over'), 'customer_id' => $customer->id, 'points' => '80'])
            ->assertSessionHasErrors();
        $this->assertNull(SalesInvoice::query()->where('idempotency_key', 'test-over')->first(), '⛔ ব্যালান্সের বেশি পয়েন্টে বিল বসল');
        $this->assertSame(0, bccomp($ledger->balance((int) $customer->id), '70', 4), '⛔ ব্যর্থ বিলে পয়েন্ট নড়ল');

        // ⛔ খুচরা বিলে পয়েন্ট নেই
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '440', 'test-walkin'), 'points' => '10'])
            ->assertSessionHasErrors('points');
    }

    /**
     * ⭐ ফেরতের কাগজ থেকে পুরো পথ (CO, 19 Dec): 30-point spend bill (450 - 30 = 420, 3 pcs) → confirm a 1-pc return →
     *    share 1/3 = 10 points back; একই ফেরত দ্বিতীয়বার নিশ্চিত হয় না, তাই আর নয়।
     */
    public function test_a_partial_return_of_a_points_bill_gives_back_its_share_of_the_points(): void
    {
        $this->offer('1', PromotionType::QUANTITY_SLAB, 'PROM-POS-PTR', BenefitKind::POINTS, '50');
        $customer = Customer::query()->whereKeyNot((int) app(SettingsService::class)->get('sales.walkin_customer_id', 0))->firstOrFail();
        $ledger = app(LoyaltyLedger::class);
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '450', 'ret-earn'), 'customer_id' => $customer->id])->assertSessionHasNoErrors();

        \Illuminate\Support\Facades\Cache::put(\App\Modules\Sales\Services\PointsOtp::okKey((int) auth()->id(), (int) $customer->id), true, 600);
        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$this->form([], '420', 'ret-spend'), 'customer_id' => $customer->id, 'points' => '30'])
            ->assertSessionHasNoErrors();
        $bill = SalesInvoice::query()->where('idempotency_key', 'ret-spend')->firstOrFail();
        $before = $ledger->balance((int) $customer->id);
        $line = $bill->lines()->firstOrFail();

        $returns = app(\App\Modules\Sales\Services\SalesReturnService::class);
        $return = $returns->create(
            ['customer_id' => $bill->customer_id, 'warehouse_id' => $bill->warehouse_id, 'sales_invoice_id' => $bill->id, 'trx_date' => now()->toDateString(),
                'reason_code_id' => \App\Modules\MasterData\Models\ReasonCode::query()->inContext(\App\Modules\MasterData\Models\ReasonCode::SALES_RETURN)->where('code', 'DAMAGE')->firstOrFail()->id],
            [['product_id' => $line->product_id, 'sales_invoice_line_id' => $line->id, 'qty' => '1', 'rate' => (string) $line->rate]],
        );
        $returns->confirm($return->fresh(['lines']));

        // ⓘ একই ফেরতে দুটো আলাদা সারি: খরচের ভাগ ফেরত (source sales_return) আর এই বিলে জমা পয়েন্টের ভাগ কাটা
        //   ([[PointsProgram::takeBackForReturn()]], source promotion:return, ২০ ডিসেম্বর থেকে) — তাই ব্যালান্সের মোট বদল নয়, প্রতিটা সারি আলাদা দেখা।
        $entries = \App\Modules\Promotion\Models\LoyaltyEntry::query()->where('kind', 'adjust')->where('source_id', $return->id);
        $given = (string) (clone $entries)->where('source_type', 'sales_return')->sum('points');
        $taken = (string) (clone $entries)->where('source_type', \App\Modules\Promotion\Services\PointsProgram::RETURN_SOURCE)->sum('points');
        $share = bcadd(bcdiv(bcmul('30', (string) $return->fresh()->total, 12), (string) $bill->total, 12), '0.00005', 4);
        $this->assertSame(0, bccomp($share, $given, 4), '⛔ ফেরতে খরচ করা পয়েন্টের ভাগ ফেরেনি');
        $this->assertSame(1, (clone $entries)->where('source_type', 'sales_return')->count());
        $this->assertSame(0, bccomp(bcadd($given, $taken, 4), bcsub($ledger->balance((int) $customer->id), $before, 4), 4),
            '⛔ ব্যালান্সের বদল দুই সারির যোগ নয়');
    }

    /**
     * ⛔ সই ছাড়া অফারের বিল — খসড়া, কাউন্টারে ঝুলে, সইয়ের অনুরোধ বসে, আর পয়েন্ট জমে না (কেবল নিশ্চিত বিলে জমে)।
     * সই দিয়ে আবার চাপলে সেই খসড়াটাই বিল হয়, আর তখন পয়েন্ট জমে — একবারই।
     */
    public function test_an_offer_bill_waits_for_the_owner_and_earns_no_points_until_signed(): void
    {
        $offer = $this->offer('1');
        $points = $this->offer('1', PromotionType::QUANTITY_SLAB, 'PROM-POS-PTS', BenefitKind::POINTS, '50');

        // ⓘ দুটোই "সেরাটা একা" হলে ইঞ্জিন একটাই রাখে — এখানে দুটো একসাথে খাটে (অফারের নিজের ঘোষণা, [[PromotionCombines::ADDS]])
        foreach ([$offer, $points] as $each) {
            $each->combines = PromotionCombines::ADDS;
            $each->save();
        }

        $customer = Customer::query()->whereKeyNot((int) app(SettingsService::class)->get('sales.walkin_customer_id', 0))->firstOrFail();
        $ledger = app(LoyaltyLedger::class);
        $unsigned = array_diff_key($this->form([(int) $offer->id], '405', 'test-wait'), ['approver_email' => 1, 'approver_password' => 1]);

        $this->post(route('sales.pos.checkout', ['counter' => 1]), [...$unsigned, 'customer_id' => $customer->id])->assertSessionHasErrors('discount');

        $draft = SalesInvoice::query()->where('idempotency_key', 'test-wait')->firstOrFail();
        $this->assertSame(DocumentStatus::DRAFT, $draft->status, '⛔ সই ছাড়াই অফারের বিল নিশ্চিত হল');
        $this->assertNotNull($draft->parked_at, '⛔ সইয়ের অপেক্ষার বিল কাউন্টারে ঝুলে নেই');
        $asked = Approval::query()->where('action', 'discount')->where('status', Approval::PENDING)->sole();
        $this->assertSame(0, bccomp((string) $asked->amount, '45', 4), '⛔ সইয়ের অনুরোধ অফারের ছাড় 45-এর নয়');
        $this->assertSame(0, bccomp($ledger->balance((int) $customer->id), '0', 4), '⛔ সই না পাওয়া খসড়াতেও পয়েন্ট জমল');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), [
            ...$this->form([(int) $offer->id], '405', 'test-wait-2'), 'customer_id' => $customer->id, 'resumed_invoice_id' => $draft->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(DocumentStatus::CONFIRMED, $draft->fresh()->status, '⛔ সইয়ের পরে সেই খসড়াটা বিল হয়নি');
        $this->assertSame(0, bccomp($ledger->balance((int) $customer->id), '50', 4), '⛔ নিশ্চিত বিলে পয়েন্ট একবার (50) জমেনি');
        $this->assertSame(1, PromotionApplication::query()->where('source_id', $draft->id)->where('promotion_id', $offer->id)->whereNull('reversed_at')->count(),
            '⛔ তুলে আনা বিলে অফার দুবার বসল');
    }

    /**
     * ⓘ মালিক কাউন্টারেই সই দেন (`approver_*`) — অফারের ছাড়েও সই লাগে, মালিক ৫ অক্টোবর ২০২৬।
     *
     * @param  list<int>  $offers
     * @return array<string, mixed>
     */
    private function form(array $offers, string $paid, string $key, ?string $coupon = null): array
    {
        $line = ['product_id' => $this->product->id, 'qty' => '3', 'rate' => '150', 'offers' => $offers];

        if ($coupon !== null) {
            $line['coupon'] = $coupon;
        }

        return [
            'warehouse_id' => $this->warehouse->id,
            'paid' => $paid,
            'idempotency_key' => $key,
            'lines' => [$line],
            'approver_email' => $this->owner->email,
            'approver_password' => 'password',
        ];
    }

    /** 10% ছাড়ের কুপন-অফার, এক পিস থেকে — কোডটা `max` বার */
    private function coupon(string $code, int $max): void
    {
        $offer = $this->offer('1', PromotionType::COUPON, 'PROM-POS-CPN');

        app(CouponDesk::class)->issue($offer, 1, $code, ['max_uses' => $max]);
    }

    private function offer(string $fromQty, PromotionType $type = PromotionType::QUANTITY_SLAB, string $code = 'PROM-POS-0001', BenefitKind $kind = BenefitKind::PERCENT, string $amount = '10'): Promotion
    {
        $offer = new Promotion([
            'name_en' => 'Counter offer',
            'name_bn' => 'কাউন্টারের অফার',
            'starts_on' => Carbon::today()->subDay(),
            'ends_on' => Carbon::today()->addWeek(),
            'priority' => 0,
        ]);
        $offer->code = $code;
        $offer->type = $type;
        $offer->status = PromotionStatus::ACTIVE;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();

        $condition = PromotionCondition::query()->create([
            'promotion_id' => $offer->id,
            'kind' => ConditionKind::QUANTITY,
            'value_from' => $fromQty,
            'value_to' => null,
            'step_order' => 0,
        ]);

        PromotionBenefit::query()->create([
            'promotion_id' => $offer->id,
            'promotion_condition_id' => $condition->id,
            'kind' => $kind,
            'amount' => $amount,
        ]);

        return $offer->fresh();
    }
}
