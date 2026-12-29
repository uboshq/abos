<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\CounterOverride;
use App\Modules\Sales\Services\CounterPins;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ পুরনো কেনা (BB-…) — ক্রেতার ফোন কিনে টাকা ড্রয়ার থেকে (মালিক, ১১ ডিসেম্বর ২০২৬; POS তালিকা ৫; NEXUS-এর একই হিসাব)।
 *
 * ⓘ খাতায় মিলে: ডেবিট মজুদ / ক্রেডিট টিল; ক্রেতার পাওনা শূন্য; টাকা একটা পরিশোধ ভাউচারে, তাই দিনশেষে টিলে ধরা পড়ে।
 * ⛔ সীমার বেশি হলে আরেকজনের PIN; নিজে নিজের অনুমোদন নয়; ভুল PIN-এ কিছুই নড়ে না।
 *
 * ভাঙার উপায়: [[TradeInService::buyBack()]]-এ সীমার শর্ত সরালে "সীমার বেশি" লাল; ভাউচার না কাটলে টিলের পরীক্ষা লাল;
 * `approver === auth()->id()` পাহারা সরালে "নিজে নিজের" লাল।
 */
final class AnOldPhoneBoughtIsPaidFromTheDrawerTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const OLD1 = '350000111122228';

    private Product $phone;

    private Customer $seller;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();

        $this->manager = User::factory()->create(['name' => 'Floor Manager', 'current_company_id' => $company->id]);
        $this->manager->companies()->attach($company->id, ['is_active' => true]);
        // ⛔ অনুমোদক এখন অনুমোদনের চাবিধারী ([[\App\Modules\Sales\Services\CounterOverride]], ২৩ ডিসেম্বর ২০২৬)
        CompanyContext::forCompany((int) $company->id, fn () => $this->manager->givePermissionTo(
            Permission::findOrCreate(CounterOverride::PERMISSION, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([$this->owner, $this->manager] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }
        $this->actingAs($this->owner);

        // ⓘ ড্রয়ারে টাকা — নগদ শূন্যের নিচে নামে না ([[PutsMoneyInTheTill]]), আর পুরনো ফোন কেনার টাকা ড্রয়ার থেকেই যায়
        //   (Mac run exch3, ১২ ডিসেম্বর ২০২৬: খালি ড্রয়ার থেকে ১৫,০০০ বের হচ্ছিল না)
        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        UsedGrade::ensureFor();

        // ⓘ উঁচু গাইড — এই পরীক্ষা গাইডের নয়, তাই কোনো দামে PIN লাগে না ([[TheOldPhonesPriceFollowsItsGuideTest]])
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->create(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId, 'price' => '999999999']);
        }

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->seller = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function data(string $price, array $change = []): array
    {
        return ['customer_id' => $this->seller->id, 'trade_in' => array_merge([
            'product_id' => $this->phone->id,
            'imei' => self::OLD1,
            'grade_id' => UsedGrade::query()->where('code', 'C')->value('id'),
            'price' => $price,
            'nid' => '1990123456789',
            'declared' => true,
            'data_wiped' => true,
            'neir_checked' => true,
        ], $change)];
    }

    private function sum(string $code, string $side, ?callable $where = null): string
    {
        $q = LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id);
        if ($where !== null) {
            $where($q);
        }

        return bcadd((string) ($q->sum($side) ?: '0'), '0', 4);
    }

    private function refused(callable $act, string $field): void
    {
        $vouchers = Voucher::query()->count();

        try {
            $act();
            $this->fail("⛔ {$field}-এ থামার কথা, ফোন কেনা হয়ে গেল।");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), '⛔ ভুল ঘরে থামল: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
        }

        $this->assertSame(0, TradeIn::query()->count(), "⛔ {$field}: থামা কেনার কাগজ রয়ে গেল।");
        $this->assertSame($vouchers, Voucher::query()->count(), "⛔ {$field}: থামা কেনায় ড্রয়ার থেকে টাকা গেল।");
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first(), "⛔ {$field}: থামা কেনার ফোন মজুদে ঢুকল।");
    }

    /**
     * ⛔ আমাদেরই বেচা ফোন, ফেরতের দিনের ভিতরে — বিক্রয় ফেরত, পুরনো কেনা নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
     * ⓘ ভিতরে থামে (কোনো কাগজ, টাকা বা মজুদ নড়ে না); সীমার পরে এলে আগের মতোই পুরনো কেনা।
     */
    public function test_our_own_sale_within_the_return_days_is_a_return_not_a_buy(): void
    {
        $other = Product::query()->whereKeyNot($this->phone->id)->firstOrFail();
        $invoice = app(SalesInvoiceService::class)->confirm(app(SalesInvoiceService::class)->create(
            ['customer_id' => $this->seller->id, 'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'), 'trx_date' => now()->subDays(2)->toDateString()],
            [['product_id' => $other->id, 'qty' => '1', 'rate' => '100']],
        ));
        SerialNumber::query()->create(['company_id' => CompanyContext::id(), 'product_id' => $this->phone->id, 'serial_no' => self::OLD1,
            'status' => SerialNumber::SOLD, 'out_source_type' => SalesInvoice::drillSourceType(), 'out_source_id' => $invoice->id]);
        app(SettingsService::class)->set('sales.buyback_cash_limit', '50000');
        $vouchers = Voucher::query()->count();

        try {
            app(PosService::class)->buyBack($this->data('15000'));
            $this->fail('⛔ দুই দিন আগে আমাদের বেচা ফোন পুরনো কেনা হয়ে গেল — আয় খাতায় থেকে গেল, ফোন বিক্রির দামে মজুদে।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('trade_in.imei', $e->errors());
            $this->assertStringContainsString((string) $invoice->document_no, $e->errors()['trade_in.imei'][0]);
        }
        $this->assertSame(0, TradeIn::query()->count());
        $this->assertSame($vouchers, Voucher::query()->count());

        // ⓘ সীমার পরে — সত্যিই পুরনো ফোন কেনা
        $invoice->forceFill(['trx_date' => now()->subDays(30)->toDateString()])->saveQuietly();
        SerialNumber::query()->numbered(self::OLD1)->update(['status' => SerialNumber::SOLD]);
        $this->assertNotNull(app(PosService::class)->buyBack($this->data('15000')));
    }

    public function test_within_the_limit_the_drawer_pays_and_the_books_say_stock_against_till(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');
        $invBefore = $this->sum(StandardChart::INVENTORY, 'debit');
        $owedBefore = bcsub(
            $this->sum(StandardChart::RECEIVABLE, 'debit', fn ($q) => $q->where('party_type', 'customer')->where('party_id', $this->seller->id)),
            $this->sum(StandardChart::RECEIVABLE, 'credit', fn ($q) => $q->where('party_type', 'customer')->where('party_id', $this->seller->id)), 4);

        $trade = app(PosService::class)->buyBack($this->data('15000'));

        $this->assertStringStartsWith('BB', (string) $trade->document_no);
        $this->assertSame([TradeIn::KIND_BUY_BACK, TradeIn::DONE, null, null], [$trade->kind, $trade->status, $trade->sales_invoice_id, $trade->approved_by]);

        // ⭐ টাকা — একটা পাকা পরিশোধ ভাউচার, ক্রেতার নামে, ড্রয়ার থেকে
        $voucher = Voucher::query()->findOrFail($trade->voucher_id);
        $this->assertSame([Voucher::PAYMENT, 'customer', (int) $this->seller->id], [$voucher->type, $voucher->party_type, (int) $voucher->party_id]);
        $this->assertSame(0, bccomp('15000', (string) $voucher->amount, 4));
        $till = LedgerEntry::query()->where('source_type', Voucher::SOURCE_TYPES[Voucher::PAYMENT])->where('source_id', $voucher->id)->where('credit', '>', 0)->sole();
        $this->assertTrue((bool) Account::query()->find($till->account_id)?->isCash(), '⛔ টাকা ড্রয়ার (নগদ) থেকে যায়নি।');

        // ⭐ খাতা — মজুদ বাড়ল দামে, ক্রেতার পাওনা অপরিবর্তিত
        $this->assertSame(0, bccomp(bcadd($invBefore, '15000', 4), $this->sum(StandardChart::INVENTORY, 'debit'), 4), '⛔ মজুদে দাম বসেনি।');
        $owedAfter = bcsub(
            $this->sum(StandardChart::RECEIVABLE, 'debit', fn ($q) => $q->where('party_type', 'customer')->where('party_id', $this->seller->id)),
            $this->sum(StandardChart::RECEIVABLE, 'credit', fn ($q) => $q->where('party_type', 'customer')->where('party_id', $this->seller->id)), 4);
        $this->assertSame(0, bccomp($owedBefore, $owedAfter, 4), '⛔ পুরনো কেনার পরে ক্রেতার পাওনা বদলে গেল।');

        // ⭐ ফোন — "(পুরনো)" পণ্যে, গ্রেড C, QC বাকি
        $piece = SerialNumber::query()->numbered(self::OLD1)->firstOrFail();
        $this->assertSame([SerialNumber::IN_QC, (int) $trade->serial_number_id], [$piece->status, (int) $piece->id]);
        $this->assertSame((int) $this->phone->id, (int) Product::query()->find($piece->product_id)?->used_twin_of);
        $this->assertTrue(AuditTrail::query()->forRecord(TradeIn::class, (int) $trade->id)->where('action', 'buy_back_taken')->exists());
    }

    /** ⭐ পুরনো পণ্যের বিক্রেতার তালিকা — কতবার, কত টাকার; বাতিল কাগজ টাকায় নয়, NID পুরো নয় (মালিক, ২৯ ডিসেম্বর ২০২৬) */
    public function test_the_seller_list_says_how_often_and_how_much_without_the_whole_nid(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');
        app(SettingsService::class)->flush();
        $this->get(route('sales.used_seller.index'))->assertOk()->assertDontSee('data-used-seller="', false);

        $pos = app(PosService::class);
        $pos->buyBack($this->data('15000'));
        $second = $pos->buyBack($this->data('4000', ['imei' => '350000111122236']));
        $gone = $pos->buyBack($this->data('900', ['imei' => '350000111122244']));
        $gone->forceFill(['status' => TradeIn::CANCELLED])->save();

        $list = $this->get(route('sales.used_seller.index', ['q' => '1990123456789']))->assertOk();
        $list->assertSee('data-used-seller="'.$this->seller->id.'"', false)->assertSee('19,000.00')->assertDontSee('1990123456789</', false);
        $this->get(route('sales.used_seller.index', ['times' => 'once']))->assertOk()->assertDontSee('data-used-seller="'.$this->seller->id.'"', false);

        $page = $this->get(route('sales.used_seller.show', ['seller' => $this->seller->id]))->assertOk();
        $page->assertSee('••••6789')->assertDontSee('1990123456789')->assertSee($second->document_no)->assertSee($gone->document_no);
        $this->assertMatchesRegularExpression('/data-buys>\s*2\s*</', (string) $page->getContent(), '⛔ বাতিল কেনাও গোনা হলো।');

        $never = Customer::query()->whereKeyNot($this->seller->id)->firstOrFail();
        $this->get(route('sales.used_seller.show', ['seller' => $never->id]))->assertNotFound();
    }

    /** ⭐ ধাপ ৪: একই NID বারবার — শুরুতে বন্ধ; চালু হলে সীমায় পৌঁছালে সতর্ক, নাম বা লেখার ধরন বদলালেও (২৯ ডিসেম্বর ২০২৬) */
    public function test_one_nid_selling_too_often_warns_the_counter_and_stops_nothing(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');
        app(SettingsService::class)->flush();
        $pos = app(PosService::class);
        $ask = fn (string $nid) => $this->postJson(route('sales.pos.seller_check'), ['nid' => $nid])->assertOk()->json('warning');

        $pos->buyBack($this->data('1000'));
        $other = Customer::query()->whereKeyNot([$this->seller->id, (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0)])->firstOrFail();
        $second = $pos->buyBack(['customer_id' => $other->id] + $this->data('1000', ['imei' => '350000111122236', 'nid' => '1990 123-456789']));

        $this->assertNull($ask('1990123456789'), '⛔ সীমা বন্ধ, তবু সতর্ক করল');
        $this->get(route('sales.used_seller.index'))->assertOk()->assertDontSee(__('sales::used_seller.repeat_yes'));

        app(SettingsService::class)->set('sales.seller_repeat_limit', '2');
        app(SettingsService::class)->flush();
        $this->assertStringContainsString('30', (string) $ask('1990123456789'), '⛔ দুই নামে একই NID — ধরা পড়ল না');
        $this->assertNull($ask('5550001112'));

        // ⓘ ঠিক সীমায়: তালিকায় "সীমার বেশি" এখনো নয়; তৃতীয়টা কেনা যায় (কেবল সতর্কতা), তারপর দুজনই তালিকায়
        $repeat = fn () => $this->get(route('sales.used_seller.index', ['repeat' => 'yes']))->assertOk();
        $repeat()->assertDontSee('data-used-seller="', false);
        $third = $pos->buyBack($this->data('1000', ['imei' => '350000111122244']));
        $repeat()->assertSee('data-used-seller="'.$this->seller->id.'"', false)->assertSee('data-used-seller="'.$other->id.'"', false);

        // ⓘ দিনের বাইরে আর বাতিল কাগজ গোনা নয়
        $third->forceFill(['status' => TradeIn::CANCELLED])->save();
        $second->forceFill(['trx_date' => now()->subDays(31)->toDateString()])->save();
        $this->assertNull($ask('1990123456789'), '⛔ বাতিল বা পুরনো কাগজও গোনা হলো');
    }

    public function test_above_the_limit_another_persons_pin_is_needed(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');
        $pos = app(PosService::class);

        $this->refused(fn () => $pos->buyBack($this->data('20000.01')), 'trade_in.approver_id');
        $this->refused(fn () => $pos->buyBack($this->data('25000', ['approver_id' => $this->owner->id, 'approver_pin' => '2580'])), 'trade_in.approver_id');
        $this->refused(fn () => $pos->buyBack($this->data('25000', ['approver_id' => $this->manager->id, 'approver_pin' => '0000'])), 'trade_in.approver_pin');

        $trade = $pos->buyBack($this->data('25000', ['approver_id' => $this->manager->id, 'approver_pin' => '2580']));
        $this->assertSame((int) $this->manager->id, (int) $trade->approved_by, '⛔ কে অনুমোদন দিলেন, লেখা নেই।');
    }

    public function test_with_no_limit_set_every_buy_needs_a_pin(): void
    {
        // ⓘ মালিক সংখ্যা বসাননি — ১ টাকার কেনাতেও আরেকজনের PIN
        $this->refused(fn () => app(PosService::class)->buyBack($this->data('1')), 'trade_in.approver_id');
    }

    public function test_the_papers_are_the_same_as_for_an_exchange(): void
    {
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');
        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $pos = app(PosService::class);

        $this->refused(fn () => $pos->buyBack(['customer_id' => $walkIn] + $this->data('5000')), 'trade_in.customer');
        $this->refused(fn () => $pos->buyBack($this->data('5000', ['nid' => ''])), 'trade_in.nid');
        $this->refused(fn () => $pos->buyBack($this->data('5000', ['declared' => false])), 'trade_in.declared');
        $this->refused(fn () => $pos->buyBack($this->data('5000', ['neir_checked' => false])), 'trade_in.neir_checked');
    }
}
