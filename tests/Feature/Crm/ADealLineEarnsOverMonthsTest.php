<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\DealLines;
use App\Core\Services\NoDealLines;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\RevenueSchedule;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৭ — সুযোগের সারির আয়ের কিস্তি ([[RevenueSchedules]], [[DealLines]])।
 *
 * ⓘ যা ধরে: ১০০ টাকা তিন মাসে 33.34 + 33.33 + 33.33 (যোগ ঠিক); আবার বসালে আগেরটা মুছে নতুন; মাসের ছবিতে খোলা ঘরে;
 *   হারা সুযোগে কিস্তি নয়; বিক্রয় বন্ধ হলে সুযোগের পাতা ৪০৪।
 */
final class ADealLineEarnsOverMonthsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        foreach (['crm.revenue.view', 'crm.revenue.manage'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->owner->givePermissionTo(['crm.revenue.view', 'crm.revenue.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    /** @return array{0: int, 1: int} সুযোগ, সারি */
    private function deal(string $no, bool $lost = false): array
    {
        $stage = DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => 'RS-'.$no, 'name_en' => 'RS '.$no,
            'probability' => 40, 'is_won' => false, 'is_lost' => $lost, 'is_active' => true, 'sort_order' => 96, 'created_at' => now(), 'updated_at' => now()]);
        $deal = DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.$no,
            'title' => 'Yearly service '.$no, 'stage_id' => $stage, 'estimated_value' => '100', 'probability' => 40, 'salesperson_user_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now()]);
        $line = DB::table('sal_opportunity_lines')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'opportunity_id' => $deal,
            'product_id' => DB::table('inv_products')->where('company_id', $this->company->id)->value('id'), 'qty' => '1', 'value' => '100.0000',
            'created_at' => now(), 'updated_at' => now()]);

        return [$deal, $line];
    }

    public function test_a_line_is_spread_to_the_paisa_and_shows_in_the_months_ahead(): void
    {
        [$deal, $line] = $this->deal('RS1');
        $start = now()->startOfMonth()->format('Y-m');

        $this->get(route('crm.revenue.show', $deal))->assertOk()->assertSee('OP-RS1');
        $this->post(route('crm.revenue.plan', $deal), ['line_id' => $line, 'start' => $start, 'months' => 6])->assertSessionHasNoErrors();
        $this->post(route('crm.revenue.plan', $deal), ['line_id' => $line, 'start' => $start, 'months' => 3])->assertSessionHasNoErrors();

        $amounts = RevenueSchedule::query()->where('line_id', $line)->orderBy('month')->pluck('amount')->map(fn ($a) => (string) $a)->all();
        $this->assertSame(['33.3400', '33.3300', '33.3300'], $amounts);

        $this->get(route('crm.revenue.index'))->assertOk()->assertSee('OP-RS1')->assertSee('100.00');
        $this->post(route('crm.revenue.find'), ['document_no' => 'OP-RS1'])->assertRedirect(route('crm.revenue.show', $deal));
    }

    public function test_a_lost_deal_takes_no_schedule_and_sales_off_hides_the_deal(): void
    {
        [$deal, $line] = $this->deal('RS2', lost: true);

        $this->post(route('crm.revenue.plan', $deal), ['line_id' => $line, 'start' => now()->format('Y-m'), 'months' => 3])->assertSessionHasErrors('months');
        $this->assertSame(0, RevenueSchedule::query()->where('line_id', $line)->count());

        $this->app->instance(DealLines::class, new NoDealLines);
        $this->get(route('crm.revenue.show', $deal))->assertNotFound();
    }
}
