<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Collection;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Sales\OpensTheCounter;
use Tests\TestCase;

/**
 * কাউন্টার (POS)।
 *
 * ── এখানে যা প্রমাণ করা দরকার ─────────────────────────────────────────
 * POS দ্রুত, কিন্তু আলাদা কোনো হিসাব নয়। তাই সবচেয়ে জরুরি পরীক্ষাটা এই:
 * কাউন্টারের বিক্রিতেও ঠিক সেই দাখিলাগুলো বসে যেগুলো সাধারণ বিলে বসে —
 * আয়, পাওনা, বিক্রীত পণ্যের ব্যয়, আর স্টক।
 *
 * আলাদা পথ হলে অমিলটা ধরা পড়ত মাস শেষে, যখন কেউ বলত "দোকানে যা বেচলাম,
 * খাতায় তার চেয়ে কম"।
 */
class PosTest extends TestCase
{
    use OpensTheCounter;
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->user = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs($this->user);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        /*
         * কাউন্টারের পর্দা ডিফল্ট বন্ধ — পরিবেশকের জিনিস নয় (Sales
         * module.php)। তাই পরীক্ষা করার আগে চালু করে নিতে হয়।
         *
         * আগে লাগত না, কারণ সুইচটা দেখা হত কেবল মেনু বানানোর সময়;
         * রুটটা খোলাই থাকত। অর্থাৎ এই পরীক্ষাগুলো এতদিন **বন্ধ থাকা**
         * পর্দা পরীক্ষা করে পাশ করছিল — ঠিক সেই ফাঁকটাই
         * `RefuseSwitchedOffScreens` বন্ধ করেছে।
         */
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    private function pos(): PosService
    {
        return app(PosService::class);
    }

    /**
     * নগদ কোথায় বসে — প্রধান নগদ কাউন্টারের খাতে, "হাতে নগদ" মাথায় নয়।
     *
     * ── এই পরীক্ষাগুলো আগে মাথাটাই দেখত ─────────────────────────────
     * ১১০১ একটা গ্রুপ, আর গ্রুপে বসানো সারি কোনো ব্যালেন্সে দেখায় না
     * (`Account::balanceOn()` গ্রুপের নিজের সারি গোনে না)। আদায় ঠিক
     * ওখানেই টাকা বসাত, আর এই পরীক্ষাগুলো সেটাকেই সঠিক বলে ধরে রাখত।
     *
     * এখন টাকা যায় প্রধান কাউন্টারে — কারও হেফাজতে, আর দিনশেষের
     * গণনায় মেলে।
     */
    private function cashTillAccount(): Account
    {
        return app(CashTillService::class)
            ->ensurePrimaryTill()->account;
    }

    private function balanceOfAccount(Account $account): string
    {
        return LedgerEntry::query()->where('account_id', $account->id)->get()->reduce(
            fn (string $sum, LedgerEntry $e) => bcadd($sum, bcsub((string) $e->debit, (string) $e->credit, 4), 4),
            '0',
        );
    }

    private function balanceOf(string $code): string
    {
        $account = Account::query()->where('code', $code)->firstOrFail();

        return LedgerEntry::query()->where('account_id', $account->id)->get()->reduce(
            fn (string $sum, LedgerEntry $e) => bcadd($sum, bcsub((string) $e->debit, (string) $e->credit, 4), 4),
            '0',
        );
    }

    /**
     * @param  list<array<string, mixed>>|null  $lines
     * @return array{invoice: SalesInvoice, change: string}
     */
    private function sell(string $qty = '2', string $rate = '100', ?string $paid = null, ?array $lines = null, ?Customer $customer = null): array
    {
        return $this->pos()->checkout(
            [
                'warehouse_id' => $this->warehouse->id,
                'paid' => $paid ?? bcmul($qty, $rate, 2),
                ...($customer === null ? [] : ['customer_id' => $customer->id]),
            ],
            $lines ?? [['product_id' => $this->product->id, 'qty' => $qty, 'rate' => $rate]],
        );
    }

    // ── একই হিসাব, শুধু দ্রুত ───────────────────────────────────────────

    /**
     * কাউন্টারের বিক্রিতেও পুরো দাখিলা বসে।
     *
     * এই একটাই পরীক্ষা POS-এর মূল দাবিটা ধরে: এটা সমান্তরাল কোনো পথ নয়।
     */
    public function test_a_counter_sale_posts_the_same_entries_as_any_invoice(): void
    {
        $stock = app(StockService::class);
        $floorBefore = $stock->floorQty($this->product, $this->warehouse);

        $result = $this->sell('2', '100');

        $invoice = $result['invoice'];

        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status);

        // আয় ও পাওনা
        $this->assertSame(0, bccomp($this->balanceOf(StandardChart::SALES), '-200', 4));

        // টাকা এসে গেছে, তাই পাওনা শূন্যে ফিরেছে
        $this->assertSame(0, bccomp($this->balanceOf(StandardChart::RECEIVABLE), '0', 4));
        $this->assertSame(0, bccomp($this->balanceOfAccount($this->cashTillAccount()), '200', 4));

        // বিক্রীত পণ্যের ব্যয় — সাধারণ বিলের মতোই
        $cost = bcmul('2', (string) $this->product->purchase_price, 4);
        $this->assertSame(0, bccomp($this->balanceOf(StandardChart::COST_OF_GOODS_SOLD), $cost, 4));

        // স্টক নেমেছে
        $this->assertSame(0, bccomp(
            $stock->floorQty($this->product, $this->warehouse),
            bcsub($floorBefore, '2', 4),
            4,
        ));
    }

    /**
     * বিল ও রসিদ ভাউচার দুইটাই তৈরি হয়, আর দুইটাই পাকা — আদায় (COL-…) আর নয়।
     *
     * ⓘ মালিক, ২০ নভেম্বর ২০২৬ ("ok"): কাউন্টারের টাকাও রসিদ, উৎস "কাউন্টার"।
     */
    public function test_both_an_invoice_and_a_receipt_voucher_are_created(): void
    {
        $collectionsBefore = Collection::query()->count();

        $this->sell('1', '500');

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->latest('id')->firstOrFail();

        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status);
        $this->assertSame(DocumentStatus::CONFIRMED, $receipt->status);
        $this->assertSame(Voucher::ORIGIN_COUNTER, $receipt->origin);
        $this->assertSame((int) $invoice->id, (int) $receipt->against_id);
        $this->assertSame($collectionsBefore, Collection::query()->count(), 'কাউন্টার আর আদায় লেখে না।');
        $this->assertSame(0, bccomp($invoice->dueAmount(), '0', 4));
    }

    // ── নগদ গ্রাহক ──────────────────────────────────────────────────────

    /**
     * গ্রাহক না বাছলে সেটিংসের নগদ গ্রাহক বসে।
     *
     * কাউন্টারে নাম জিজ্ঞেস করার সময় নেই — লাইন দাঁড়িয়ে থাকে।
     */
    public function test_a_sale_with_no_customer_goes_to_the_walk_in_customer(): void
    {
        $walkinId = (int) app(SettingsService::class)->get('sales.walkin_customer_id');

        $this->assertGreaterThan(0, $walkinId, 'ডেমোতে নগদ গ্রাহক বসানো থাকতে হবে');

        $result = $this->sell();

        $this->assertSame($walkinId, (int) $result['invoice']->customer_id);
    }

    /** নাম দিতে চাইলে সেই গ্রাহকের নামেই বসে। */
    public function test_a_named_customer_is_used_when_chosen(): void
    {
        $customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();

        $result = $this->pos()->checkout(
            ['customer_id' => $customer->id, 'warehouse_id' => $this->warehouse->id, 'paid' => '200'],
            [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '100']],
        );

        $this->assertSame($customer->id, (int) $result['invoice']->customer_id);
    }

    /**
     * নগদ গ্রাহক বসানো না থাকলে থেমে যাওয়া হয়।
     *
     * চুপচাপ প্রথম গ্রাহককে ধরে নিলে দিনের সব নগদ বিক্রি কোনো একজন
     * অচেনা মানুষের খাতায় জমা হত — আর তিনি একদিন বকেয়ার তালিকায় উঠতেন।
     */
    /**
     * ⭐ নগদ গ্রাহক বসানো না থাকলে দোকানের নিজের "Walk-in customer" — অচেনা প্রথম গ্রাহক কখনো নয়; সেটিংও বসে যায়
     *   (মালিক, ২১ ডিসেম্বর ২০২৬ রাত: MGC-র প্রথম বিলই থেমে গেল)। ⓘ নাম বলে বাছা গ্রাহক না পেলে আগের মতোই থামে।
     */
    public function test_with_no_walk_in_customer_set_the_counter_makes_its_own(): void
    {
        app(SettingsService::class)->set('sales.walkin_customer_id', 0);

        $result = $this->sell();
        $customer = $result['invoice']->customer()->firstOrFail();

        $this->assertTrue(in_array($customer->name_en, [\App\Modules\Sales\Demo\WalkInCustomer::NAME_EN, 'Walk-in', 'Cash Customer'], true)
            || $customer->name_bn === \App\Modules\Sales\Demo\WalkInCustomer::NAME_BN, '⛔ বিল অচেনা গ্রাহকের নামে: '.$customer->name_en);
        $this->assertSame((int) $customer->id, (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0), '⛔ নগদ গ্রাহক সেটিংয়ে বসেনি।');
    }

    public function test_a_chosen_customer_that_is_not_there_still_stops(): void
    {
        $this->expectException(ValidationException::class);

        $this->pos()->checkout(['warehouse_id' => $this->warehouse->id, 'paid' => '200', 'customer_id' => 99999999],
            [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '200']]);
    }

    // ── টাকা ও ফেরত ─────────────────────────────────────────────────────

    /**
     * বেশি টাকা দিলে ফেরতটা হিসাব করে বলা হয়, কিন্তু খাতায় বসে না।
     *
     * ফেরতটা আদায়ে বসালে গ্রাহকের নামে এমন জমা দেখাত যা তিনি রাখেননি,
     * আর ক্যাশ টিলে টাকাটা দুইবার গোনা হত।
     */
    public function test_change_is_worked_out_but_never_posted(): void
    {
        $result = $this->sell('2', '100', '500');

        $this->assertSame(0, bccomp($result['change'], '300', 4));

        // জমা হয়েছে কেবল বিলের সমান
        $this->assertSame(0, bccomp($this->balanceOfAccount($this->cashTillAccount()), '200', 4));
    }

    /**
     * আংশিক টাকা দিলে বাকিটা গ্রাহকের নামে পাওনা থেকে যায়।
     *
     * কাউন্টারেও অর্ধেক নগদ, অর্ধেক বাকি হয় — বিশেষ করে চেনা দোকানদারের
     * বেলায়। ওটা আটকে দিলে বিক্রিটাই কাগজের বাইরে চলে যেত।
     */
    public function test_a_part_payment_leaves_the_rest_outstanding(): void
    {
        $result = $this->sell('2', '100', '50', customer: $this->dealerWithRoom());

        $this->assertSame(0, bccomp($result['change'], '0', 4));
        $this->assertSame(0, bccomp($result['invoice']->fresh()->dueAmount(), '150', 4));
        $this->assertSame(0, bccomp($this->balanceOf(StandardChart::RECEIVABLE), '150', 4));
    }

    /** কিছুই না দিলে পুরোটাই বাকি — আদায় বা রসিদ কিছুই বসে না। */
    public function test_paying_nothing_creates_no_collection(): void
    {
        $before = Collection::query()->count();
        $receipts = Voucher::query()->where('type', Voucher::RECEIPT)->count();

        $result = $this->sell('2', '100', '0', customer: $this->dealerWithRoom());

        $this->assertSame($before, Collection::query()->count());
        $this->assertSame($receipts, Voucher::query()->where('type', Voucher::RECEIPT)->count());
        $this->assertSame(0, bccomp($result['invoice']->fresh()->dueAmount(), '200', 4));
    }

    /**
     * ⛔ নগদ গ্রাহকের সীমা ০ — বাকি নেই, আর কিছুই লেখা হয় না; পুরো টাকায় বিক্রি চলে।
     *
     * ⓘ মালিক, ১ অক্টোবর ২০২৬: সীমা না থাকলে বাকি নেই; সীমা পরম। আগে উপরের দুই দাবি নগদ গ্রাহককেই
     * বাকিতে বেচত — নিয়মটা আসার পর থেকে ওরা লাল ছিল (fe, ১১ অক্টোবর ২০২৬)। এখন বাকি চেনা ডিলারের নামে,
     * আর নগদ গ্রাহকের দেয়ালটা এখানে মাপা।
     */
    public function test_the_walk_in_customer_gets_no_credit_but_a_paid_sale_goes_through(): void
    {
        $receivable = $this->balanceOf(StandardChart::RECEIVABLE);
        $confirmed = SalesInvoice::query()->where('status', DocumentStatus::CONFIRMED)->count();

        try {
            $this->sell('2', '100', '50');
            $this->fail('⛔ নগদ গ্রাহকের সীমা ০, অথচ ১৫০ টাকা বাকিতে বিক্রি হয়ে গেল।');
        } catch (ValidationException) {
        }
        // ⓘ খসড়াটা নিজের লেনদেনে আগেই বসে (ছাড়ের পাহারার নকশা, [[PosService::checkout()]]) — মাপা হয় নিশ্চিত বিল আর খাতা
        $this->assertSame([$confirmed, 0], [
            SalesInvoice::query()->where('status', DocumentStatus::CONFIRMED)->count(),
            bccomp($this->balanceOf(StandardChart::RECEIVABLE), $receivable, 4),
        ], '⛔ বাকি আটকাল, কিন্তু বিল নিশ্চিত হলো বা পাওনা নড়ল।');

        $result = $this->sell('2', '100', '200');
        $this->assertSame(0, bccomp($result['invoice']->fresh()->dueAmount(), '0', 4), '⛔ পুরো টাকায় নগদ বিক্রিও আটকাল।');
    }

    /** বাকির জায়গা আছে এমন চেনা ডিলার — সীমা ১,০০০ */
    private function dealerWithRoom(): Customer
    {
        $dealer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        $dealer->forceFill(['credit_limit' => '1000'])->save();

        return $dealer->fresh();
    }

    public function test_an_empty_basket_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        $this->pos()->checkout(['paid' => '0'], []);
    }

    // ── স্টকের নিয়ম POS-এও খাটে ─────────────────────────────────────────

    /**
     * তাকে যা নেই তা কাউন্টারেও বেচা যায় না।
     *
     * POS আলাদা পথ হলে এই নিয়মটা এখানে থাকত না, আর দিনের শেষে স্টক
     * ঋণাত্মক হয়ে যেত।
     */
    public function test_stock_that_is_not_there_cannot_be_sold_at_the_counter(): void
    {
        $available = app(StockService::class)->availableQty($this->product, $this->warehouse);

        $this->expectException(ValidationException::class);

        $this->sell(bcadd($available, '1', 4), '100');
    }

    // ── পর্দা ও অনুমতি ──────────────────────────────────────────────────

    public function test_the_counter_screen_opens_with_the_catalogue(): void
    {
        // ⭐ এক কাউন্টার (মালিক, ২৪ ডিসেম্বর ২০২৬) — তালিকাটা এখন নতুন কাউন্টার থেকে, খোলা শিফটে
        $response = $this->actingAs($this->user)->counterPage()->assertOk();

        $products = $response->viewData('products');

        $this->assertNotEmpty($products);

        // প্রতিটা পণ্যের সাথে বিক্রয়যোগ্য সংখ্যা — নেই এমন মাল বেচার
        // আগেই যাতে চোখে পড়ে
        $this->assertObjectHasProperty('available', $products->first());
    }

    /**
     * ⛔ পাইকারি দাম কেবল নামের গ্রাহকে — হাঁটা খদ্দেরে নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬; [[PosController::assertWholesaleHasACustomer()]])।
     */
    public function test_a_wholesale_bill_needs_a_named_customer(): void
    {
        $before = SalesInvoice::query()->count();

        $this->actingAs($this->user)->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id, 'paid' => '300', 'wholesale' => '1',
            'lines' => [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '150']],
        ])->assertSessionHasErrors('customer_id');
        $this->assertSame($before, SalesInvoice::query()->count(), '⛔ a walk-in got a wholesale bill');

        $named = \App\Modules\Customer\Models\Customer::query()
            ->whereKeyNot((int) app(\App\Core\Services\SettingsService::class)->get('sales.walkin_customer_id', 0))->firstOrFail();
        $this->actingAs($this->user)->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id, 'paid' => '300', 'wholesale' => '1', 'customer_id' => $named->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '150']],
        ])->assertSessionDoesntHaveErrors('customer_id');
    }

    public function test_checking_out_through_the_screen_ends_at_the_receipt(): void
    {
        $response = $this->actingAs($this->user)->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '300',
            'lines' => [
                ['product_id' => $this->product->id, 'qty' => '2', 'rate' => '150'],
            ],
        ]);

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();

        // ⭐ ৮০mm রসিদ নতুন ট্যাবে, POS খালি হয়ে পরের ক্রেতার জন্য (মালিক, ২৩ নভেম্বর ২০২৬)
        $response->assertRedirect(route('sales.pos.index', ['counter' => 1]))
            ->assertSessionHas('print_url', route('sales.print.invoice', [
                'invoice' => $invoice->id,
                'paper' => '80mm',
            ]));
    }

    public function test_the_barcode_lookup_finds_a_product(): void
    {
        $product = Product::query()->whereNotNull('barcode')->firstOrFail();

        $this->actingAs($this->user)
            ->getJson(route('sales.pos.lookup', ['code' => $product->barcode]))
            ->assertOk()
            ->assertJsonPath('id', $product->id);

        $this->actingAs($this->user)
            ->getJson(route('sales.pos.lookup', ['code' => 'কিছুই-নেই']))
            ->assertNotFound();
    }

    public function test_a_user_without_the_permission_cannot_reach_the_counter(): void
    {
        $stranger = User::factory()->create();
        $stranger->companies()->attach($this->company, ['is_active' => true]);
        $stranger->forceFill(['current_company_id' => $this->company->id])->save();

        $this->actingAs($stranger)->get(route('sales.pos.index'))->assertForbidden();
        // ⛔ কাউন্টারের আসল দরজাতেও (`counter=1`) — অনুমতি ছাড়া কাউন্টার খোলে না, শিফটের পাতাও নয়
        $this->actingAs($stranger)->get(route('sales.pos.index', ['counter' => 1]))->assertForbidden();
        $this->actingAs($stranger)->get(route('sales.pos.open', ['counter' => 1]))->assertForbidden();
    }

    /** এক কোম্পানির কাউন্টারে অন্য কোম্পানির পণ্য আসে না। */
    public function test_the_catalogue_never_crosses_companies(): void
    {
        $other = Company::query()->where('code', 'FMART')->firstOrFail();

        $this->user->switchCompany($other->id);
        CompanyContext::set($other->id, $other->defaultBranch()?->id);

        // সুইচটা কোম্পানিভিত্তিক — এক কোম্পানিতে কাউন্টার চালু করা
        // মানে অন্য কোম্পানিতেও চালু নয়। তাই এখানে আলাদা করে।
        app(SettingsService::class)->set('sales.screen_pos', true);

        $products = $this->actingAs($this->user)
            ->counterPage()
            ->assertOk()
            ->viewData('products');

        $this->assertCount(0, $products);
    }
}
