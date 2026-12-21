<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Services\NoCustomerSalesFilters;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\OutletBoard;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\Location;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৩ — দোকানের CRM ([[OutletBoard]], [[OutletController]])।
 *
 * ⛔ যা ধরে: চুপ দোকান সেটিংয়ের দিন ধরে (দিন বদলালে তালিকা বদলায়); বাকির তালিকা বড়টা আগে; "এলাকায় চলে, এই দোকান রাখে না"
 *   শতাংশ সেটিং ধরে — ৬৬% এলাকার দোকান কেনে, ৫০%-এ ধরা পড়ে, ৭০%-এ পড়ে না; তিনটা সেটিং বাঁধা (ডিফল্ট ৩০/৯০/৫০, সীমার বাইরে নয়);
 *   Sales বন্ধ হলে মিথ্যা শূন্য নয়; চাবি ছাড়া পাতা নয়, নিয়ম বদলাতে আলাদা চাবি।
 */
final class AShopIsSeenForWhatItSkipsTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private int $branch;

    /** @var list<int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->homeTheDemoCustomers($this->company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $area = Location::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch, 'code' => 'OUT-AREA',
            'name_en' => 'Mirpur', 'level' => Location::AREA, 'is_active' => true]);
        $this->ids = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('branch_id', $this->branch)
            ->where('is_active', true)->orderBy('id')->limit(3)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(3, $this->ids, 'the demo needs three shops in the main branch');
        Customer::query()->withoutGlobalScopes()->whereIn('id', $this->ids)->update(['location_id' => $area->id]);
    }

    private function fakeSales(): void
    {
        [$a, $b, $c] = $this->ids;
        $this->app->instance(CustomerSalesFilters::class, new class($a, $b, $c) implements CustomerSalesFilters
        {
            public function __construct(private readonly int $a, private readonly int $b, private readonly int $c) {}

            public function salesTotal(string $from, string $to): ?Builder { return null; }

            public function boughtBetween(Builder $customers, string $from, string $to): Builder { return $customers; }

            public function noOverdueBill(Builder $customers): Builder { return $customers; }

            public function billsBetween(string $from, string $to): ?array { return null; }

            public function topBuyers(string $from, string $to, int $limit): ?array { return null; }

            public function overdueByCustomer(string $today, ?array $customerIds = null): ?array
            {
                return [['customer_id' => $this->b, 'bills' => 3, 'amount' => '9000.0000'], ['customer_id' => $this->a, 'bills' => 1, 'amount' => '500.0000']];
            }

            public function categoriesBought(string $from, string $to, array $customerIds = []): ?array
            {
                $row = fn (int $id, int $cat, string $name) => ['customer_id' => $id, 'category_id' => $cat, 'name_en' => $name, 'name_bn' => null, 'amount' => '100.0000'];

                return [$row($this->a, 901, 'Paint'), $row($this->b, 901, 'Paint'), $row($this->c, 902, 'Cement'),
                    $row($this->a, 902, 'Cement'), $row($this->b, 902, 'Cement')];
            }

            public function lastBoughtInCategory(int $categoryId, string $from, string $to): ?array { return null; }

            public function monthsBought(string $from, string $to): ?array { return null; }

            public function lastBought(string $from, string $to, array $customerIds = []): ?array
            {
                $today = CarbonImmutable::today();

                return [['customer_id' => $this->a, 'last_on' => $today->subDays(45)->toDateString()],
                    ['customer_id' => $this->b, 'last_on' => $today->subDays(10)->toDateString()],
                    ['customer_id' => $this->c, 'last_on' => $today->subDays(200)->toDateString()]];
            }
        });
    }

    public function test_the_three_rules_have_their_defaults_and_bounds(): void
    {
        $board = app(OutletBoard::class);
        $this->assertSame(30, $board->setting('crm.outlet.quiet_days'));
        $this->assertSame(90, $board->setting('crm.outlet.gap_days'));
        $this->assertSame(50, $board->setting('crm.outlet.gap_pct'));
        $this->assertSame(['crm.outlet.quiet_days' => [30, 7, 365], 'crm.outlet.gap_days' => [90, 30, 365], 'crm.outlet.gap_pct' => [50, 10, 100]], OutletBoard::SETTINGS);

        $this->expectException(\InvalidArgumentException::class);
        $board->save(['crm.outlet.quiet_days' => 3, 'crm.outlet.gap_days' => 90, 'crm.outlet.gap_pct' => 50]);
    }

    public function test_quiet_shops_follow_the_days_setting_longest_first(): void
    {
        $this->fakeSales();
        [$a, $b, $c] = $this->ids;
        $board = app(OutletBoard::class)->build();
        $this->assertSame([$c, $a], array_column($board['quiet'], 'customer_id'));
        $this->assertSame(200, $board['quiet'][0]['days']);

        app(SettingsService::class)->set('crm.outlet.quiet_days', 60);
        $this->assertSame([$c], array_column(app(OutletBoard::class)->build()['quiet'], 'customer_id'));
    }

    public function test_most_overdue_comes_first(): void
    {
        $this->fakeSales();
        [$a, $b] = $this->ids;
        $this->assertSame([$b, $a], array_column(app(OutletBoard::class)->build()['dues'], 'customer_id'));
    }

    public function test_the_area_rule_follows_the_percent_setting(): void
    {
        $this->fakeSales();
        [, , $c] = $this->ids;
        /* ⓘ এলাকার তিন দোকানের দুটো (৬৬%) Paint কেনে, C কেনে না; Cement তিনজনই কেনে — ফাঁক নেই */
        $gaps = app(OutletBoard::class)->build()['gaps'];
        $this->assertSame([['customer_id' => $c, 'category_id' => 901, 'pct' => 66]],
            array_map(fn ($g) => ['customer_id' => $g['customer_id'], 'category_id' => $g['category_id'], 'pct' => $g['pct']], $gaps));

        app(SettingsService::class)->set('crm.outlet.gap_pct', 70);
        $this->assertSame([], app(OutletBoard::class)->build()['gaps']);
    }

    public function test_with_sales_off_the_page_says_so(): void
    {
        $this->app->instance(CustomerSalesFilters::class, new NoCustomerSalesFilters);
        $this->assertFalse(app(OutletBoard::class)->build()['on']);
        $this->get(route('crm.outlet.index'))->assertOk()->assertSee(__('crm::outlet.sales_off'));
    }

    public function test_the_page_shows_the_reasons_and_needs_its_keys(): void
    {
        $this->fakeSales();
        $this->get(route('crm.outlet.index', ['view' => 'gaps']))->assertOk()
            ->assertSee(__('crm::outlet.why_gap', ['pct' => 66, 'area' => 'Mirpur', 'category' => 'Paint']))
            ->assertSee('data-outlet-totals', false);

        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.outlet.view', 'crm.outlet.manage', 'customer.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo(['crm.outlet.view', 'customer.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user->fresh())->get(route('crm.outlet.index'))->assertOk();
        $this->actingAs($user->fresh())->post(route('crm.outlet.settings'), ['crm_outlet_quiet_days' => 40, 'crm_outlet_gap_days' => 90, 'crm_outlet_gap_pct' => 50])
            ->assertForbidden();
        $user->revokePermissionTo('crm.outlet.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user->fresh())->get(route('crm.outlet.index'))->assertForbidden();
    }
}
