<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\StageMove;
use App\Modules\Crm\Services\PipelineInspection;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM সপ্তম তালিকা ৬ — ধাপের বয়স: প্রতিটা খোলা ধাপে এখন কতগুলো সুযোগ, কত দিন ধরে ([[PipelineInspection]])।
 * ⓘ ধাপে ঢোকা = শেষ ধাপ-বদল; বদল না থাকলে তৈরির দিন। জেতা সুযোগ গোনায় নেই।
 */
final class EachStageTellsHowLongItsDealsHaveSatTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_deals_are_aged_from_their_last_stage_move(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($boss);
        app(OpportunityService::class)->ensureStages();
        Opportunity::query()->delete();

        $stages = DB::table('sal_opportunity_stages')->where('company_id', $company->id);
        $open = (int) (clone $stages)->where('is_won', false)->where('is_lost', false)->orderBy('sort_order')->orderBy('id')->value('id');
        $won = (int) (clone $stages)->where('is_won', true)->value('id');
        $customer = (int) Customer::query()->value('id');

        $deal = function (string $no, int $stage, int $madeDaysAgo, ?int $movedDaysAgo) use ($company, $boss, $customer): void {
            $d = Opportunity::query()->forceCreate([
                'company_id' => $company->id, 'document_no' => $no, 'title' => $no, 'customer_id' => $customer,
                'salesperson_user_id' => $boss->id, 'stage_id' => $stage, 'estimated_value' => '1000.0000', 'probability' => 50,
                'created_by' => $boss->id,
            ]);
            $d->forceFill(['created_at' => now()->subDays($madeDaysAgo)])->saveQuietly();
            if ($movedDaysAgo !== null) {
                StageMove::query()->forceCreate(['company_id' => $company->id, 'opportunity_id' => $d->id, 'to_stage_id' => $stage,
                    'moved_by' => $boss->id, 'moved_at' => now()->subDays($movedDaysAgo)]);
            }
        };
        $deal('AGE-A', $open, 100, 3);     // came in 3 days ago, though made long ago
        $deal('AGE-B', $open, 45, null);   // never moved — aged from when it was made
        $deal('AGE-C', $open, 200, 90);
        $deal('AGE-D', $won, 10, 5);       // won — not an open stage

        $found = app(PipelineInspection::class)->inspect($boss, CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today());
        $row = collect($found['age']['rows'])->firstWhere('count', 3);

        $this->assertNotNull($row, 'the three open deals sit in their one stage');
        $this->assertSame(3, $found['age']['count']);
        $this->assertSame('3000.0000', $found['age']['value']);
        $this->assertSame(['d7' => 1, 'd30' => 0, 'd60' => 1, 'older' => 1], $row['bands']);
        $this->assertSame(90, $row['oldest']);
        $this->assertSame(46, $row['avg_days']);   // (3 + 45 + 90) / 3

        $this->get(route('crm.pipeline.inspect'))->assertOk()
            ->assertSee('data-stage-age', false)
            ->assertSee('data-stage-age-count>3<', false);
    }
}
