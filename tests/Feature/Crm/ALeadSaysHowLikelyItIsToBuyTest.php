<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\LeadChanceRow;
use App\Modules\Crm\Models\LeadModel;
use App\Modules\Crm\Services\LeadChance;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ লিডের সম্ভাবনা — কোম্পানির নিজের জেতা/হারা লিড থেকে শেখা (CRM ফাঁক-তালিকা: predictive lead scoring, ১৮ ডিসেম্বর ২০২৬).
 *
 * - ইতিহাস কম (৫টার কম জেতা বা হারা) — কোনো সংখ্যা নয়, পুরনো সংখ্যাও সরে।
 * - জেতাদের মতো লিড উঁচু, হারাদের মতো লিড নিচু; কেন — সবচেয়ে বড় টান।
 * - বন্ধ লিডের সংখ্যা সরে; লিডের পাতায় সংখ্যা দেখায়।
 */
final class ALeadSaysHowLikelyItIsToBuyTest extends TestCase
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
        $this->actingAs($this->owner);
        Lead::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->update(['status' => Lead::NEW]);
    }

    private function lead(string $source, bool $budget, string $status, int $i): Lead
    {
        $lead = app(LeadService::class)->create(['name' => "Lead {$source} {$i}", 'phone' => '0171'.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT),
            'source' => $source], $this->owner);
        $lead->forceFill(['status' => $status, 'has_budget' => $budget])->save();

        return $lead;
    }

    public function test_too_little_history_gives_no_number(): void
    {
        foreach (range(1, 4) as $i) {
            $this->lead('referral', true, Lead::CONVERTED, $i);
            $this->lead('walk_in', false, Lead::LOST, 100 + $i);
        }

        $this->assertSame(0, app(LeadChance::class)->run($this->company->id));
        $model = LeadModel::query()->sole();
        $this->assertNull($model->weights);
        $this->assertSame(0, LeadChanceRow::query()->count());
    }

    public function test_leads_like_the_won_ones_rank_high_and_say_why(): void
    {
        foreach (range(1, 8) as $i) {
            $this->lead('referral', true, Lead::CONVERTED, $i);
            $this->lead('walk_in', false, Lead::LOST, 100 + $i);
        }
        $warm = $this->lead('referral', true, Lead::NEW, 201);
        $cold = $this->lead('walk_in', false, Lead::CONTACTED, 202);

        $this->assertGreaterThanOrEqual(2, app(LeadChance::class)->run($this->company->id, CarbonImmutable::now()));
        $hi = LeadChanceRow::query()->where('lead_id', $warm->id)->sole();
        $lo = LeadChanceRow::query()->where('lead_id', $cold->id)->sole();
        $this->assertGreaterThan(70, $hi->chance);
        $this->assertLessThan(30, $lo->chance);
        $this->assertContains($hi->reasons[0]['feature'], ['source', 'budget']);
        $this->assertGreaterThan(0, $hi->reasons[0]['pull']);

        $this->get(route('sales.lead.show', $warm->id))->assertOk()->assertSee('data-lead-chance', false)->assertSee($hi->chance.'%');

        /* বন্ধ লিডের সংখ্যা সরে */
        $warm->forceFill(['status' => Lead::LOST])->save();
        app(LeadChance::class)->run($this->company->id);
        $this->assertSame(0, LeadChanceRow::query()->where('lead_id', $warm->id)->count());
    }
}
