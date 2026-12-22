<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\SignsASupplierBank;
use Tests\TestCase;

/**
 * সরাসরি ক্রয় চালান — এক পর্দায় মাল, দাম আর টাকা।
 *
 * পর্দাটা খোলে কিনা তা যথেষ্ট নয়। এখানে যাচাই হয় তার পরেরটুকু: মাল
 * সত্যিই গুদামে ঢোকে কিনা, দায় সরবরাহকারীর নামে বসে কিনা, বিক্রয়মূল্য
 * পণ্যের গায়ে পৌঁছায় কিনা, আর টাকা দিলে সেটা খতিয়ানে যায় কিনা।
 */
class DirectPurchaseTest extends TestCase
{
    use SignsASupplierBank;
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Supplier $supplier;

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

        app(StandardChart::class)->install();

        $this->supplier = Supplier::query()->firstOrFail();
        // ⓘ ব্যাংকে পরিশোধ কেবল সই-পাওয়া ব্যাংক তথ্যে ([[AVoucherPaysOnlyASignedSupplierBankTest]])
        $this->supplierBankIsSigned($this->supplier);
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();
    }

    private function moneyAccount(): Account
    {
        return Account::query()->firstOrCreate(
            ['code' => '1102-01'],
            [
                'company_id' => $this->company->id,
                'parent_id' => Account::query()->where('code', StandardChart::BANK)->value('id'),
                'name_en' => 'Bank CD',
                'name_bn' => 'ব্যাংক চলতি',
                'type' => Account::ASSET,
                'nature' => Account::DEBIT,
                'is_group' => false,
                'money_kind' => Account::BANK,
            ],
        );
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'MEG-'.fake()->unique()->numberBetween(1000, 9999),
            'lines' => [[
                'product_id' => $this->product->id,
                'qty' => '100',
                'rate' => '60',
                'sales_price' => '90',
            ]],
            ...$overrides,
        ];
    }

    public function test_the_screen_opens(): void
    {
        /*
         * ⚠️ চূড়ান্ত বোতামের নাম বদলেছে — ৫ সেপ্টেম্বর ২০২৬।
         *
         * মালিকের স্ক্রিনশটে ওটা `Receive goods · ৳x`, আর অঙ্কটা
         * বোতামেই। ⓘ পুরনো `confirm_direct` চাবিটা আর কোথাও ব্যবহার
         * হয় না, কিন্তু ভাষার ফাইলে রেখে দেওয়া আছে — মুছে দিলে দুই
         * ভাষায় শব্দটা আবার লিখতে হত যদি কোনোদিন ফেরে।
         *
         * ⛔ `assertSee($text, false)` নয় — এস্কেপসহ। ডেমোর ব্যবহারকারীর
         * ভাষা বাংলা, আর বাংলা বার্তার কয়েকটায় উদ্ধৃতি চিহ্ন আছে যা
         * Blade `&quot;` করে ছাপে; কাঁচা তুলনা তখন কখনো মিলত না।
         */
        $this->get(route('purchase.direct.create'))
            ->assertOk()
            ->assertSee($this->supplier->name())
            ->assertSee(__('purchase::action.receive_goods'));
    }

    /**
     * পর্দার লাইনগুলো সত্যিই ফর্মের সাথে যায়।
     *
     * ── কেন এটা আলাদা করে দরকার ─────────────────────────────────────
     * নিচের টেস্টগুলো `lines[0][product_id]` সরাসরি POST করে —
     * অর্থাৎ **ব্রাউজারকে পুরো পাশ কাটিয়ে**। ফলে ঘরগুলো আদৌ ওই নামে
     * তৈরি হচ্ছে কি না, সেটা একটাও টেস্ট দেখত না।
     *
     * হয়নি: ঘরগুলো লেখা ছিল `::name="..."`। Blade কেবল কম্পোনেন্ট
     * ট্যাগে `::` খুলে দেয়, সাধারণ `<input>`-এ নয় — তাই অ্যাট্রিবিউটটা
     * হুবহু `::name` হয়ে ব্রাউজারে যেত আর Alpine সেটা চিনত না। কোনো
     * ঘরে `name` বসত না, আর name ছাড়া ইনপুট ফর্মের সাথে যায়ই না।
     *
     * পরীক্ষক পণ্য যোগ করতেন, সারিটা পর্দায় দেখতেন, তারপর "Confirm
     * invoice" চাপলে আসত "The lines field is required." — লাইন চোখের
     * সামনে, অথচ ব্যবস্থা বলছে লাইন নেই।
     */
    public function test_the_line_fields_are_actually_bound_to_the_form(): void
    {
        $html = $this->get(route('purchase.direct.create'))->assertOk()->getContent();

        // Alpine-এর বাঁধন, একটাই কোলন দিয়ে।
        // ⓘ জোড়া-লাগানো স্ট্রিং, টেমপ্লেট লিটারাল নয় — CSP-Alpine ব্যাকটিক পড়ে না
        $this->assertStringContainsString(":name=\"'lines[' + (index) + '][product_id]'\"", $html,
            'লাইনের product_id ঘরটার নাম Alpine দিয়ে বাঁধা নেই — ফর্ম পাঠালে কোনো লাইন যাবে না।');
        $this->assertStringContainsString(":name=\"'lines[' + (index) + '][qty]'\"", $html,
            'পরিমাণের ঘরটার নাম বাঁধা নেই।');

        // আর দুই কোলনের একটাও যেন সাধারণ ইনপুটে না থাকে।
        $this->assertStringNotContainsString('::name=', $html,
            'রেন্ডার করা HTML-এ `::name` রয়ে গেছে — Alpine ওটা উপেক্ষা করবে।');
    }

    /**
     * পণ্যের শেষ ক্রয়দর ও মজুদ সত্যিই পর্দায় পৌঁছায়।
     *
     * ── কেন এটা markup/margin-এর সাথে জড়িত ──────────────────────────
     * পরীক্ষক দুইটা অভিযোগ করেছিলেন, আর ওরা আসলে একটাই শিকল:
     *
     *   "In stock ও Last rate টাইল সবসময় শূন্য দেখায়"
     *   "markup/margin ঘরগুলো নতুন করে হিসাব করে না"
     *
     * দ্বিতীয়টা প্রথমটার ফল। পণ্য বাছলে `entry.rate` বসে
     * `product.last_rate` থেকে; ওটা শূন্য হলে দর শূন্য থাকে, আর শূন্য
     * দরের উপর markup-এর কোনো অর্থ নেই — `reprice` তখন ইচ্ছাকৃতভাবেই
     * কিছু ফেরত দেয় না (pricing.test.js-এ পিন করা)। পর্দায় সেটা
     * দেখায় "কিছুই হচ্ছে না" বলে।
     *
     * তাই পরীক্ষাটা অঙ্কের নয়, **সরবরাহের**: সংখ্যাগুলো ব্রাউজারে
     * পৌঁছাচ্ছে কি না।
     */
    public function test_the_last_rate_and_stock_reach_the_screen(): void
    {
        $this->product->forceFill([
            'purchase_price' => '125.5000',
            'sale_price' => '180.0000',
        ])->save();

        $html = $this->get(route('purchase.direct.create'))->assertOk()->getContent();

        /*
         * উদ্ধৃতিচিহ্ন ধরে খোঁজা হয় না, ইচ্ছাকৃতভাবে।
         *
         * তালিকাটা `x-data="..."` অ্যাট্রিবিউটের ভেতরে বসে, আর
         * `Js::from` সেখানে নিরাপদে বসানোর জন্য উদ্ধৃতিগুলো
         * `"`-তে বদলে দেয়। `"last_rate":` খুঁজলে পরীক্ষাটা তাই
         * **এস্কেপিং মাপত, সরবরাহ নয়** — আর Laravel একদিন এস্কেপিংয়ের
         * ধরন বদলালে পরীক্ষাটা ভাঙত অথচ কিছুই ভাঙেনি।
         *
         * প্রশ্নটা সরল: চাবিটা আর সংখ্যাটা পাতায় পৌঁছেছে কি না।
         */
        foreach (['last_rate', '125.5', 'sales_price', '180', 'on_hand'] as $needle) {
            $this->assertStringContainsString($needle, $html,
                "'{$needle}' পর্দায় পৌঁছায়নি — দর বা মজুদ ছাড়া markup ও margin-এর "
                .'অঙ্ক শুরুই হতে পারে না, আর টাইলগুলো শূন্য দেখায়।');
        }
    }

    /**
     * তিনটা ঘরের অঙ্কটা যে ফাংশনটা করে, সেটা পাতায় সত্যিই আছে।
     *
     * `window.abos.reprice` না থাকলে `priced()` প্রতিবার ব্যতিক্রম
     * ছুড়ত, আর Alpine-এর ভেতরে ছোড়া ব্যতিক্রম নীরবে থেমে যায় — ঘরগুলো
     * তখন ঠিক ওভাবেই আচরণ করত যেভাবে পরীক্ষক দেখেছেন: কিছুই হয় না,
     * কোথাও কোনো বার্তা নেই।
     */
    public function test_the_pricing_helper_is_loaded_on_the_page(): void
    {
        /*
         * ⛔ ডাকটা এখন ব্লেডে নয়, মডিউলে — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ পরীক্ষাটা লেখা হয়েছিল যখন যুক্তিটা পাতার ভিতরে `<script>`-এ ছিল,
         * তাই সে HTML-এ লেখাটা খুঁজত। ⓘ CSP-এর কাজে যুক্তি `resources/js`-এ
         * গেছে, তাই লেখাটা এখন বান্ডিলে — কোড ঠিকই আছে, পরীক্ষাটাই
         * পুরনো দুনিয়া মাপছিল।
         *
         * ⭐ উদ্দেশ্য বদলায়নি: ফাংশনটা পাওয়া যায় কি না। তাই দুই মাথাই
         * দেখা হয়: কাউন্টারের মডিউল তাকে ডাকে, আর `app.js` তাকে ব্রাউজারে
         * প্রকাশ করে। ⛔ একটা হারালে `priced()` প্রতিবার ব্যতিক্রম ছুঁড়ত, আর
         * Alpine-এর ভিতরে ছোড়া ব্যতিক্রম নীরবে থেমে যায়।
         */
        $this->get(route('purchase.direct.create'))->assertOk();

        $module = resource_path('js/counter/direct-purchase.js');

        $this->assertStringContainsString('window.abos.reprice', (string) file_get_contents($module),
            'দর নির্ধারণের ফাংশনটা কাউন্টারের মডিউল থেকে ডাকা হচ্ছে না।');

        $bundle = resource_path('js/app.js');

        // ⓘ বস্তুতে এখন পাইকারির দামও (`wreprice`) — দাবি একই: `reprice` ব্রাউজারের `window.abos`-এ আছে
        $this->assertMatchesRegularExpression('/window\.abos = \{[^}]*\breprice\b[^}]*\}/', (string) file_get_contents($bundle),
            'reprice ব্রাউজারে প্রকাশ করা নেই — পর্দা ডাকলে undefined পাবে।');
    }

    public function test_one_screen_brings_the_goods_in_and_the_liability_on_the_books(): void
    {
        /*
         * ⚠️ `availableQty` নয়, `on_hand` — Stock Placement আসার পর
         * (৫ সেপ্টেম্বর ২০২৬) ক্রয়ের মাল আর সরাসরি তাকে ওঠে না, কেউ
         * বুঝে নেওয়ার আগে অপেক্ষার ঘরে বসে।
         *
         * ⭐ এই পরীক্ষাটার দাবি *"মাল গুদামে ঢুকেছে"*, *"মাল বেচা যায়"*
         * নয় — তাই এখানে `place()` ডাকা হয়নি। ডাকলে সবুজ হত, কিন্তু
         * তখন সে আর আসার কথাটা মাপত না।
         */
        $before = app(StockService::class)->statesFor($this->product, $this->warehouse)['on_hand'];

        $this->post(route('purchase.direct.store'), $this->payload())->assertRedirect();

        $bill = PurchaseBill::query()->latest('id')->firstOrFail();

        // বিলটা খসড়া থাকে না — মাল তো নেমেই গেছে
        $this->assertSame(DocumentStatus::CONFIRMED, $bill->status);

        // মাল গুদামে
        $after = app(StockService::class)->statesFor($this->product, $this->warehouse)['on_hand'];
        $this->assertSame(0, bccomp(bcsub($after, $before, 4), '100', 4));

        // দায় সরবরাহকারীর নামে — বিলের নিজের দাখিলাগুলো থেকেই গোনা
        $posted = LedgerEntry::query()
            ->where('source_type', PurchaseBill::drillSourceType())
            ->where('source_id', $bill->id)
            ->get();

        $this->assertTrue($posted->isNotEmpty(), 'The bill never reached the ledger.');
        $this->assertSame(
            0,
            bccomp(
                (string) $posted->sum('debit'),
                (string) $posted->sum('credit'),
                4,
            ),
            'The bill does not balance.',
        );
    }

    /**
     * দাম ঠিক করার কাজটা কোথাও গিয়ে পৌঁছায়।
     *
     * বিলের সারিতে দামটা ইতিহাস; বিক্রয়ের পর্দা পড়ে পণ্যের গায়ের দাম।
     * দ্বিতীয়টা না বসালে পুরো দর নির্ধারণটাই বৃথা যেত।
     */
    public function test_the_sales_price_lands_on_the_product(): void
    {
        $this->post(route('purchase.direct.store'), $this->payload())->assertRedirect();

        $product = $this->product->fresh();

        $this->assertSame(0, bccomp((string) $product->sale_price, '90', 4));
        $this->assertSame(0, bccomp((string) $product->purchase_price, '60', 4));
    }

    public function test_money_paid_on_the_spot_becomes_a_confirmed_payment(): void
    {
        /*
         * ⓘ পর্দা `deposits[]` পাঠায়, আর পুরনো `paid_now` ঘরটাও চলে।
         *
         * ⛔ কিন্তু পুরনো ঘরে **লেনদেন নম্বরের জায়গা নেই**, আর ব্যাংক
         * থেকে টাকা গেলে সেটা বাধ্যতামূলক — ওটা ছাড়া পরে ব্যাংকের সাথে
         * মেলানো যায় না। ⚠️ তাই পরীক্ষাটা নীরবে প্রত্যাখ্যাত হয়ে যেত, আর
         * `assertRedirect()` তাতেও সবুজ থাকত — ফিরে যাওয়াটাও একটা
         * redirect। ⓘ `assertSessionHasNoErrors()` যোগ করার পরই কারণটা দেখা গেল।
         */
        $this->post(route('purchase.direct.store'), $this->payload([
            'deposits' => [[
                'amount' => '2000',
                // ⛔ চেক নয় — চেকে টাকা যায় "ইস্যু করা চেক" খাতে, ব্যাংক থেকে নয়
                'payment_method_id' => PaymentMethod::query()->where('kind', 'bank')->value('id'),
                'account_id' => $this->moneyAccount()->id,
                'reference' => 'TRF-2000',
            ]],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        /*
         * ⛔ কাউন্টারের পরিশোধ এখন **ভাউচার** — মালিকের সিদ্ধান্ত, ২০ সেপ্টেম্বর
         * ২০২৬: *"বিক্রয় counter-এর নিয়মেই করো।"*
         *
         * ⚠️ পরীক্ষাটা ক্রয়ের নিজের "পরিশোধ" কাগজ খুঁজত, যেটা ঐ দিন থেকে এই
         * পথে আর তৈরি হয় না — তাই লাল, আর কোড নির্দোষ।
         *
         * ⭐ দাবিটা বদলায়নি, কেবল কাগজটার নাম।
         */
        /*
         * ⚠️ ভাউচারটা **এই বিলের সাথে বাঁধা** ধরেই খোঁজা হয়। ⓘ `latest()`
         * দিয়ে খুঁজলে অন্য পরিশোধের ভাউচার (যেমন গাড়িভাড়া) ধরা পড়তে পারে,
         * আর তখন দাবিটা ভুল কাগজ মাপত।
         */
        $bill = PurchaseBill::query()->latest('id')->firstOrFail();

        $voucher = Voucher::query()
            ->where('type', Voucher::PAYMENT)
            ->where('against_type', PurchaseBill::drillSourceType())
            ->where('against_id', $bill->id)
            ->firstOrFail();

        $this->assertSame(DocumentStatus::CONFIRMED, $voucher->status);
        $this->assertEqualsWithDelta(2000.0, (float) $voucher->amount, 0.0001, 'ভাউচারের অঙ্ক');

        // টাকাটা যে খাত থেকে গেছে বলা হয়েছিল, সেখান থেকেই গেছে
        $credited = LedgerEntry::query()
            // ⓘ প্রতিটা ভাউচার-ধরনের নিজের source_type; drillSourceType() নয়
            ->where('source_type', Voucher::SOURCE_TYPES[Voucher::PAYMENT])
            ->where('source_id', $voucher->id)
            ->where('account_id', $this->moneyAccount()->id)
            ->sum('credit');

        $this->assertEqualsWithDelta(2000.0, (float) $credited, 0.0001, 'খাত থেকে যাওয়া টাকা');
    }

    public function test_paying_without_saying_where_from_is_refused(): void
    {
        $this->post(route('purchase.direct.store'), $this->payload(['paid_now' => '500']))
            ->assertSessionHasErrors('paid_from_account_id');

        $this->assertSame(0, PurchaseBill::query()->count());
    }

    public function test_nothing_is_bought_without_a_line(): void
    {
        $this->post(route('purchase.direct.store'), $this->payload(['lines' => []]))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, PurchaseBill::query()->count());
    }

    public function test_a_bill_with_no_price_decision_leaves_the_product_alone(): void
    {
        $was = (string) $this->product->sale_price;

        $this->post(route('purchase.direct.store'), $this->payload([
            'lines' => [[
                'product_id' => $this->product->id,
                'qty' => '10',
                'rate' => '65',
            ]],
        ]))->assertRedirect();

        // বিক্রয়মূল্য না দিলে পুরনোটাই থাকে — ফাঁকা ঘর কোনো সিদ্ধান্ত নয়
        $this->assertSame(0, bccomp((string) $this->product->fresh()->sale_price, $was, 4));
    }

    public function test_someone_who_cannot_bill_cannot_buy_directly(): void
    {
        $clerk = User::factory()->create();
        $clerk->companies()->attach($this->company, ['is_active' => true]);
        $clerk->forceFill(['current_company_id' => $this->company->id])->save();
        $clerk->givePermissionTo(Permission::findOrCreate('purchase.bill.view', 'web'));

        $this->actingAs($clerk)->get(route('purchase.direct.create'))->assertForbidden();
        $this->actingAs($clerk)->post(route('purchase.direct.store'), $this->payload())->assertForbidden();
    }
}
