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
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInDeduction;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Services\TradeInDeductions;
use App\Modules\Sales\Support\BuyBackChecks;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ পুরনো কেনার বাদের ছক (নমুনা v2 s4, অমিল ৭৭; CO, ১৯ ডিসেম্বর ২০২৬) — দর = গাইড − যাচাইয়ের বাদ, কষে সার্ভার।
 *
 * ভাঙার উপায়:
 * - একই প্রশ্নে দুই নিয়ম মিললে দুটোই কাটলে (ব্যাটারির দুই ধাপ) — প্রথম পরীক্ষা লাল।
 * - দরের বেশি দামে PIN ছাড়াই কেনা হলে (সীমা আর গাইড পার না হলেও) — দ্বিতীয় লাল।
 * - কাগজে সেদিনের দর আর বাদ না থাকলে — তৃতীয় লাল।
 * - "ঠিক" উত্তরে বা একই নিয়ম দুবার বসলে — চতুর্থ লাল।
 */
final class ABoughtPhoneLosesWhatItsChecksTakeOffTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const OLD1 = '350000111155554';

    private Product $phone;

    private Customer $seller;

    private int $gradeId;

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
        // ⓘ নগদের সীমা উঁচু — অনুমোদন কেবল দরের কারণে আসে কি না দেখা
        app(SettingsService::class)->set('sales.buyback_cash_limit', '1000000');

        $till = app(CashTillService::class)->create(['name_en' => 'Counter D', 'name_bn' => 'কাউন্টার D', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');
        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');
        $this->putMoneyIn(Account::query()->findOrFail($till->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        UsedGrade::ensureFor();
        $this->gradeId = (int) UsedGrade::query()->where('code', 'B')->value('id');
        TradeInGuide::query()->updateOrCreate(['model_product_id' => $this->phone->id, 'grade_id' => $this->gradeId], ['price' => '33000']);

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->seller = Customer::query()->whereKeyNot($walkIn)->firstOrFail();

        $rules = app(TradeInDeductions::class);
        $rules->save(['check_key' => 'battery', 'battery_below' => 80, 'amount' => '1500']);
        $rules->save(['check_key' => 'battery', 'battery_below' => 60, 'amount' => '3000']);
        $rules->save(['check_key' => 'charger', 'answer' => 'none', 'amount' => '500']);
        $rules->save(['check_key' => 'screen', 'answer' => 'marks', 'amount' => '1000', 'is_active' => false]);
    }

    public function test_the_offer_is_the_guide_less_one_deduction_per_check(): void
    {
        $quote = app(TradeInDeductions::class)->quote($this->phone->id, $this->gradeId, $this->checks(['battery' => '55', 'charger' => 'none', 'screen' => 'marks']));

        // ⓘ ব্যাটারি ৫৫% — দুই ধাপই মেলে, কাটা যায় বড়টা (৩,০০০); পর্দার নিয়ম বন্ধ
        $this->assertSame('29500.0000', $quote['offer']);
        $this->assertCount(2, $quote['lines']);
        $this->assertSame('3000.0000', $quote['lines'][0]['amount']);
        $this->assertSame('500.0000', $quote['lines'][1]['amount']);

        $clean = app(TradeInDeductions::class)->quote($this->phone->id, $this->gradeId, $this->checks());
        $this->assertSame('33000.0000', $clean['offer']);
        $this->assertSame([], $clean['lines']);

        $this->getJson(route('sales.pos.buy_quote', ['product_id' => $this->phone->id, 'grade_id' => $this->gradeId,
            'checks' => $this->checks(['battery' => '75'])]))->assertOk()->assertJson(['offer' => '31500.0000', 'lines' => [['amount' => '1500.0000']]]);
    }

    public function test_paying_above_the_offer_asks_for_the_manager_even_under_the_guide(): void
    {
        // ⓘ ৩২,০০০ — গাইড (৩৩,০০০) আর সীমার ভিতরে, কিন্তু দর ৩১,৫০০ (ব্যাটারি ৭৫%)
        $this->post($this->url(), $this->buy(['price' => '32000', 'checks' => $this->checks(['battery' => '75'])]))
            ->assertSessionHasErrors('trade_in.approver_id');
        $this->assertSame(0, TradeIn::query()->count());

        // ⓘ দরের ভিতরে — PIN লাগে না
        $this->post($this->url(), $this->buy(['price' => '31500', 'checks' => $this->checks(['battery' => '75'])]))->assertSessionHasNoErrors();
        $this->assertSame(1, TradeIn::query()->count());
    }

    public function test_the_paper_keeps_the_days_offer_and_its_deductions(): void
    {
        $this->post($this->url(), $this->buy(['price' => '29000', 'checks' => $this->checks(['battery' => '70', 'charger' => 'none'])]))->assertSessionHasNoErrors();

        $trade = TradeIn::query()->sole();
        $this->assertSame(0, bccomp((string) $trade->offer_price, '31000', 2));
        $this->assertCount(2, (array) $trade->deductions);

        // ⓘ ছক পরে বদলালেও কাগজ বদলায় না
        TradeInDeduction::query()->update(['amount' => '9999']);
        $this->assertSame(0, bccomp((string) $trade->fresh()->offer_price, '31000', 2));
    }

    public function test_a_good_answer_or_a_second_same_rule_is_refused(): void
    {
        $this->post(route('pos.buy_deductions.store'), ['check_key' => 'screen', 'answer' => 'ok', 'amount' => '100'])->assertSessionHasErrors('answer');
        $this->post(route('pos.buy_deductions.store'), ['check_key' => 'charger', 'answer' => 'none', 'amount' => '700'])->assertSessionHasErrors('check_key');
        $this->post(route('pos.buy_deductions.store'), ['check_key' => 'battery', 'battery_below' => '150', 'amount' => '100'])->assertSessionHasErrors('battery_below');

        $this->post(route('pos.buy_deductions.store'), ['check_key' => 'box', 'answer' => 'no', 'amount' => '300'])->assertSessionHasNoErrors();
        $this->get(route('pos.buy_deductions'))->assertOk()->assertSee(__('sales::trade_in.check.box'));
        $this->assertSame(5, TradeInDeduction::query()->count());
    }

    /**
     * ⭐ বদলেও একই ছক — বদলের ছয় প্রশ্নের উত্তর পুরনো কেনার ভাষায় বুঝে দর কষে সার্ভার, আর দরের বেশি দামে অনুমোদন চায়।
     */
    public function test_a_swap_uses_the_same_rules_in_its_own_words(): void
    {
        $swap = ['screen' => 'ok', 'body' => 'ok', 'battery' => '55', 'camera' => 'ok', 'charging' => 'ok', 'box' => 'box'];

        $this->assertSame(['screen' => 'ok', 'body' => 'ok', 'camera' => 'ok', 'ports' => 'ok', 'battery' => '55', 'box' => 'yes', 'charger' => 'none'],
            TradeInDeductions::answersOf($swap));

        // ⓘ ব্যাটারি ৫৫% → −৩,০০০; "শুধু বাক্স" → চার্জার নেই −৫০০
        $quote = app(TradeInDeductions::class)->quote($this->phone->id, $this->gradeId, $swap);
        $this->assertSame('29500.0000', $quote['offer']);

        $in = ['product_id' => $this->phone->id, 'grade_id' => $this->gradeId, 'checks' => $swap];
        $service = app(\App\Modules\Sales\Services\TradeInService::class);
        $this->assertNotNull($service->approvalReason($in + ['price' => '30000'], null, true), '⛔ বদলে দরের বেশি দামে অনুমোদন চাইল না');
        $this->assertNull($service->approvalReason($in + ['price' => '29500'], null, true));

        // ⓘ পুরনো কেনার উত্তর যেমন ছিল তেমনই
        $buy = $this->checks(['charger' => 'cable']);
        $this->assertSame($buy, TradeInDeductions::answersOf($buy));
    }

    private function url(): string
    {
        return route('sales.pos.buy_back', ['counter' => 1]);
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private function buy(array $over = []): array
    {
        return ['customer_id' => $this->seller->id, 'trade_in' => array_merge([
            'product_id' => $this->phone->id,
            'imei' => self::OLD1,
            'grade_id' => $this->gradeId,
            'price' => '15000',
            'nid' => '1990123456789',
            'declared' => '1',
            'data_wiped' => '1',
            'neir_checked' => '1',
            'checks' => $this->checks(),
        ], $over), 'photos' => ['nid' => UploadedFile::fake()->image('nid.jpg', 640, 400)]];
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
}
