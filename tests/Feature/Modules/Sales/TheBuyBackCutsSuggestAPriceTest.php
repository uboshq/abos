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
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Support\BuyBackChecks;
use App\Modules\Sales\Support\BuyBackCuts;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ পুরনো কেনার অবস্থার কাটা — নমুনা-v2 s4: "ব্যাটারি 80%-এর নিচে −৳1,500", "চার্জার নেই −৳500", দোকান দেবে ৳31,000
 *   (CO, ১৯ ডিসেম্বর ২০২৬; [[BuyBackCuts]])।
 *
 * ভাঙার উপায়:
 * - [[BuyBackCuts::for()]] যোগ ভুল করলে, শতাংশ দরের ওপর না ধরলে, বা শূন্যের নিচে নামালে — যোগের পরীক্ষা লাল।
 * - সেটিংস শূন্যে কিছু কাটলে বা PIN চাইলে — "আগের মতো" পরীক্ষা লাল।
 * - [[TradeInService::fillEvidence()]] প্রস্তাবিত দাম না রাখলে, বা ক্যাশিয়ারের দামের ওপর লিখে দিলে — বদলের পরীক্ষা লাল।
 * - [[TradeInService::approvalReason()]] দর ধরে, প্রস্তাবিত দাম নয় — প্রস্তাবিতের বেশি দিলেও PIN না চাইলে লাল।
 */
final class TheBuyBackCutsSuggestAPriceTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const OLD1 = '350000111144443';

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
        // ⓘ নমুনা s4-এর দর — ৳33,000; নগদের সীমা ৳50,000, তাই PIN লাগে কেবল প্রস্তাবিত দামের বেশি দিলে
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->updateOrCreate(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId], ['price' => '33000']);
        }

        $this->walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->seller = Customer::query()->whereKeyNot($this->walkIn)->firstOrFail();
    }

    public function test_the_cuts_add_up_like_the_sample_and_never_go_below_zero(): void
    {
        $this->cuts(['charger_cable' => '500', 'battery_low' => '1500', 'screen_marks' => '10%', 'body_dent' => '5%']);
        $s4 = $this->checks(['battery' => '79', 'charger' => 'cable']);

        $cuts = BuyBackCuts::for($s4, '33000.0000');
        $this->assertSame(['battery_low', 'charger_cable'], array_column($cuts['lines'], 'rule'), 'নমুনার দুটো কাটাই আসেনি');
        $this->assertSame(0, bccomp($cuts['total'], '2000', 4));
        $this->assertSame(0, bccomp((string) $cuts['suggested'], '31000', 4), 'দোকান দেবে ৳31,000 হয়নি');
        $this->assertStringContainsString('80', $cuts['lines'][0]['label'], 'ব্যাটারির লেখায় সীমা নেই');

        // ⓘ শতাংশ দরের ওপর — 5% of 33000 = 1650
        $dent = BuyBackCuts::for($this->checks(['body' => 'dent']), '33000.0000');
        $this->assertSame(0, bccomp($dent['total'], '1650', 4), 'শতাংশের কাটা দরের ওপর নয়');

        // ⓘ ব্যাটারি সীমার ঠিক ওপরে — কাটা নেই
        $this->assertSame([], BuyBackCuts::for($this->checks(['battery' => '80']), '33000.0000')['lines']);

        // ⛔ কাটা দরের বেশি — প্রস্তাবিত দাম শূন্য, ঋণাত্মক নয়
        $this->assertSame(0, bccomp((string) BuyBackCuts::for($s4, '1000.0000')['suggested'], '0', 4));

        // ⓘ ভুল লেখা বা ১০০%-এর বেশি — নিয়ম বন্ধ ধরা হয়
        $this->cuts(['charger_cable' => 'abc', 'battery_low' => '150%']);
        $this->assertSame([], BuyBackCuts::active());
    }

    public function test_with_every_cut_at_zero_the_buy_is_as_before(): void
    {
        $this->assertSame([], BuyBackCuts::active(), 'ডিফল্টে কোনো কাটা চালু');

        $this->post($this->url(), $this->buy(['price' => '33000', 'checks' => $this->checks(['battery' => '60', 'charger' => 'none'])]))
            ->assertSessionHasNoErrors();

        $trade = TradeIn::query()->sole();
        $this->assertSame(0, bccomp((string) $trade->price, '33000', 2));
        $this->assertSame(0, bccomp((string) $trade->suggested_price, '33000', 2), 'কাটা ছাড়া প্রস্তাবিত দাম = দর নয়');
        $this->assertSame([], $trade->price_cuts);
        $this->assertNull($trade->approved_by, 'দরের সমান দামে PIN চাওয়া হলো — আগের নিয়ম বদলেছে');
    }

    public function test_the_clerk_may_set_the_price_and_the_suggested_one_stays_beside_it(): void
    {
        $this->cuts(['charger_cable' => '500', 'battery_low' => '1500']);

        $this->post($this->url(), $this->buy(['price' => '30500', 'checks' => $this->checks(['battery' => '79', 'charger' => 'cable'])]))
            ->assertSessionHasNoErrors();

        $trade = TradeIn::query()->sole();
        $this->assertSame(0, bccomp((string) $trade->price, '30500', 2), 'ক্যাশিয়ারের দাম বদলে গেছে');
        $this->assertSame(0, bccomp((string) $trade->suggested_price, '31000', 2), 'প্রস্তাবিত দাম পাশে জমা নেই');
        $this->assertSame(['battery_low', 'charger_cable'], array_column((array) $trade->price_cuts, 'rule'));
    }

    public function test_above_the_suggested_price_a_manager_must_agree(): void
    {
        $this->cuts(['charger_cable' => '500', 'battery_low' => '1500']);

        // ⓘ দর ৳33,000-এর ভেতরে, কিন্তু প্রস্তাবিত ৳31,000-এর বেশি — PIN ছাড়া কেনা হয় না
        $this->post($this->url(), $this->buy(['price' => '32000', 'checks' => $this->checks(['battery' => '79', 'charger' => 'cable'])]))
            ->assertSessionHasErrors('trade_in.approver_id');

        $this->assertSame(0, TradeIn::query()->count(), '⛔ কাটার পরের দামের বেশি দিয়ে একা কেনা হলো');
    }

    public function test_the_counter_gets_the_rules_it_shows(): void
    {
        $this->cuts(['charger_cable' => '500', 'body_dent' => '5%']);

        $counter = BuyBackCuts::forCounter();
        $this->assertSame(80, $counter['battery_below']);
        $this->assertSame(['body_dent', 'charger_cable'], array_keys($counter['rules']));
        $this->assertSame('charger', $counter['rules']['charger_cable']['q']);
        $this->assertSame('cable', $counter['rules']['charger_cable']['a']);
        $this->assertSame(0, bccomp((string) $counter['rules']['body_dent']['pct'], '5', 4));
        $this->assertNull($counter['rules']['body_dent']['fixed']);
    }

    /**
     * @param  array<string, string>  $rules
     */
    private function cuts(array $rules): void
    {
        foreach (array_keys(BuyBackCuts::RULES) as $rule) {
            app(SettingsService::class)->set(BuyBackCuts::settingKey($rule), $rules[$rule] ?? '0');
        }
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
            'ask_phone' => '0',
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

}
