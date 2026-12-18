<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Support\BuyBackChecks;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের টপ বার (মালিকের নমুনা v2, ১৭ ডিসেম্বর ২০২৬) আর বিক্রির ধরনের "বদল/পুরনো কেনা" — পর্দা ও ওয়েবের পথ।
 * ⓘ দামের গাইড আর PIN-এর পুরো নিয়ম সেবার স্তরে ঢাকা ([[TheOldPhonesPriceFollowsItsGuideTest]], [[AnOldPhoneBoughtIsPaidFromTheDrawerTest]]);
 *   এখানে পর্দা যা পায় (গাইড, সীমা) আর ফর্মের POST-এ সেই নিয়ম।
 *
 * ভাঙার উপায়:
 * - টপ বারে নিজের ছবি বা বেরোনোর ফর্ম সরালে, বা পুরনো বন্ধ/টুল বোতাম ফেরালে — টপ বারের পরীক্ষা লাল।
 * - [[PosController::index()]]-এর `trade.guides`/`trade.limit` ভুল হলে — বদলের পর্দার পরীক্ষা লাল।
 * - [[TradeInService::approverFor()]]-এ সীমা শূন্যে PIN না চাইলে, বা সীমার ভিতরে চাইলে — buy-back পরীক্ষা লাল।
 */
final class TheCounterTopBarAndSwapModeTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const OLD1 = '350000111122228';

    private User $owner;

    private Product $phone;

    private Customer $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $till = app(CashTillService::class)->create(['name_en' => 'Counter T', 'name_bn' => 'কাউন্টার T', 'holder_id' => $this->owner->id]);
        app(ShiftService::class)->open($till, '0');
        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');
        // ⓘ কেনার টাকা যায় খোলা শিফটের নিজের ড্রয়ার থেকে ([[PosService::tillAccount()]]) — হাতের টাকা শূন্যের নিচে নামে না, তাই ওটাতেও টাকা
        $this->putMoneyIn(Account::query()->findOrFail($till->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        UsedGrade::ensureFor();

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->seller = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
    }

    private function counter(array $query = []): string
    {
        return (string) $this->get(route('sales.pos.index', ['counter' => 1] + $query))->assertOk()->assertViewIs('sales::pos.counter')->getContent();
    }

    /** গ্রেড C-তে উঁচু গাইড — এই পরীক্ষা গাইডের নয়, কেবল নগদের সীমার */
    private function highGuide(): void
    {
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->updateOrCreate(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId], ['price' => '999999999']);
        }
    }

    /** @return array<string, mixed> */
    private function buy(string $price): array
    {
        return ['customer_id' => $this->seller->id, 'trade_in' => [
            'product_id' => $this->phone->id,
            'imei' => self::OLD1,
            'grade_id' => UsedGrade::query()->where('code', 'C')->value('id'),
            'price' => $price,
            'nid' => '1990123456789',
            'declared' => '1',
            'data_wiped' => '1',
            'neir_checked' => '1',
            // ⓘ কাউন্টারের পুরনো কেনায় নমুনা s4-এর প্রমাণও লাগে — ১২টা যাচাই আর NID-র ছবি (১৮ ডিসেম্বর ২০২৬)
            'checks' => self::allChecksOk(),
        ], 'photos' => ['nid' => UploadedFile::fake()->image('nid.jpg', 640, 400)]];
    }

    /** @return array<string, string> */
    private static function allChecksOk(): array
    {
        $out = [];
        foreach (BuyBackChecks::QUESTIONS as $key => $answers) {
            $out[$key] = $key === BuyBackChecks::BATTERY ? '90' : $answers[0];
        }

        return $out;
    }

    // ══ (ক) টপ বার ═════════════════════════════════════════════════════════

    public function test_the_top_bar_has_my_photo_with_the_logout_form_and_no_old_close_or_tool_buttons(): void
    {
        $html = $this->counter();

        $this->assertStringContainsString('class="pos-top-me"', $html, '⛔ টপ বারে নিজের ছবি/আদ্যক্ষরের বোতাম নেই।');
        $this->assertMatchesRegularExpression('#<form id="pos-logout" method="POST" action="'.preg_quote(route('logout'), '#').'"#', $html, '⛔ বেরোনোর ফর্ম নেই বা ভুল ঠিকানায়।');
        $this->assertStringContainsString('form="pos-logout"', $html, '⛔ নিজের ঘরে বেরোনোর বোতাম ফর্মে জমা দেয় না।');

        // ⓘ ডানের পুরনো বোতামের সারি গেছে (e737fea30) — বন্ধ এখন কেবল নিজের ঘরের ভিতরে
        $this->assertStringNotContainsString('pos-top-close', $html, '⛔ টপ বারে পুরনো বন্ধ/ক্যান্সেল বোতাম ফিরে এল।');
        $this->assertStringNotContainsString('pos-top-tools', $html, '⛔ টপ বারে পুরনো টুলের সারি ফিরে এল।');
        // ⓘ নমুনা s6: বের হোন তিন বোতামের সারিতে, কাউন্টার বন্ধ নিচের নোটে — দুটোই নিজের ঘরের ভিতরে
        $this->assertMatchesRegularExpression('#class="pos-top-mebox"[^>]*>(?:(?!</header>).)*?form="pos-logout"#s', $html, '⛔ নিজের ঘরে বেরোনো নেই।');
        $this->assertMatchesRegularExpression('#class="pos-top-mebox"[^>]*>(?:(?!</header>).)*?data-counter-close#s', $html, '⛔ নিজের ঘরে কাউন্টার বন্ধ নেই।');
        // ⭐ s6-এর বাকি: রং আর ভাষার জোড়া বোতাম, পিন বদলের পথ, আজকের বিল
        $this->assertStringContainsString('action="'.route('theme.switch').'"', $html, '⛔ নিজের ঘরে পর্দার রং বদলানো যায় না।');
        $this->assertStringContainsString('action="'.route('locale.switch').'"', $html, '⛔ নিজের ঘরে ভাষা বদলানো যায় না।');
        $this->assertStringContainsString(route('profile').'#counter-pin', $html, '⛔ পিন বদলের পথ নেই।');
        $this->assertStringContainsString(__('sales::counter.me_today_value', ['n' => 0, 'total' => \App\Core\Support\Money::format('0')]), $html, '⛔ আজকের বিলের গোনা নেই।');
    }

    public function test_the_customer_button_carries_the_customers_name_as_its_title(): void
    {
        $html = $this->counter();

        $this->assertStringContainsString('data-pos-top-customer', $html);
        $this->assertStringContainsString(':title="custName"', $html, '⛔ গ্রাহকের বোতামে নামটা title হয়ে বসে না — লম্বা নাম কাটা পড়লে পুরোটা দেখা যায় না।');
    }

    // ══ (খ) বদল / পুরনো কেনা ═══════════════════════════════════════════════

    public function test_the_swap_mode_gets_the_guide_price_and_the_cash_limit(): void
    {
        $gradeB = (int) UsedGrade::query()->where('code', 'B')->value('id');
        TradeInGuide::query()->create(['model_product_id' => $this->phone->id, 'grade_id' => $gradeB, 'price' => '12000']);
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');

        $response = $this->get(route('sales.pos.index', ['counter' => 1, 'mode' => 'swap']))->assertOk();
        $trade = $response->viewData('trade');

        $this->assertNotNull($trade, '⛔ শিফট খোলা, তবু বদলের তথ্য পর্দায় যায়নি।');
        $this->assertSame(0, bccomp('12000', (string) ($trade['guides'][$this->phone->id.':'.$gradeB] ?? '0'), 4), '⛔ বদলের পর্দায় গাইডের দাম বসেনি।');
        $this->assertSame(0, bccomp('20000', (string) $trade['limit'], 4), '⛔ পর্দা নগদের সীমা জানে না।');
        $this->assertStringContainsString('<option value="swap">', (string) $response->getContent(), '⛔ বিক্রির ধরনে "বদল" নেই।');
    }

    public function test_with_the_cash_limit_at_zero_a_buy_back_asks_for_a_pin(): void
    {
        $this->highGuide();
        app(SettingsService::class)->set('sales.buyback_cash_limit', '0');

        $this->from(route('sales.pos.index', ['counter' => 1]))
            ->post(route('sales.pos.buy_back', ['counter' => 1]), $this->buy('1'))
            ->assertSessionHasErrors('trade_in.approver_id');

        $this->assertSame(0, TradeIn::query()->count(), '⛔ সীমা শূন্য, তবু PIN ছাড়া পুরনো ফোন কেনা হলো।');
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first());
    }

    public function test_inside_the_cash_limit_a_buy_back_needs_no_pin(): void
    {
        $this->highGuide();
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');

        $this->post(route('sales.pos.buy_back', ['counter' => 1]), $this->buy('15000'))
            ->assertSessionHasNoErrors()->assertRedirect(route('sales.pos.index', ['counter' => 1]));

        $trade = TradeIn::query()->sole();
        $this->assertStringStartsWith('BB', (string) $trade->document_no);
        $this->assertSame([TradeIn::KIND_BUY_BACK, null], [$trade->kind, $trade->approved_by], '⛔ সীমার ভিতরের কেনায় অনুমোদনকারী বসল।');
    }

    public function test_above_the_cash_limit_a_buy_back_asks_for_a_pin(): void
    {
        $this->highGuide();
        app(SettingsService::class)->set('sales.buyback_cash_limit', '20000');

        $this->from(route('sales.pos.index', ['counter' => 1]))
            ->post(route('sales.pos.buy_back', ['counter' => 1]), $this->buy('20000.01'))
            ->assertSessionHasErrors('trade_in.approver_id');

        $this->assertSame(0, TradeIn::query()->count());
    }
}
