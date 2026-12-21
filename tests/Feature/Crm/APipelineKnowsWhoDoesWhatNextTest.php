<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\FollowupRun;
use App\Modules\Crm\Models\FollowupSequence;
use App\Modules\Crm\Models\FollowupStep;
use App\Modules\Crm\Models\ScoreRule;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\FollowUps;
use App\Modules\Crm\Services\LeadAssignment;
use App\Modules\Crm\Services\OpportunitySplits;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C2: লিডের স্কোর, কে পাবেন, কী কাজ, কার কৃতিত্ব, আর ফলো-আপ (১৬ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ঘটনাগুলো NEXUS-এর টেস্ট থেকে (nexus-kit/crm/tests/crm.md): ALeadGoesToTheRightPersonTest, ALeadComesInOnceTest,
 * AFollowUpRemembersItselfTest, ASaleBeforeItIsAnOrderTest — ABOS-এর নিজের মডেলে নতুন করে লেখা।
 */
final class APipelineKnowsWhoDoesWhatNextTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $actor;

    /** @var list<User> */
    private array $team = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actor = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->actor);
        foreach (['ana', 'bilu', 'chaya'] as $n) {
            $this->team[] = User::factory()->create(['email' => "{$n}@crm.test", 'is_active' => true]);
        }
    }

    private function lead(array $data = []): Lead
    {
        return app(LeadService::class)->create(['name' => 'Rahman Store', 'phone' => '01811000222', 'source' => 'referral', ...$data], $this->actor);
    }

    public function test_a_lead_scores_the_points_of_every_live_rule_it_meets_and_nothing_for_an_unknown_code(): void
    {
        foreach ([['HAS_MOBILE', 10], ['HAS_BUDGET', 20], ['BUYING_30_DAYS', 15], ['SOURCE_referral', 5], ['HAS_EMAIL', 7], ['NOT_A_RULE', 100]] as [$code, $pts]) {
            ScoreRule::query()->create(['code' => $code, 'name_en' => $code, 'points' => $pts]);
        }
        ScoreRule::query()->create(['code' => 'HAS_NEED', 'name_en' => 'Need', 'points' => 40, 'is_active' => false]);

        $lead = $this->lead(['has_budget' => true, 'has_need' => true, 'buying_within_days' => 20]);
        $this->assertSame(50, (int) $lead->fresh()->score, 'mobile 10 + budget 20 + 30 days 15 + referral 5; the switched-off need and the unknown code add nothing.');

        app(LeadService::class)->update($lead->fresh(), ['name' => 'Rahman Store', 'email' => 'r@shop.test', 'buying_within_days' => 60], $this->actor);
        $this->assertSame(42, (int) $lead->fresh()->score, 'Written again, scored again: the 30-day points go, the email points come.');
    }

    public function test_a_new_lead_nobody_was_named_for_goes_round_the_team_in_turn(): void
    {
        $rule = AssignmentRule::query()->create(['name' => 'Referrals', 'source' => 'referral', 'method' => 'round_robin', 'sort_order' => 1]);
        AssignmentRule::query()->create(['name' => 'Walk-ins', 'source' => 'walk_in', 'method' => 'one_person', 'sort_order' => 0]);
        foreach ($this->team as $i => $u) {
            AssignmentMember::query()->create(['rule_id' => $rule->id, 'user_id' => $u->id, 'sort_order' => $i]);
        }
        $this->team[1]->forceFill(['is_active' => false])->save();

        $owners = [];
        foreach (range(1, 3) as $n) {
            $owners[] = (int) $this->lead(['phone' => "0181100030{$n}"])->fresh()->owner_user_id;
        }
        $this->assertSame([$this->team[0]->id, $this->team[2]->id, $this->team[0]->id], $owners, 'In turn, and someone who can no longer sign in is passed over.');
        $this->assertSame($rule->id, (int) Lead::query()->latest('id')->value('assigned_by_rule_id'));

        $named = $this->lead(['phone' => '01811000399', 'owner_user_id' => $this->actor->id])->fresh();
        $this->assertSame($this->actor->id, (int) $named->owner_user_id, 'A lead given to someone by name keeps them.');

        $other = $this->lead(['phone' => '01811000398', 'source' => 'phone_call'])->fresh();
        $this->assertSame($this->actor->id, (int) $other->owner_user_id, 'No rule matches: the lead stays with whoever wrote it.');
        $this->assertNull($other->assigned_by_rule_id);
    }

    public function test_least_loaded_gives_the_lead_to_whoever_holds_the_fewest_open_ones(): void
    {
        $rule = AssignmentRule::query()->create(['name' => 'All', 'method' => 'least_loaded']);
        foreach ($this->team as $i => $u) {
            AssignmentMember::query()->create(['rule_id' => $rule->id, 'user_id' => $u->id, 'sort_order' => $i]);
        }
        $this->lead(['phone' => '01811000501', 'owner_user_id' => $this->actor->id])->forceFill(['owner_user_id' => $this->team[0]->id])->save();
        $this->lead(['phone' => '01811000502', 'owner_user_id' => $this->actor->id])->forceFill(['owner_user_id' => $this->team[1]->id])->save();
        $this->lead(['phone' => '01811000503', 'owner_user_id' => $this->actor->id])->forceFill(['owner_user_id' => $this->team[1]->id, 'status' => Lead::LOST])->save();

        $lead = $this->lead(['phone' => '01811000504'])->fresh();
        $this->assertSame($this->team[2]->id, (int) $lead->owner_user_id, 'Chaya holds none open; a lost lead is not a load.');

        $lead2 = $this->lead(['phone' => '01811000505'])->fresh();
        $this->assertSame($this->team[0]->id, (int) $lead2->owner_user_id, 'All hold one open: the tie goes to the first in turn.');
        $this->assertTrue(app(LeadAssignment::class)->place($lead2), 'Placing by hand says a rule placed it.');
    }

    public function test_an_activity_belongs_somewhere_finishes_once_and_my_day_lists_the_open_ones_oldest_first(): void
    {
        $acts = app(Activities::class);
        $lead = $this->lead();

        try {
            $acts->schedule(['kind' => 'call', 'subject' => 'Price', 'due_at' => now(), 'owner_user_id' => $this->actor->id, 'lead_id' => $lead->id]);
            $this->fail('A call without its direction was written.');
        } catch (InvalidArgumentException) {
        }
        try {
            $acts->schedule(['kind' => 'todo', 'subject' => 'Nothing', 'due_at' => now(), 'owner_user_id' => $this->actor->id]);
            $this->fail('An activity tied to nothing was written.');
        } catch (InvalidArgumentException) {
        }

        $late = $acts->schedule(['kind' => 'call', 'call_direction' => 'out', 'subject' => 'Call back', 'due_at' => now()->subDay(), 'owner_user_id' => $this->actor->id, 'lead_id' => $lead->id]);
        $today = $acts->schedule(['kind' => 'meeting', 'subject' => 'Visit shop', 'due_at' => now()->startOfDay()->addHours(15), 'owner_user_id' => $this->actor->id, 'lead_id' => $lead->id, 'call_direction' => 'in']);
        $acts->schedule(['kind' => 'todo', 'subject' => 'Next week', 'due_at' => now()->addWeek(), 'owner_user_id' => $this->actor->id, 'lead_id' => $lead->id]);
        $this->assertNull($today->call_direction, 'Only a call has a direction.');

        $this->assertSame([$late->id, $today->id], $acts->myDay($this->actor->id)->pluck('id')->all());

        $acts->complete($late, 'Will order Friday');
        $this->assertSame('done', $late->fresh()->status);
        $this->expectException(LogicException::class);
        $acts->complete($late->fresh(), 'Again');
    }

    public function test_the_credit_for_an_opportunity_is_shared_to_exactly_one_hundred(): void
    {
        app(\App\Modules\Sales\Services\OpportunityService::class)->ensureStages(); // ⓘ ধাপগুলো অলসভাবে বসে — ডেমো বীজে নেই (rt21v2)
        $stage = DB::table('sal_opportunity_stages')->where('company_id', $this->company->id)->value('id');
        $this->assertNotNull($stage, 'The company has opportunity stages.');
        $opp = Opportunity::query()->create(['document_no' => 'OPP-T1', 'title' => 'Bulk order', 'stage_id' => $stage]);
        $splits = app(OpportunitySplits::class);

        try {
            $splits->set($opp, [$this->team[0]->id => 60, $this->team[1]->id => 30]);
            $this->fail('Shares adding to 90% were kept.');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame([], $splits->of($opp), 'A refused split writes nothing.');

        $splits->set($opp, [$this->team[0]->id => 60, $this->team[1]->id => 40]);
        $splits->set($opp, [$this->team[2]->id => '100']);
        $this->assertSame([$this->team[2]->id => '100.00'], $splits->of($opp), 'A new split replaces the old one whole.');

        $splits->addCompetitor($opp, 'Walton', '95000');
        $splits->addCompetitor($opp, 'Walton', '93000');
        $this->assertSame(1, DB::table('crm_opportunity_competitors')->where('opportunity_id', $opp->id)->count());
    }

    public function test_a_follow_up_raises_each_step_on_its_day_and_stops_when_the_lead_is_won(): void
    {
        $seq = FollowupSequence::query()->create(['name' => 'New lead']);
        FollowupStep::query()->create(['sequence_id' => $seq->id, 'step_no' => 1, 'after_days' => 0, 'kind' => 'call', 'subject' => 'First call']);
        FollowupStep::query()->create(['sequence_id' => $seq->id, 'step_no' => 2, 'after_days' => 2, 'kind' => 'todo', 'subject' => 'Send price list']);
        FollowupStep::query()->create(['sequence_id' => $seq->id, 'step_no' => 3, 'after_days' => 5, 'kind' => 'visit', 'subject' => 'Visit']);
        $fu = app(FollowUps::class);
        $day0 = CarbonImmutable::parse('2027-12-01');

        $lead = $this->lead();
        $run = $fu->start($seq, $this->team[0]->id, lead: $lead, today: $day0);
        try {
            $fu->start($seq, $this->team[0]->id, lead: $lead, today: $day0);
            $this->fail('The same follow-up ran twice on one lead.');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame(1, $fu->runDue($day0));
        $this->assertSame(0, $fu->runDue($day0->addDay()), 'Nothing until step two is due.');
        $this->assertSame(1, $fu->runDue($day0->addDays(2)));
        $this->assertSame(['First call', 'Send price list'], Activity::query()->where('followup_run_id', $run->id)->orderBy('followup_step_no')->pluck('subject')->all());
        $this->assertSame($this->team[0]->id, (int) Activity::query()->where('followup_run_id', $run->id)->value('owner_user_id'));

        $lead->forceFill(['status' => Lead::CONVERTED])->save();
        $this->assertSame(0, $fu->runDue($day0->addDays(30)));
        $this->assertSame('stopped', FollowupRun::query()->find($run->id)->status, 'A won lead is not chased.');

        $other = $this->lead(['phone' => '01811000777']);
        $run2 = $fu->start($seq, $this->team[1]->id, lead: $other, today: $day0);
        $this->assertSame(3, $fu->runDue($day0->addDays(30)), 'A server that slept raises every missed step, in order.');
        $this->assertSame('done', FollowupRun::query()->find($run2->id)->status);
    }
}
