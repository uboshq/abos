<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\SalesQuotas;
use App\Core\Services\NoSalesQuotas;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Models\SalesTarget;
use App\Modules\Sales\Services\SalesTargetService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৫ — পূর্বাভাসের পাশে বিক্রয়কর্মীর লক্ষ্য আর বিলের অর্জন ([[SalesQuotas]], [[SalesTargetQuotas]])।
 *
 * ⓘ যা ধরে: লক্ষ্য পাতায় আসে; শাখার দেয়ালে অন্য শাখার লক্ষ্য গোনা হয় না; অর্জন শাখা ধরে ভাগ করলে যোগফল সব-শাখার সমান
 *   (শাখাহীন বিল বাদে); বিক্রি বন্ধ হলে ঘরগুলোই নেই।
 */
final class AForecastStandsBesideQuotaAndWhatWasBilledTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, null);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
    }

    private function target(User $user, ?int $branchId, string $amount): void
    {
        SalesTarget::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $branchId, 'user_id' => $user->id,
            'month' => now()->startOfMonth()->toDateString(), 'amount' => $amount, 'created_by' => $this->boss->id]);
    }

    public function test_the_quota_shows_beside_the_forecast(): void
    {
        $seller = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        SalesTarget::query()->where('user_id', $seller->id)->forMonth(now())->delete();
        $this->target($seller, (int) $this->company->defaultBranch()->id, '123456');

        $this->get(route('crm.forecast.index'))->assertOk()
            ->assertSee(__('crm::forecast.quota'))->assertSee('data-quota', false)
            ->assertSee('data-forecast-row="'.$seller->id.'"', false);
    }

    public function test_another_branchs_quota_is_not_counted_behind_the_wall(): void
    {
        $seller = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        SalesTarget::query()->forMonth(now())->delete();
        $branches = Branch::query()->where('company_id', $this->company->id)->orderBy('id')->limit(2)->pluck('id')->all();
        $this->assertCount(2, $branches, 'the demo company needs two branches');
        $this->target($seller, (int) $branches[0], '1000');

        $month = now()->startOfMonth()->toDateString();
        $quotas = app(SalesQuotas::class);
        $this->assertSame('1000.0000', $quotas->month($month, [(int) $branches[0]])[$seller->id]['quota']);
        $this->assertNull($quotas->month($month, [(int) $branches[1]])[$seller->id]['quota'] ?? null);
    }

    public function test_achieved_split_by_branch_adds_up_to_all_branches(): void
    {
        $home = (int) $this->company->defaultBranch()->id;
        DB::table('sal_invoices')->where('company_id', $this->company->id)->whereNull('branch_id')->update(['branch_id' => $home]);
        DB::table('sal_returns')->where('company_id', $this->company->id)->whereNull('branch_id')->update(['branch_id' => $home]);

        /* ⓘ ডেমোর নিজের বিলের তারিখ জুড়ে — এই মাসে ডেমোর বিল না-ও থাকতে পারে, তখন লুপ কিছুই মাপত না (rt21v2: "no assertions") */
        $first = Carbon::parse((string) (DB::table('sal_invoices')->where('company_id', $this->company->id)->min('trx_date') ?? now()->toDateString()))->startOfMonth();
        $last = Carbon::parse((string) (DB::table('sal_invoices')->where('company_id', $this->company->id)->max('trx_date') ?? now()->toDateString()))->endOfMonth();
        $service = app(SalesTargetService::class);
        $all = $service->achievedByUser($first, $last);

        $sum = [];
        foreach (Branch::query()->where('company_id', $this->company->id)->pluck('id') as $id) {
            foreach ($service->achievedByUser($first, $last, [(int) $id]) as $user => $amount) {
                $sum[$user] = bcadd($sum[$user] ?? '0', (string) $amount, 4);
            }
        }
        $ids = array_map('intval', array_keys($all));
        $split = array_map('intval', array_keys($sum));
        sort($ids);
        sort($split);
        $this->assertSame($ids, $split, 'the branches name the same sellers as all branches');
        foreach ($all as $user => $amount) {
            $this->assertSame(0, bccomp((string) $amount, $sum[$user] ?? '0', 4), 'user '.$user);
        }
    }

    public function test_with_sales_off_there_are_no_quota_columns(): void
    {
        $this->app->bind(SalesQuotas::class, NoSalesQuotas::class);
        $this->get(route('crm.forecast.index'))->assertOk()->assertDontSee('data-quota', false);
    }
}
