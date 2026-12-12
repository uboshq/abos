<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase\CompanyLink;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchase\Models\CompanyLink\CompanyLink;
use App\Modules\Purchase\Models\CompanyLink\LinkSend;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseBillLine;
use App\Modules\Purchase\Services\CompanyLink\ProductMatcher;
use App\Modules\Purchase\Services\CompanyLink\TheDayGoesToTheCompany;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ⭐ ডিস্ট্রিবিউটরের দিন কোম্পানিতে — নমুনা v5 পর্দা ২৩–২৫ (পরিকল্পনা §১০; ৫ ডিসেম্বর ২০২৬)।
 *
 * দাবি:
 * - কেবল পাকা কাগজ যায়: প্রাইমারি = এই সরবরাহকারীর বিল, IMS = দিনের বিক্রি − ফেরত (কোম্পানির পণ্য, কোম্পানির কোডে),
 *   আদায় = এই সরবরাহকারীকে পরিশোধ ভাউচার (পদ্ধতি টাকার হিসাব থেকে)। পণ্যের সারিতে দর/টাকা নেই।
 * - সেদিনের বিক্রির চেয়ে বেশি ফেরত চুপচাপ হারায় না — আলাদা "ফেরত" এন্ট্রিতে যায়।
 * - একই দিন দুবার চালালে কিছুই দ্বিতীয়বার যায় না; প্রতিটা পাঠানোর নিজের Idempotency-Key।
 * - না মেলা পণ্যে IMS এখানেই আটকে কারণসহ খাতায়; মেলালে "আবার পাঠান" একই চাবিতে যায়।
 * - কোম্পানির ফেরানো কারণসহ থাকে; নেট না থাকলে দিনটা "শেষ" হয় না — পরের বার আবার।
 * - চাবি কেবল https-এ নেয়, পর্দায় আর নিরীক্ষায় কখনো দেখায় না।
 */
final class TheDistributorsDayGoesToTheCompanyOnceTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://company.example.test';

    private const TOKEN = 'abos_si_ThisIsATestTokenThatNeverShows3f2a';

    private User $owner;

    private Supplier $company;

    private Product $chanachur;

    private Product $chips;

    private int $yearId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $co = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($co->id, $co->defaultBranch()?->id);
        $this->yearId = (int) FinancialYear::query()->where('company_id', $co->id)->value('id');
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->company = Supplier::query()->firstOrFail();
        [$this->chanachur, $this->chips] = Product::query()->orderBy('id')->take(2)->get()->all();

        // ⓘ ডেমোর কাগজ আজকের আশেপাশে — পরীক্ষার দিন তার বাইরে, যাতে কেবল এখানে বানানো কাগজই সেদিনের
        Carbon::setTestNow(Carbon::parse('2027-06-15 22:05:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_day_goes_once_with_quantities_only_and_extra_returns_apart(): void
    {
        $this->fakeCompany();
        $link = $this->link();
        $this->bill('PB-1', DocumentStatus::CONFIRMED, [[$this->chanachur, '100', '5']]);
        $this->bill('PB-DRAFT', DocumentStatus::DRAFT, [[$this->chanachur, '999', '0']]);
        $this->sold('SI-1', [[$this->chanachur, '30']]);
        $this->returned('SR-1', [[$this->chanachur, '40']]);
        $this->paid('PV-1', '1200.50');
        app(ProductMatcher::class)->setByHand($link, $this->chanachur->id, 'P-1001');

        $rows = app(TheDayGoesToTheCompany::class)->send($link, today());

        $this->assertSame(['sent', 'sent', 'sent', 'sent'], array_map(fn ($r) => $r->status, $rows));
        Http::assertSentCount(4);
        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (SentRequest $r) => $r->method() === 'POST');
        $by = $sent->keyBy(fn (SentRequest $r) => $r->data()['kind']);

        // ⓘ প্রাইমারি: পাকা বিলটা, খসড়া নয়; ফ্রিসহ; দর নেই
        $this->assertSame([['product' => 'P-1001', 'qty' => '100', 'qty_free' => '5']], $by['primary']->data()['lines']);
        $this->assertSame('D-0217', $by['primary']->data()['distributor']);

        // ⓘ IMS: বিক্রি 30, ফেরত সেদিনের বিক্রি পর্যন্ত 30; বাড়তি 10 আলাদা "ফেরত"-এ
        $this->assertSame([['product' => 'P-1001', 'qty' => '30', 'qty_returned' => '30']], $by['secondary']->data()['lines']);
        $this->assertSame([['product' => 'P-1001', 'qty' => '10', 'reason' => 'other']], $by['return']->data()['lines']);

        // ⓘ আদায়: ভাউচারের টাকা, পদ্ধতি টাকার হিসাব থেকে
        $this->assertSame('1200.50', $by['collection']->data()['gross']);
        $this->assertSame('bank', $by['collection']->data()['method']);

        foreach ($sent as $r) {
            $this->assertArrayNotHasKey('rate', $r->data()['lines'][0] ?? [], '⛔ পণ্যের সারিতে দর গেল');
            $this->assertSame('Bearer '.self::TOKEN, $r->header('Authorization')[0]);
        }
        $this->assertCount(4, $sent->map(fn (SentRequest $r) => $r->header('Idempotency-Key')[0])->unique(), 'দুই পাঠানোর একই চাবি');

        // ⛔ আবার চালালে কিছুই যায় না
        app(TheDayGoesToTheCompany::class)->send($link, today());
        Http::assertSentCount(4);
        $this->assertSame(4, LinkSend::query()->count());
    }

    /**
     * ⛔ 12 Dec 2026: শুধু create() করা লিংকেও (খাতা থেকে আবার না পড়ে) তিনটে পাঠানোই চালু — টেবিলের ডিফল্টের মতো।
     *   আগে মডেলে null থাকত, carries() false দিত, আর send() নীরবে কিছুই পাঠাত না।
     */
    public function test_a_link_just_created_sends_all_three_without_being_read_back(): void
    {
        $this->fakeCompany();
        $link = CompanyLink::query()->create(['supplier_id' => $this->company->id, 'remote_url' => self::URL, 'token' => self::TOKEN,
            'token_last_four' => '3f2a', 'remote_distributor_code' => 'D-0217', 'tested_at' => now()]);

        foreach (CompanyLink::KINDS as $kind) {
            $this->assertTrue($link->carries($kind), "⛔ সদ্য বানানো লিংকে {$kind} বন্ধ — দিনটা নীরবে যেত না");
        }
        $this->assertTrue($link->is_active);
        $this->assertSame('22:00', $link->send_at);

        $this->bill('PB-1', DocumentStatus::CONFIRMED, [[$this->chanachur, '10', '0']]);
        app(ProductMatcher::class)->setByHand($link, $this->chanachur->id, 'P-1001');
        $rows = app(TheDayGoesToTheCompany::class)->send($link, today());

        $this->assertSame(['sent'], array_map(fn ($r) => $r->status, $rows));
        Http::assertSentCount(1);
    }

    public function test_an_unmatched_product_holds_the_ims_with_its_reason_until_matched(): void
    {
        $this->fakeCompany();
        $link = $this->link();
        $this->bill('PB-1', DocumentStatus::CONFIRMED, [[$this->chanachur, '10', '0'], [$this->chips, '10', '0']]);
        $this->sold('SI-1', [[$this->chanachur, '3'], [$this->chips, '2']]);
        app(ProductMatcher::class)->setByHand($link, $this->chanachur->id, 'P-1001');
        $link->update(['sends_primary' => false, 'sends_collection' => false]);

        [$held] = app(TheDayGoesToTheCompany::class)->send($link, today());

        $this->assertSame('refused', $held->status);
        $this->assertStringContainsString($this->chips->code, (string) $held->message);
        Http::assertNothingSent();

        app(ProductMatcher::class)->setByHand($link, $this->chips->id, 'P-1007');
        $after = app(TheDayGoesToTheCompany::class)->resend($held);

        $this->assertSame('sent', $after->status);
        $this->assertSame($held->idempotency_key, $after->idempotency_key, 'আবার পাঠানো নতুন চাবিতে — কোম্পানিতে দুটো এন্ট্রি হতে পারত');
        $this->assertSame(1, LinkSend::query()->count());
    }

    public function test_a_refusal_keeps_its_reason_and_no_network_keeps_the_day_open(): void
    {
        $link = $this->link();
        $this->bill('PB-1', DocumentStatus::CONFIRMED, [[$this->chanachur, '10', '0']]);
        app(ProductMatcher::class)->setByHand($link, $this->chanachur->id, 'P-1001');
        $link->update(['sends_secondary' => false, 'sends_collection' => false]);

        // ⓘ একটাই নকল দরজা: প্রথম ডাকে কারণসহ ফেরানো, তারপর নেট নেই
        $calls = 0;
        Http::fake(function () use (&$calls) {
            if (++$calls === 1) {
                return Http::response(['message' => 'x', 'errors' => ['lines.0.product' => ['product নেই']]], 422);
            }
            throw new ConnectionException('down');
        });
        [$refused] = app(TheDayGoesToTheCompany::class)->send($link, today());
        $this->assertSame('refused', $refused->status);
        $this->assertSame('product নেই', $refused->message);

        LinkSend::query()->delete();
        Artisan::call('abos:send-to-company');

        $this->assertSame('failed', LinkSend::query()->value('status'));
        // ⓘ আগের খালি দিনগুলো শেষ; আজকেরটা পৌঁছায়নি, তাই আজ "শেষ" নয় — পরের বার আবার
        $this->assertTrue($link->fresh()->last_sent_on->lt(today()), '⛔ পৌঁছায়নি, তবু দিনটা "শেষ" ধরা হলো');
    }

    public function test_the_day_waits_for_its_hour_and_catches_up_at_most_a_week(): void
    {
        $link = $this->link();
        $sender = app(TheDayGoesToTheCompany::class);

        $link->last_sent_on = Carbon::parse('2027-06-12');
        $this->assertSame(['2027-06-13', '2027-06-14'], $this->days($sender->dueDays($link, Carbon::parse('2027-06-15 21:59'))));
        $this->assertSame(['2027-06-13', '2027-06-14', '2027-06-15'], $this->days($sender->dueDays($link, Carbon::parse('2027-06-15 22:00'))));

        $link->last_sent_on = Carbon::parse('2027-06-15');
        $this->assertSame([], $sender->dueDays($link, Carbon::parse('2027-06-15 23:00')), 'আজকেরটা দুবার');

        $link->last_sent_on = Carbon::parse('2027-04-01');
        $this->assertCount(7, $sender->dueDays($link, Carbon::parse('2027-06-15 23:00')));
    }

    public function test_the_key_goes_only_over_https_and_never_shows_again(): void
    {
        $this->fakeCompany();
        $this->actingAs($this->owner);

        $this->post(route('purchase.company_link.store'), $this->form(['remote_url' => 'http://company.example.test']))
            ->assertSessionHasErrors('remote_url');
        $this->assertSame(0, CompanyLink::query()->count());

        $this->post(route('purchase.company_link.store'), $this->form())->assertRedirect();
        $link = CompanyLink::query()->firstOrFail();
        $this->assertSame('D-0217', $link->remote_distributor_code);
        $this->assertSame('3f2a', $link->token_last_four);
        $this->assertNotSame(self::TOKEN, (string) $link->getRawOriginal('token'), '⛔ চাবি খোলা লেখায় জমা');

        $this->get(route('purchase.company_link.index'))->assertOk()->assertDontSee(self::TOKEN)->assertSee('3f2a');
        $this->assertFalse(AuditTrail::query()->get()->contains(fn ($t) => str_contains((string) json_encode($t->getAttributes()), self::TOKEN)),
            '⛔ নিরীক্ষার খাতায় চাবি');

        // ⓘ চাবি খালি রেখে বদল — আগেরটাই থাকে
        $this->put(route('purchase.company_link.update', $link), $this->form(['token' => '', 'send_at' => '21:30']))->assertRedirect();
        $this->assertSame(self::TOKEN, $link->fresh()->token);
        $this->assertSame('21:30', $link->fresh()->send_at);

        $this->get(route('purchase.company_link.products', $link))->assertOk();
        $this->get(route('purchase.company_link.log', $link))->assertOk();
    }

    /** @param  array<string, mixed>  $over */
    private function form(array $over = []): array
    {
        return $over + ['supplier_id' => $this->company->id, 'remote_url' => self::URL, 'token' => self::TOKEN,
            'sends_primary' => '1', 'sends_secondary' => '1', 'sends_collection' => '1', 'send_at' => '22:00'];
    }

    private function fakeCompany(): void
    {
        Http::fake([
            self::URL.'/api/v1/sales-intel/ext/distributors' => Http::response(['data' => [['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স']]]),
            self::URL.'/api/v1/sales-intel/ext/products' => Http::response(['data' => [['code' => 'P-1001', 'name' => 'Chanachur', 'name_bn' => 'চানাচুর']]]),
            self::URL.'/api/v1/sales-intel/ext/entries' => Http::response(['data' => ['id' => '9b0c-remote', 'status' => 'submitted']], 201),
        ]);
    }

    private function link(): CompanyLink
    {
        return CompanyLink::query()->create(['supplier_id' => $this->company->id, 'remote_url' => self::URL, 'token' => self::TOKEN,
            'token_last_four' => '3f2a', 'remote_distributor_code' => 'D-0217', 'remote_distributor_name' => 'রহমান ট্রেডার্স',
            'tested_at' => now(), 'send_at' => '22:00'])->refresh();
        // ⓘ refresh(): ঠিক যেমন কাজের পথে — কন্ট্রোলার তিনটে sends_* বসায়, আর send() সবসময় খাতা থেকে পড়া লিংক পায়।
        //   শুধু create() করা মডেলে খাতার ডিফল্ট (true) থাকে না, null থাকে — তাতে carries() false দিত, কিছুই পাঠাত না
        //   (Mac r156m 12 Dec 2026: তিনটে পরীক্ষা খালি তালিকা পেয়েছিল)।
    }

    /** @param  list<array{0: Product, 1: string, 2: string}>  $lines */
    private function bill(string $no, string $status, array $lines): PurchaseBill
    {
        $bill = PurchaseBill::query()->create(['financial_year_id' => $this->yearId, 'branch_id' => CompanyContext::branchId(), 'document_no' => $no,
            'supplier_id' => $this->company->id, 'trx_date' => today()->toDateString(), 'status' => $status, 'total' => '0']);
        foreach ($lines as $i => [$p, $qty, $free]) {
            PurchaseBillLine::query()->create(['purchase_bill_id' => $bill->id, 'product_id' => $p->id, 'qty' => $qty, 'free_qty' => $free,
                'rate' => '10', 'discount' => '0', 'tax' => '0', 'amount' => bcmul($qty, '10', 2), 'line_no' => $i + 1]);
        }

        return $bill;
    }

    /** @param  list<array{0: Product, 1: string}>  $lines */
    private function sold(string $no, array $lines): void
    {
        $inv = SalesInvoice::query()->create(['document_no' => $no, 'customer_id' => Customer::query()->firstOrFail()->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => today()->toDateString(), 'due_on' => today()->toDateString(),
            'subtotal' => '0', 'discount' => '0', 'tax' => '0', 'total' => '0', 'status' => DocumentStatus::CONFIRMED]);
        foreach ($lines as $i => [$p, $qty]) {
            SalesInvoiceLine::query()->create(['sales_invoice_id' => $inv->id, 'product_id' => $p->id, 'qty' => $qty, 'rate' => '12',
                'discount' => '0', 'tax' => '0', 'amount' => bcmul($qty, '12', 2), 'line_no' => $i + 1]);
        }
    }

    /** @param  list<array{0: Product, 1: string}>  $lines */
    private function returned(string $no, array $lines): void
    {
        $ret = SalesReturn::query()->create(['document_no' => $no, 'customer_id' => Customer::query()->firstOrFail()->id,
            'branch_id' => CompanyContext::branchId(), 'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'trx_date' => today()->toDateString(), 'subtotal' => '0', 'tax' => '0', 'total' => '0', 'status' => DocumentStatus::CONFIRMED]);
        foreach ($lines as $i => [$p, $qty]) {
            SalesReturnLine::query()->create(['sales_return_id' => $ret->id, 'product_id' => $p->id, 'qty' => $qty, 'rate' => '12',
                'tax' => '0', 'amount' => bcmul($qty, '12', 2), 'line_no' => $i + 1]);
        }
    }

    private function paid(string $no, string $amount): void
    {
        Voucher::query()->create(['company_id' => CompanyContext::id(), 'branch_id' => CompanyContext::branchId(),
            'financial_year_id' => $this->yearId, 'type' => Voucher::PAYMENT, 'document_no' => $no, 'trx_date' => today()->toDateString(),
            'party_type' => 'supplier', 'party_id' => $this->company->id, 'amount' => $amount, 'status' => DocumentStatus::CONFIRMED,
            'money_account_id' => Account::query()->where('money_kind', Account::BANK)->where('is_group', false)->value('id')]);
    }

    /**
     * @param  list<Carbon>  $days
     * @return list<string>
     */
    private function days(array $days): array
    {
        return array_map(fn (Carbon $d) => $d->toDateString(), $days);
    }
}
