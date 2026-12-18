<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\WorkflowRun;
use App\Modules\Crm\Models\WorkflowWait;
use App\Modules\Crm\Services\Workflows;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৭ — নিয়মে অপেক্ষার ধাপ ([[Workflows::wake()]])।
 *
 * ⛔ যা ধরে: অপেক্ষার নিয়ম সাথে সাথে কিছু করে না; সময়ের আগে ঘড়ি কিছু করে না; সময় হলে শর্ত তখনো সত্য হলে কাজ,
 *   না হলে "no_longer"; নিয়ম বন্ধ হলে "workflow_off"; একবারই চলে; অপেক্ষা ০–৯০ দিন।
 */
final class ARuleWaitsAndLooksAgainTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function lead(string $name): Lead
    {
        $lead = app(LeadService::class)->create(['name' => $name, 'phone' => '0171'.random_int(1000000, 9999999), 'source' => 'other',
            'status' => Lead::NEW, 'owner_user_id' => $this->owner->id, 'branch_id' => $this->branchId], $this->owner);
        app(Workflows::class)->fire('lead.created', $lead);

        return $lead;
    }

    public function test_after_three_days_only_the_lead_still_new_gets_a_call_task(): void
    {
        $rule = app(Workflows::class)->save($this->company->id, 'Still new after 3 days', 'lead.created',
            [['field' => 'status', 'op' => 'eq', 'value' => Lead::NEW]],
            [['type' => 'create_todo', 'subject' => 'Nobody called yet', 'days' => 0]], $this->owner->id, null, 3);

        $quiet = $this->lead('Quiet Lead');
        $called = $this->lead('Called Lead');
        $this->assertSame(2, WorkflowWait::query()->where('workflow_id', $rule->id)->count());
        $this->assertSame(0, WorkflowRun::query()->where('workflow_id', $rule->id)->count(), 'nothing happens at once');
        $this->assertSame(0, Activity::query()->withoutGlobalScopes()->where('subject', 'Nobody called yet')->count());

        DB::table('sal_leads')->where('id', $called->id)->update(['status' => Lead::CONTACTED]);
        $desk = app(Workflows::class);
        $this->assertSame(0, $desk->wake($this->company->id, CarbonImmutable::now()->addDays(2)), 'too early');

        $this->assertSame(1, $desk->wake($this->company->id, CarbonImmutable::now()->addDays(3)->addMinutes(5)));
        $this->assertSame(1, Activity::query()->withoutGlobalScopes()->where('subject', 'Nobody called yet')->where('lead_id', $quiet->id)->count());
        $this->assertSame('done', WorkflowRun::query()->where('workflow_id', $rule->id)->where('subject_id', $quiet->id)->value('status'));
        $skip = WorkflowRun::query()->where('workflow_id', $rule->id)->where('subject_id', $called->id)->sole();
        $this->assertSame(['skipped', 'no_longer'], [$skip->status, $skip->detail['why'] ?? null]);
        $this->assertSame(0, WorkflowWait::query()->count());

        /* ⓘ একবারই — আবার জাগালে বা আবার ঘটনা ঘটলে কিছু নয় */
        $this->assertSame(0, $desk->wake($this->company->id, CarbonImmutable::now()->addDays(4)));
        $desk->fire('lead.created', $quiet->fresh());
        $this->assertSame(0, WorkflowWait::query()->count());
        $this->assertSame(1, Activity::query()->withoutGlobalScopes()->where('subject', 'Nobody called yet')->count());
    }

    public function test_a_rule_switched_off_while_waiting_does_nothing_and_the_wait_is_bounded(): void
    {
        $rule = app(Workflows::class)->save($this->company->id, 'Wait a week', 'lead.created', [],
            [['type' => 'create_todo', 'subject' => 'Week later', 'days' => 0]], $this->owner->id, null, 7);
        $lead = $this->lead('Week Lead');
        $rule->forceFill(['is_active' => false])->save();

        app(Workflows::class)->wake($this->company->id, CarbonImmutable::now()->addDays(8));
        $run = WorkflowRun::query()->where('workflow_id', $rule->id)->where('subject_id', $lead->id)->sole();
        $this->assertSame(['skipped', 'workflow_off'], [$run->status, $run->detail['why'] ?? null]);
        $this->assertSame(0, Activity::query()->withoutGlobalScopes()->where('subject', 'Week later')->count());

        $this->expectException(InvalidArgumentException::class);
        app(Workflows::class)->save($this->company->id, 'Too long', 'lead.created', [],
            [['type' => 'create_todo', 'subject' => 'x', 'days' => 0]], $this->owner->id, null, 91);
    }

    /* ⛔ রিভিউ (abos-64) ১ — অন্যজন আগেই অপেক্ষা বসালে দ্বিতীয় ঘটনা ভাঙে না, একটাই সারি থাকে */
    public function test_a_second_event_racing_in_does_not_break_the_save(): void
    {
        $rule = app(Workflows::class)->save($this->company->id, 'Race', 'lead.created', [],
            [['type' => 'create_todo', 'subject' => 'Race task', 'days' => 0]], $this->owner->id, null, 2);
        $lead = $this->lead('Race Lead');
        $this->assertSame(1, WorkflowWait::query()->where('workflow_id', $rule->id)->count());

        /* ⓘ আবার ঘটনা — একটাই সারি থাকে। ⚠️ সত্যিকারের একসাথে আসা (দুজনেই "নেই" দেখা) একক টেস্টে গড়া যায় না;
         *   সেই পথে unique-এর ধাক্কা fire() গিলে ফেলে ([[Workflows::fire()]]) — কোড পড়ে দেখা। */
        app(Workflows::class)->fire('lead.created', $lead->fresh());
        $this->assertSame(1, WorkflowWait::query()->where('workflow_id', $rule->id)->count());
    }
}
