<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ForecastCall;
use App\Modules\Crm\Models\ForecastCategory;
use App\Modules\Crm\Models\ForecastFinal;
use App\Modules\Crm\Models\OpportunitySplit;
use App\Modules\Crm\Services\Forecasts;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM C6 — বিক্রির পূর্বাভাসের পর্দা বাইরের দিক থেকে ([[ForecastController]])।
 *
 * ⓘ যা ধরে: কেবল-দেখার কর্মী নিজের সারিই দেখেন, অন্যের নামে অনুমান দিতে পারেন না (৪০৩, কিছু লেখা হয় না); ম্যানেজার অন্যেরটা
 *   বদলান কেবল কারণসহ; চলতি মাস তালা হয় না, শেষ হওয়া মাস একবার — তারপর অনুমান ফেরে আর পর্দায় ফর্ম নেই; ধাপের শ্রেণি কেবল
 *   manage চাবিতে; আর ভাগের টাকা পয়সায় মেলে — তিন ভাগের যোগ ঠিক মূল্যের সমান, এক পয়সাও এদিক-ওদিক নয়।
 */
final class TheForecastOpensOnScreenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    private User $rep;

    private User $other;

    private int $open;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
        $this->rep = $this->person(['crm.forecast.view'], 'Rep Rahim');
        $this->other = $this->person(['crm.forecast.view'], 'Other Karim');
        $this->open = DB::table('sal_opportunity_stages')->insertGetId([
            'company_id' => $this->company->id, 'code' => 'FCS-OPEN', 'name_en' => 'FCS open', 'probability' => 60,
            'is_won' => false, 'is_lost' => false, 'is_active' => true, 'sort_order' => 90, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function opportunity(string $value, int $rep): int
    {
        return DB::table('sal_opportunities')->insertGetId([
            'public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.Str::random(6),
            'title' => 'Deal '.$value, 'stage_id' => $this->open, 'estimated_value' => $value, 'probability' => 60,
            'expected_close_date' => now()->startOfMonth()->addDays(10)->toDateString(), 'closed_at' => null, 'salesperson_user_id' => $rep,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_rep_sees_only_their_own_row_and_cannot_call_for_someone_else(): void
    {
        $this->opportunity('1000', $this->rep->id);
        $this->opportunity('2000', $this->other->id);
        $this->actingAs($this->rep);

        $this->get(route('crm.forecast.index'))->assertOk()->assertSee('Rep Rahim')->assertDontSee('Other Karim')
            ->assertDontSee(route('crm.forecast.lock'), false);

        $this->post(route('crm.forecast.call'), ['month' => now()->format('Y-m'), 'amount' => '900', 'category' => 'commit'])->assertSessionHasNoErrors();
        $this->post(route('crm.forecast.call'), ['month' => now()->format('Y-m'), 'amount' => '1', 'category' => 'commit',
            'subject_user_id' => $this->other->id, 'reason' => 'x'])->assertForbidden();
        $this->post(route('crm.forecast.lock'), ['month' => now()->subMonth()->format('Y-m')])->assertForbidden();
        $this->get(route('crm.forecast.categories'))->assertForbidden();

        $this->assertSame(1, ForecastCall::query()->count());
        $this->assertSame((int) $this->rep->id, (int) ForecastCall::query()->firstOrFail()->subject_user_id);
    }

    public function test_the_manager_changes_a_call_only_with_a_reason_and_sees_everyone(): void
    {
        $this->opportunity('1000', $this->rep->id);
        $this->opportunity('2000', $this->other->id);

        $this->get(route('crm.forecast.index'))->assertOk()->assertSee('Rep Rahim')->assertSee('Other Karim');

        $call = ['month' => now()->format('Y-m'), 'amount' => '800', 'category' => 'commit', 'subject_user_id' => $this->rep->id];
        $this->post(route('crm.forecast.call'), $call)->assertSessionHasErrors('reason');
        $this->assertSame(0, ForecastCall::query()->count());

        $this->post(route('crm.forecast.call'), $call + ['reason' => 'The order slips'])->assertSessionHasNoErrors();
        $this->assertSame('The order slips', ForecastCall::query()->firstOrFail()->reason);
    }

    public function test_only_an_ended_month_locks_once_and_then_calls_stop(): void
    {
        $this->post(route('crm.forecast.lock'), ['month' => now()->format('Y-m')])->assertSessionHasErrors('month');
        $this->assertSame(0, ForecastFinal::query()->count());

        $last = now()->subMonthNoOverflow()->format('Y-m');
        $this->actingAs($this->rep);
        $this->post(route('crm.forecast.call'), ['month' => $last, 'amount' => '500', 'category' => 'commit'])->assertSessionHasNoErrors();

        $this->actingAs($this->boss);
        $this->post(route('crm.forecast.lock'), ['month' => $last])->assertSessionHasNoErrors();
        $this->assertSame('500.00', (string) ForecastFinal::query()->where('user_id', $this->rep->id)->firstOrFail()->final_amount);

        $this->post(route('crm.forecast.call'), ['month' => $last, 'amount' => '9', 'category' => 'commit'])->assertSessionHasErrors('amount');
        $this->get(route('crm.forecast.index', ['month' => $last]))->assertOk()
            ->assertSee('data-forecast-locked', false)->assertDontSee(route('crm.forecast.call'), false);
    }

    public function test_stage_categories_are_set_and_cleared_by_the_manager(): void
    {
        $this->get(route('crm.forecast.categories'))->assertOk()->assertSee('FCS open');

        $this->post(route('crm.forecast.categories.save'), ['category' => [$this->open => 'commit']])->assertSessionHasNoErrors();
        $this->assertSame('commit', ForecastCategory::query()->where('stage_id', $this->open)->value('category'));

        $this->post(route('crm.forecast.categories.save'), ['category' => [$this->open => '']])->assertSessionHasNoErrors();
        $this->assertFalse(ForecastCategory::query()->where('stage_id', $this->open)->exists(), '⛔ "নিজে থেকে" বাছলেও আগের শ্রেণি থেকে গেল।');
    }

    public function test_three_shares_add_up_to_the_deal_to_the_paisa(): void
    {
        $deal = $this->opportunity('1000.01', $this->rep->id);
        foreach ([[$this->rep->id, '33.33'], [$this->other->id, '33.33'], [$this->boss->id, '33.34']] as [$user, $pct]) {
            OpportunitySplit::query()->create(['company_id' => $this->company->id, 'opportunity_id' => $deal, 'user_id' => $user, 'share_pct' => $pct]);
        }

        $month = app(Forecasts::class)->month($this->company->id, CarbonImmutable::now());
        $total = array_sum(array_map(fn (array $row) => (int) round($row['best_case'] * 100), $month));

        $this->assertSame(100001, $total, '⛔ ভাগের যোগ মূল্যের সমান নয় — পয়সা হারাল বা বাড়ল।');
    }

    /** @param  list<string>  $keys */
    private function person(array $keys, string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
