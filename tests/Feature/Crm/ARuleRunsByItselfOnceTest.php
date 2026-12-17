<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\WorkflowRun;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Crm\Services\Workflows;
use App\Modules\Sales\Models\Lead;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ CRM বাড়তি অংশ — নিয়মে চলা কাজ (১৭ ডিসেম্বর ২০২৬): ঘটনা, জানা শর্ত, জানা কাজ; একটা নিয়ম একটা জিনিসে একবার;
 * কোনো কাজ আটকালে সেই নিয়ম পুরো ফিরে যায় আর কারণ খাতায় থাকে — আসল কাজ থামে না।
 */
final class ARuleRunsByItselfOnceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private User $owner;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->agent = User::factory()->create(['email' => 'agent@rules.test', 'is_active' => true]);
    }

    public function test_a_rule_takes_only_known_conditions_and_actions(): void
    {
        $rules = app(Workflows::class);
        foreach ([
            ['ticket.created', [['field' => 'password', 'op' => 'eq', 'value' => 'x']], [['type' => 'set_priority', 'priority' => 'high']]],
            ['ticket.created', [], [['type' => 'run_php', 'code' => 'exit']]],
            ['lead.created', [], [['type' => 'set_priority', 'priority' => 'high']]],
            ['ticket.created', [], [['type' => 'send_sms', 'text' => 'Hi']]],
            ['ticket.created', [], []],
            ['order.deleted', [], [['type' => 'create_todo', 'subject' => 'x', 'days' => 1]]],
        ] as [$trigger, $conditions, $actions]) {
            try {
                $rules->save($this->company->id, 'Bad', $trigger, $conditions, $actions);
                $this->fail("{$trigger} with a bad part was saved");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_urgent_word_raises_the_complaint_hands_it_over_and_texts_the_customer_once(): void
    {
        $rules = app(Workflows::class);
        $rules->save($this->company->id, 'Fire is urgent', 'ticket.created',
            [['field' => 'subject', 'op' => 'contains', 'value' => 'fire'], ['field' => 'channel', 'op' => 'in', 'value' => ['phone', 'whatsapp']]],
            [['type' => 'set_priority', 'priority' => 'urgent'], ['type' => 'assign_user', 'user_id' => $this->agent->id],
                ['type' => 'send_sms', 'purpose' => 'service', 'text' => 'We got {ticket} — help is coming.']]);

        $desk = app(TicketDesk::class);
        $hot = $desk->open($this->company->id, ['branch_id' => $this->branchId, 'contact_mobile' => '01711000777', 'subject' => 'Smoke and FIRE in the fridge'], $this->owner->id);
        $calm = $desk->open($this->company->id, ['branch_id' => $this->branchId, 'contact_mobile' => '01711000778', 'subject' => 'Door squeaks'], $this->owner->id);

        $this->assertSame('urgent', $hot->priority);
        $this->assertSame($this->agent->id, (int) $hot->assignee_user_id);
        $sms = SmsOutbox::query()->where('source', 'crm_workflow')->sole();
        $this->assertSame('01711000777', $sms->phone);
        $this->assertSame('We got '.$hot->ticket_no.' — help is coming.', $sms->body);
        $this->assertSame('normal', $calm->priority);
        $this->assertSame('skipped', WorkflowRun::query()->where('subject_id', $calm->id)->value('status'));

        $this->assertSame(0, $rules->fire('ticket.created', Ticket::acrossDealers()->findOrFail($hot->id)), 'once per complaint');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'crm_workflow')->count());
    }

    public function test_a_failing_action_undoes_its_rule_and_the_lead_still_comes_in(): void
    {
        $rules = app(Workflows::class);
        $rules->save($this->company->id, 'Web leads get a call', 'lead.created', [['field' => 'source', 'op' => 'eq', 'value' => 'web_form']],
            [['type' => 'create_todo', 'subject' => 'Call the web lead', 'days' => 0, 'user_id' => $this->agent->id]]);
        $broken = $rules->save($this->company->id, 'Hand over', 'lead.created', [],
            [['type' => 'assign_user', 'user_id' => $this->agent->id], ['type' => 'create_todo', 'subject' => 'x', 'days' => 1, 'user_id' => $this->agent->id]]);
        $this->agent->forceFill(['is_active' => false])->save();
        $broken->forceFill(['actions' => [['type' => 'assign_user', 'user_id' => $this->agent->id], ['type' => 'add_mark', 'mark_id' => 999999]]])->save();

        $form = app(WebForms::class)->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Site', 'owner_user_id' => $this->owner->id]);
        $entry = app(WebForms::class)->submit($form->token, ['name' => 'Karim', 'phone' => '01811000999']);

        $lead = Lead::query()->withoutGlobalScopes()->findOrFail($entry->lead_id);
        $this->assertSame(1, Activity::query()->withoutGlobalScopes()->where('lead_id', $lead->id)->where('subject', 'Call the web lead')->count());
        $this->assertNotSame($this->agent->id, (int) $lead->fresh()->owner_user_id, 'the failed rule\'s hand-over went back with it');
        $failed = WorkflowRun::query()->where('workflow_id', $broken->id)->sole();
        $this->assertSame('failed', $failed->status);
        $this->assertNotEmpty($failed->detail['error']);
    }
}
