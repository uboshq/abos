<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\StageMove;
use App\Modules\Crm\Services\PipelineInspection;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২১ — পাইপলাইন পরিদর্শন ([[PipelineInspection]], [[PipelineFacts]])।
 *
 * ⛔ যা ধরে: মূল্য আর শেষ-তারিখের বদল অডিট থেকে আসে (আগে → পরে, পিছোল কি না); ধাপের গতি (ঢোকা, বেরোনো, গড় দিন,
 *   এগোনো বনাম হারা); শেষ-তারিখ পেরোনো খোলা সুযোগ; টাকা লেখা হিসেবে, float নয়।
 */
final class ThePipelineShowsWhatChangedTest extends TestCase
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
        Permission::findOrCreate('crm.pipeline.inspect', 'web');
        $this->owner->givePermissionTo('crm.pipeline.inspect');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    private function stage(string $code, int $order, bool $lost = false): int
    {
        return DB::table('sal_opportunity_stages')->insertGetId(['company_id' => $this->company->id, 'code' => $code, 'name_en' => 'Stage '.$code,
            'probability' => 40, 'is_won' => false, 'is_lost' => $lost, 'is_active' => true, 'sort_order' => $order, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function deal(string $no, int $stage, string $value, string $closeOn): int
    {
        return DB::table('sal_opportunities')->insertGetId(['public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.$no,
            'title' => 'Deal '.$no, 'stage_id' => $stage, 'estimated_value' => $value, 'probability' => 40, 'expected_close_date' => $closeOn,
            'salesperson_user_id' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function moved(int $deal, ?int $from, int $to, int $days): void
    {
        StageMove::query()->create(['company_id' => $this->company->id, 'opportunity_id' => $deal, 'from_stage_id' => $from, 'to_stage_id' => $to,
            'moved_by' => $this->owner->id, 'moved_at' => now(), 'days_in_from' => $days]);
    }

    public function test_changes_speed_and_risk_are_shown(): void
    {
        $a = $this->stage('PIA', 91);
        $b = $this->stage('PIB', 92);
        $lost = $this->stage('PIX', 99, true);
        $today = CarbonImmutable::today();

        $first = $this->deal('PI1', $b, '100.00', $today->addDays(10)->toDateString());
        $second = $this->deal('PI2', $lost, '50.00', $today->addDays(5)->toDateString());
        $this->deal('PI3', $a, '70.00', $today->subDay()->toDateString());

        /* ⓘ আসল পথ — মডেলের বদল অডিটে ঘর-বদল লেখে */
        Opportunity::query()->findOrFail($first)->update(['estimated_value' => '80.00', 'expected_close_date' => $today->addDays(30)->toDateString()]);
        $this->moved($first, $a, $b, 4);
        $this->moved($second, $a, $lost, 2);

        $found = app(PipelineInspection::class)->inspect($this->owner, $today->subDays(6), $today);

        $one = collect($found['deals'])->firstWhere('document_no', 'OP-PI1');
        $this->assertNotNull($one);
        $this->assertSame('-20.00', $one['value_change']);
        $this->assertSame('pushed', $one['close_way']);
        $this->assertSame(1, $found['totals']['pushed']);
        $this->assertSame(1, $found['totals']['down']);

        $speed = collect($found['velocity'])->firstWhere('stage', 'Stage PIA');
        $this->assertSame(2, $speed['left']);
        $this->assertSame(1, $speed['forward']);
        $this->assertSame(1, $speed['lost']);
        $this->assertSame(3, $speed['avg_days']);
        $this->assertSame(50, $speed['rate']);

        $this->assertContains('OP-PI3', array_column($found['overdue'], 'document_no'));
        $this->assertNotContains('OP-PI2', array_column($found['overdue'], 'document_no'));
        $this->assertIsString($found['totals']['open_value']);

        $this->get(route('crm.pipeline.inspect'))->assertOk()->assertSee('OP-PI1')->assertSee(__('crm::pipeline.pushed'))->assertSee('OP-PI3');
    }

    public function test_a_period_runs_at_most_a_quarter_and_needs_the_key(): void
    {
        $this->get(route('crm.pipeline.inspect', ['from' => '2020-01-01', 'to' => now()->toDateString()]))->assertOk()
            ->assertSee(now()->subDays(92)->toDateString());

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($clerk)->get(route('crm.pipeline.inspect'))->assertForbidden();
    }
}
