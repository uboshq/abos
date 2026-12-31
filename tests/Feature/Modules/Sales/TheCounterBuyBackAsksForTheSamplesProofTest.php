<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\BalanceSheetService;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Support\BuyBackChecks;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের পুরনো কেনা — নমুনা s4-এর প্রমাণ (CO, ১৮ ডিসেম্বর ২০২৬): ১২টা অবস্থার যাচাই, NID-র ছবি, টাকার পথ।
 *
 * ⓘ পরিচয়, ঘোষণা, NEIR, গাইড আর PIN-এর নিয়ম অন্য পরীক্ষায় ([[TheCounterTopBarAndSwapModeTest]], [[AnOldPhoneBoughtIsPaidFromTheDrawerTest]]);
 *   এখানে শুধু নতুন যোগ হওয়া নিয়ম — আর আগের ভুলগুলো এখনো আগে ধরা পড়ে কি না।
 *
 * ভাঙার উপায়:
 * - [[TradeInService::assertBuyBackEvidence()]]-এ একটা প্রশ্ন বা NID-র ছবি না চাইলে — প্রথম দুই পরীক্ষা লাল।
 * - ব্যাংকে পাঠানোর টাকা টিল থেকে বেরোলে, বা লেনদেনের নম্বর না রাখলে — ব্যাংকের পরীক্ষা লাল।
 * - "পাওনা হিসেবে রাখা"-য় ভাউচার বসলে — ক্রেডিটের পরীক্ষা লাল।
 */
final class TheCounterBuyBackAsksForTheSamplesProofTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const OLD1 = '350000111133332';

    private Product $phone;

    private Customer $seller;

    private int $walkIn;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);
        app(SettingsService::class)->set('sales.buyback_cash_limit', '50000');

        $till = app(CashTillService::class)->create(['name_en' => 'Counter P', 'name_bn' => 'কাউন্টার P', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');
        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');
        // ⓘ কেনার টাকা যায় খোলা শিফটের নিজের ড্রয়ার থেকে ([[PosService::tillAccount()]]), প্রধান টিল থেকে নয় — হাতের টাকা শূন্যের নিচে
        //   নামে না, তাই শিফটের টিলেও টাকা (Mac tc19b: "কাউন্টার P-এ আছে 0.00"; CRM-এর 7959e87c4-এর একই উপায়)
        $this->putMoneyIn(Account::query()->findOrFail($till->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        UsedGrade::ensureFor();
        // ⓘ গাইড উঁচু, সীমার ভিতরে দাম — PIN লাগে না; এই পরীক্ষা শুধু নতুন প্রমাণের
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->updateOrCreate(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId], ['price' => '999999999']);
        }

        $this->walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->seller = Customer::query()->whereKeyNot($this->walkIn)->firstOrFail();
    }

    public function test_one_check_left_unanswered_buys_nothing(): void
    {
        $checks = $this->checks();
        unset($checks['water']);
        $this->post($this->url(), $this->buy(['checks' => $checks]))->assertSessionHasErrors('trade_in.checks');

        $checks = $this->checks(['battery' => '130']);
        $this->post($this->url(), $this->buy(['checks' => $checks]))->assertSessionHasErrors('trade_in.checks');

        $this->post($this->url(), $this->buy(['checks' => $this->checks(['screen' => 'perfect'])]))->assertSessionHasErrors('trade_in.checks');

        $this->assertNothingBought();
    }

    public function test_without_the_nid_photo_nothing_is_bought(): void
    {
        $this->post($this->url(), $this->buy([], []))->assertSessionHasErrors('photos.nid');
        $this->post($this->url(), $this->buy([], ['front' => UploadedFile::fake()->image('front.jpg', 400, 800)]))->assertSessionHasErrors('photos.nid');

        $this->assertNothingBought();
    }

    /**
     * ⭐ বিক্রেতার মোবাইলের কোড (মালিক, ৩১ ডিসেম্বর ২০২৬) — সুইচ চালু থাকলে কোড না মিললে কেনা নেই; পয়েন্টের কোড এখানে চলে না।
     */
    public function test_with_the_switch_on_the_seller_proves_the_mobile_before_the_phone_is_bought(): void
    {
        app(SettingsService::class)->set('sales.buy_seller_otp', true);
        $this->seller->forceFill(['phone' => '01711000222', 'email' => null])->save();
        $this->post($this->url(), $this->buy())->assertSessionHasErrors('trade_in.otp');
        $this->assertNothingBought();

        $ask = ['customer_id' => $this->seller->id, 'purpose' => 'seller'];
        $this->postJson(route('sales.pos.points_otp'), $ask + ['phone' => '01999000222'])->assertStatus(422);
        $this->postJson(route('sales.pos.points_otp'), $ask + ['phone' => '01711000222'])->assertOk()->assertJson(['ok' => true]);
        $sms = SmsOutbox::query()->where('source', 'seller_otp')->sole();
        $this->assertSame('01711000222', $sms->phone);
        $this->assertSame(1, preg_match('/\d{6}/', (string) $sms->body, $code));
        $this->assertStringNotContainsString($code[0], $sms->shownBody(), '⛔ SMS-ফোনের পাতায় বিক্রেতার কোড খোলা');

        // ⛔ একই কোড পয়েন্টের দরজায় নয়, ভুল কোডও নয়
        $this->postJson(route('sales.pos.points_verify'), ['customer_id' => $this->seller->id, 'code' => $code[0]])->assertJson(['ok' => false]);
        $this->postJson(route('sales.pos.points_verify'), $ask + ['code' => $code[0] === '000000' ? '111111' : '000000'])->assertJson(['ok' => false]);
        $this->post($this->url(), $this->buy())->assertSessionHasErrors('trade_in.otp');

        $this->postJson(route('sales.pos.points_verify'), $ask + ['code' => $code[0]])->assertOk()->assertJson(['ok' => true]);
        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors();
        $this->assertSame(1, TradeIn::query()->count());
    }

    public function test_the_walk_in_customer_is_still_refused_first(): void
    {
        $this->post($this->url(), ['customer_id' => $this->walkIn] + $this->buy([], []))->assertSessionHasErrors('trade_in.customer');

        $this->assertNothingBought();
    }

    public function test_cash_from_the_drawer_keeps_the_checks_and_the_photos(): void
    {
        $this->post($this->url(), $this->buy(['asked_price' => '16000'], [
            'nid' => UploadedFile::fake()->image('nid.jpg', 640, 400),
            'front' => UploadedFile::fake()->image('front.jpg', 400, 800),
        ]))->assertSessionHasNoErrors();

        $trade = TradeIn::query()->sole();
        $this->assertSame('cash', $trade->pay_by);
        $this->assertSame(0, bccomp((string) $trade->asked_price, '16000', 2), 'বিক্রেতা কত চাইলেন, কাগজে নেই');
        $this->assertSame($this->checks(), $trade->checks, '১২টা যাচাইয়ের উত্তর কাগজে নেই');
        $this->assertNotNull($trade->voucher_id, 'ড্রয়ার থেকে টাকার ভাউচার নেই');
        $this->assertCount(2, app(AttachmentEngine::class)->listFor('sales', TradeIn::drillSourceType(), (int) $trade->id), 'ছবি দুটো কাগজের সাথে নেই');
    }

    public function test_bank_needs_its_own_account_and_a_transaction_number_and_pays_from_the_bank(): void
    {
        $bankParent = Account::query()->where('code', StandardChart::BANK)->value('id');
        // ⓘ নতুন বীজে ব্যাংকের নিচে কোনো খাতা নেই (ম্যাক রান tg18a) — না থাকলে একটা বানানো, অন্য পরীক্ষার একই ধাঁচে
        $bank = Account::query()->where('parent_id', $bankParent)->where('is_group', false)->orderBy('id')->first();
        if ($bank === null) {
            $bank = Account::query()->where('is_group', false)->orderBy('id')->firstOrFail()->replicate(['public_id']);
            $bank->forceFill(['code' => 'BB-BANK1', 'name_en' => 'Buy-back bank', 'name_bn' => 'Buy-back bank',
                'parent_id' => $bankParent, 'money_kind' => Account::BANK])->save();
        }
        $method = PaymentMethod::query()->create(['code' => 'BBBANK', 'name_en' => 'Bank out', 'kind' => 'bank', 'account_id' => $bank->id, 'is_active' => true]);
        $mfs = PaymentMethod::query()->create(['code' => 'BBMFS', 'name_en' => 'Wallet', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);

        $this->post($this->url(), $this->buy(['pay_by' => 'bank', 'pay_method_id' => $method->id]))->assertSessionHasErrors('trade_in.pay_ref');
        $this->post($this->url(), $this->buy(['pay_by' => 'bank', 'pay_method_id' => $mfs->id, 'pay_ref' => 'TRX-1']))->assertSessionHasErrors('trade_in.pay_method_id');
        $this->post($this->url(), $this->buy(['pay_by' => 'bank', 'pay_ref' => 'TRX-1']))->assertSessionHasErrors('trade_in.pay_method_id');
        $this->assertNothingBought();

        $this->post($this->url(), $this->buy(['pay_by' => 'bank', 'pay_method_id' => $method->id, 'pay_ref' => 'TRX-77']))->assertSessionHasNoErrors();

        $trade = TradeIn::query()->sole();
        $this->assertSame(['bank', (int) $method->id, 'TRX-77'], [$trade->pay_by, (int) $trade->pay_method_id, $trade->pay_ref]);
        $voucher = Voucher::query()->with('lines')->findOrFail($trade->voucher_id);
        $this->assertSame('transfer', $voucher->instrument);
        $this->assertSame('TRX-77', $voucher->instrument_no);
        $out = $voucher->lines->first(fn ($l) => bccomp((string) $l->credit, '0', 4) > 0);
        $this->assertSame((int) $bank->id, (int) $out?->account_id, '⛔ ব্যাংকে পাঠানো টাকা ব্যাংকের খাতা থেকে বেরোয়নি');
    }

    public function test_kept_as_credit_pays_nothing_out(): void
    {
        $this->post($this->url(), $this->buy(['pay_by' => 'credit']))->assertSessionHasNoErrors();

        $trade = TradeIn::query()->sole();
        $this->assertSame('credit', $trade->pay_by);
        $this->assertNull($trade->voucher_id, '⛔ পাওনা হিসেবে রাখা, তবু টাকার ভাউচার বসল');
        $this->assertNotNull(SerialNumber::query()->numbered(self::OLD1)->first(), 'ফোনটা মজুদে ঢোকেনি');
    }

    /**
     * ⭐ রাখা টাকা স্থিতিপত্রে নিজের লাইনে, "গ্রাহকের অগ্রিম"-এ মেশানো নয় — পাতা আর রিপোর্ট দুটোতেই একই অঙ্ক।
     * ⓘ ভাঙার উপায়: [[PartyAdvances::of()]]-এ `sellers` সবসময় শূন্য দিলে, বা দুই লাইনের একটা থেকে অঙ্কটা বাদ না দিলে লাল।
     */
    public function test_money_kept_for_a_seller_is_shown_apart_from_customer_advances(): void
    {
        $before = app(BalanceSheetService::class)->build();
        $advanceBefore = $this->sheetLine($before, 'customer_advance');
        $this->assertSame(0, bccomp($this->sheetLine($before, 'seller_due'), '0', 4));
        $creditBefore = $this->sellerCredit();

        $this->post($this->url(), $this->buy(['pay_by' => 'credit']))->assertSessionHasNoErrors();

        // ⓘ মানুষটার আগে বাকি থাকলে রাখা টাকা আগে সেটায় কাটে — লাইনে কেবল যা এখনো তাঁর পাওনা
        $credit = $this->sellerCredit();
        $owed = bccomp($credit, '15000', 4) > 0 ? '15000' : (bccomp($credit, '0', 4) > 0 ? $credit : '0');
        $this->assertSame(1, bccomp($owed, '0', 4), 'প্রস্তুতি ভুল: এই মানুষের কাছে আমাদেরই পাওনা বেশি, আগে '.$creditBefore.', এখন '.$credit);

        $sheet = app(BalanceSheetService::class)->build();
        $this->assertSame(0, bccomp($this->sheetLine($sheet, 'seller_due'), $owed, 4), '⛔ বিক্রেতার রাখা টাকা নিজের লাইনে নেই');
        $this->assertSame(0, bccomp($this->sheetLine($sheet, 'customer_advance'), $advanceBefore, 4), '⛔ বিক্রেতার টাকা এখনো গ্রাহকের অগ্রিমে মেশানো');
        $this->assertSame($before['agrees'], $sheet['agrees'], '⛔ আলাদা করায় স্থিতিপত্র আর মেলে না');

        $rows = collect(app(ReportEngine::class)->run('accounts.balance_sheet', ['to' => now()->toDateString()], 1, 1000)->rows);
        $this->assertSame(0, bccomp((string) ($rows->firstWhere('account_name', __('accounts::field.seller_due'))['credit'] ?? '0'), $owed, 2), '⛔ রিপোর্টে বিক্রেতার লাইন নেই');
    }

    /** @param  array<string, mixed>  $sheet */
    private function sheetLine(array $sheet, string $key): string
    {
        foreach ($sheet['liabilities'] as $group) {
            foreach ($group['lines'] as $line) {
                if (($line['label'] ?? null) === __('accounts::field.'.$key)) {
                    return (string) $line['amount'];
                }
            }
        }

        return '0';
    }

    private function sellerCredit(): string
    {
        return (string) DB::table('ledger_entries')->where('party_type', 'customer')->where('party_id', $this->seller->id)
            ->where('account_id', StandardChart::find(StandardChart::RECEIVABLE)->id)->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as c')->value('c');
    }

    public function test_the_screen_knows_how_often_the_seller_sold_to_us_and_offers_the_ledger(): void
    {
        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors();

        $response = $this->get(route('sales.pos.index', ['counter' => 1, 'mode' => 'buy']))->assertOk();
        $seen = $response->viewData('trade')['sold_before'][(string) $this->seller->id] ?? null;

        $this->assertSame(1, $seen['n'] ?? null, '⛔ নমুনার "আগে :n বার বিক্রি করেছেন" ঘর বিক্রেতার পুরনো কেনা গোনে না।');
        $this->assertSame(now()->format('d-m-Y'), $seen['last'] ?? null);
        $this->assertStringContainsString('buyLedgerKey()', (string) $response->getContent(), '⛔ Alt+L বিক্রেতার খাতা খোলে না।');
    }

    /** ⭐ ধাপ ২: পরিচয় একবার — পরের কেনায় NID আর ছবি আগের কাগজ থেকে; পুরো নম্বর পর্দায় যায় না */
    public function test_a_seller_we_know_is_not_asked_for_the_nid_and_its_photo_again(): void
    {
        // ⛔ প্রথমবার কিছুই রাখা নেই — "রাখা আছে" বললেও চলে না
        $this->post($this->url(), $this->buy(['nid' => '', 'nid_kept' => '1'], []))->assertSessionHasErrors('trade_in.nid');
        $this->assertNothingBought();

        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors();
        $first = TradeIn::query()->sole();
        $this->assertNotNull($first->nid_photo_id, '⛔ কাগজ জানে না কোন ছবিটা NID-র');

        $page = $this->get(route('sales.pos.index', ['counter' => 1, 'mode' => 'buy']))->assertOk();
        $this->assertSame('••••6789', $page->viewData('trade')['kept_nid'][$this->seller->id] ?? null);
        $this->assertStringNotContainsString('1990123456789', (string) $page->getContent(), '⛔ পুরো NID পর্দায় গেল');

        // ⛔ NID হাতে লিখলে (নতুন নম্বর) রাখা ছবি চলে না; রাখা ছবির চাবি ফর্ম থেকে পাঠালেও না
        $this->post($this->url(), $this->buy(['imei' => '350000111133340', 'nid' => '5550001112', 'nid_kept' => '1', 'kept_nid_photo' => $first->nid_photo_id], []))
            ->assertSessionHasErrors('photos.nid');
        $this->assertSame(1, TradeIn::query()->count());

        $this->post($this->url(), $this->buy(['imei' => '350000111133340', 'nid' => '', 'nid_kept' => '1'], []))->assertSessionHasNoErrors();
        $second = TradeIn::query()->latest('id')->firstOrFail();
        $this->assertNotSame($first->id, $second->id, 'দ্বিতীয় কেনা বসেনি');
        $this->assertSame(['1990123456789', (int) $first->nid_photo_id], [$second->seller_nid, (int) $second->nid_photo_id], '⛔ দ্বিতীয় কাগজে নিজের NID আর ছবির নির্দেশ নেই');
    }

    /** ⛔ একজনের রাখা পরিচয় আরেকজনের নামে চলে না; বাতিল কেনার ছবিও নয় */
    public function test_a_kept_nid_is_only_for_its_own_person_and_only_from_a_finished_purchase(): void
    {
        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors();
        $first = TradeIn::query()->sole();

        $other = $this->seller->replicate(['public_id']);
        $other->forceFill(['code' => 'KYC-OTHER', 'phone' => '01755000999'])->save();
        $again = $this->buy(['imei' => '350000111133340', 'nid' => '', 'nid_kept' => '1'], []);
        $this->post($this->url(), ['customer_id' => $other->id] + $again)->assertSessionHasErrors('trade_in.nid');

        $first->forceFill(['status' => TradeIn::CANCELLED])->save();
        $this->post($this->url(), $again)->assertSessionHasErrors('trade_in.nid');
        $this->assertSame(1, TradeIn::query()->count());
    }

    private function url(): string
    {
        return route('sales.pos.buy_back', ['counter' => 1]);
    }

    /**
     * @param  array<string, mixed>  $over
     * @param  array<string, mixed>|null  $photos
     * @return array<string, mixed>
     */
    private function buy(array $over = [], ?array $photos = null): array
    {
        return ['customer_id' => $this->seller->id, 'trade_in' => array_merge([
            'product_id' => $this->phone->id,
            'imei' => self::OLD1,
            'grade_id' => UsedGrade::query()->where('code', 'C')->value('id'),
            'price' => '15000',
            'nid' => '1990123456789',
            'declared' => '1',
            'data_wiped' => '1',
            'neir_checked' => '1',
            'checks' => $this->checks(),
        ], $over), 'photos' => $photos ?? ['nid' => UploadedFile::fake()->image('nid.jpg', 640, 400)]];
    }

    /**
     * @param  array<string, string>  $over
     * @return array<string, string>
     */
    private function checks(array $over = []): array
    {
        $out = [];
        foreach (BuyBackChecks::QUESTIONS as $key => $answers) {
            $out[$key] = $key === BuyBackChecks::BATTERY ? '90' : $answers[0];
        }

        return array_merge($out, $over);
    }

    private function assertNothingBought(): void
    {
        $this->assertSame(0, TradeIn::query()->count(), '⛔ প্রমাণ ছাড়াই পুরনো ফোন কেনা হলো');
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first(), '⛔ প্রমাণ ছাড়াই ফোন মজুদে ঢুকল');
    }
}
