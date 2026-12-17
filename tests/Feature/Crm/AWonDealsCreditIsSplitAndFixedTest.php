<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\DealCredit;
use App\Modules\Crm\Models\OpportunitySplit;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Crm\Services\DealCredits;
use App\Modules\Crm\Services\WonDeals;
use App\Modules\Crm\Support\PaisaSplit;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Services\SalesQuotationService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM C7 — জেতা চুক্তির কৃতিত্বের ভাগ ([[DealCredits]], [[DealCreditController]])।
 *
 * ⓘ যা ধরে: তিন ভাগে (৩৩.৩৩/৩৩.৩৩/৩৩.৩৪) কৃতিত্বের যোগ ঠিক চুক্তির মূল্য, এক পয়সাও এদিক-ওদিক নয়; জেতার পরে দলের ভাগ
 *   বদলালেও পুরনো চুক্তির কৃতিত্ব বদলায় না; দুইবার জমালে একবারই; ভাগ না থাকলে বিক্রয়কর্মী, সুযোগ না থাকলে যিনি জিতিয়েছেন;
 *   পর্দায় কেবল-দেখার মানুষ নিজের সারিই দেখেন, অন্যের নাম নয়; চাবি ছাড়া ৪০৩।
 */
final class AWonDealsCreditIsSplitAndFixedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $stage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->stage = DB::table('sal_opportunity_stages')->insertGetId([
            'company_id' => $this->company->id, 'code' => 'DC-OPEN', 'name_en' => 'DC open', 'probability' => 60,
            'is_won' => false, 'is_lost' => false, 'is_active' => true, 'sort_order' => 91, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function deal(?int $opportunity, ?int $by, string $rate = '100.0000'): WonDeal
    {
        $product = Product::query()->orderBy('id')->firstOrFail();
        $service = app(SalesQuotationService::class);
        $draft = $service->create([
            'customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail()->id,
            'trx_date' => now()->toDateString(), 'valid_until' => now()->addDays(10)->toDateString(), 'header_discount' => '0',
        ], [['product_id' => $product->id, 'qty' => '1', 'rate' => $rate]]);
        $quotation = $service->accept($service->markSent($service->submit($draft)));

        return app(WonDeals::class)->win($quotation, $opportunity, $by);
    }

    private function opportunity(?int $seller): int
    {
        return DB::table('sal_opportunities')->insertGetId([
            'public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.Str::random(6),
            'title' => 'Deal', 'stage_id' => $this->stage, 'estimated_value' => '100', 'probability' => 60,
            'expected_close_date' => now()->toDateString(), 'closed_at' => null, 'salesperson_user_id' => $seller,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_three_shares_add_up_to_the_deal_to_the_paisa_and_stay_fixed_after_the_team_changes(): void
    {
        [$a, $b, $c] = [$this->person([]), $this->person([]), $this->person([])];
        $opportunity = $this->opportunity($a->id);
        foreach ([[$a, '33.33'], [$b, '33.33'], [$c, '33.34']] as [$user, $pct]) {
            OpportunitySplit::query()->create(['company_id' => $this->company->id, 'opportunity_id' => $opportunity, 'user_id' => $user->id, 'share_pct' => $pct]);
        }

        $deal = $this->deal($opportunity, null, '100.0100');
        $credits = DealCredit::query()->where('won_deal_id', $deal->id)->pluck('credit_paisa', 'user_id');
        $this->assertCount(3, $credits);
        $this->assertSame(PaisaSplit::paisa((string) $deal->total), (int) $credits->sum(), 'the shares do not add up to the deal');

        OpportunitySplit::query()->where('opportunity_id', $opportunity)->delete();
        OpportunitySplit::query()->create(['company_id' => $this->company->id, 'opportunity_id' => $opportunity, 'user_id' => $a->id, 'share_pct' => '100']);
        $this->assertSame(0, app(DealCredits::class)->freeze($deal), 'a won deal was credited twice');
        $this->assertEquals($credits->all(), DealCredit::query()->where('won_deal_id', $deal->id)->pluck('credit_paisa', 'user_id')->all(), 'old credit moved with the new team');
    }

    public function test_without_splits_the_seller_and_without_an_opportunity_the_winner_and_otherwise_nobody(): void
    {
        $seller = $this->person([]);
        $winner = $this->person([]);
        $one = $this->deal($this->opportunity($seller->id), null);
        $two = $this->deal(null, $winner->id);
        $three = $this->deal(null, null);

        $this->assertSame([$seller->id], DealCredit::query()->where('won_deal_id', $one->id)->pluck('user_id')->all());
        $this->assertSame([$winner->id], DealCredit::query()->where('won_deal_id', $two->id)->pluck('user_id')->all());
        $this->assertSame(0, DealCredit::query()->where('won_deal_id', $three->id)->count());

        $month = app(DealCredits::class)->month($this->company->id, CarbonImmutable::now());
        $this->assertEqualsWithDelta(PaisaSplit::paisa((string) $three->total) / 100, $month['unassigned'], 0.001);
    }

    public function test_a_viewer_sees_only_their_own_credit_and_no_key_means_no_page(): void
    {
        $viewer = $this->person(['crm.credit.view'], 'Credit Viewer');
        $other = $this->person([], 'Someone Else');
        $this->deal(null, $viewer->id);
        $this->deal(null, $other->id);

        $this->actingAs($viewer);
        $this->get(route('crm.credit.index'))->assertOk()->assertSee('Credit Viewer')->assertDontSee('Someone Else')
            ->assertDontSee(__('crm::credit.unassigned'));

        $this->actingAs($this->person(['crm.credit.view', 'crm.credit.manage']));
        $this->get(route('crm.credit.index'))->assertOk()->assertSee('Credit Viewer')->assertSee('Someone Else');

        $this->actingAs($this->person([]));
        $this->get(route('crm.credit.index'))->assertForbidden();
    }

    /** @param list<string> $keys */
    private function person(array $keys, ?string $name = null): User
    {
        $user = User::factory()->create(['name' => $name ?? 'P '.Str::random(5), 'is_active' => true,
            'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
