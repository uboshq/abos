<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\Workflow;
use App\Modules\Crm\Models\WorkflowRun;
use App\Modules\Crm\Services\TicketDesk;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ নিয়মের ছক পর্দায় (CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬) — ইঞ্জিন একই [[Workflows]]।
 *
 * - ঘটনা আগে, তারপর সেই ঘটনার ঘরগুলোই শর্তে; ফাঁকা সারি বাদ, "যেকোনো একটা" কমায় ভাগ।
 * - বানানো নিয়ম আসল ঘটনায় চলে; বন্ধ করলে চলে না; চলার খাতা পর্দায়।
 * - অন্য কোম্পানির মানুষ বা ঘটনার বাইরের ঘর — ফেরত।
 */
final class ARuleIsBuiltOnTheScreenTest extends TestCase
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

    private function open(string $subject, string $mobile): Ticket
    {
        return app(TicketDesk::class)->open($this->company->id, ['branch_id' => $this->branchId, 'contact_mobile' => $mobile, 'subject' => $subject], $this->owner->id);
    }

    public function test_a_rule_made_on_the_screen_runs_on_the_real_event_and_stops_when_switched_off(): void
    {
        $this->get(route('crm.workflow.create'))->assertOk()->assertSee('name="trigger"', false)->assertDontSee('conditions[0][field]', false);
        $this->get(route('crm.workflow.create', ['trigger' => 'ticket.created']))->assertOk()
            ->assertSee('conditions[4][field]', false)->assertSee('actions[3][type]', false)->assertSee('actions[0][priority]', false);

        $this->post(route('crm.workflow.store'), [
            'name' => 'Fire is urgent', 'trigger' => 'ticket.created',
            'conditions' => [
                ['field' => 'subject', 'op' => 'contains', 'value' => 'fire'],
                ['field' => 'channel', 'op' => 'in', 'value' => 'phone, whatsapp, web'],
                ['field' => '', 'op' => '', 'value' => ''],
            ],
            'actions' => [
                ['type' => 'set_priority', 'priority' => 'urgent'],
                ['type' => '', 'subject' => 'ignored'],
            ],
        ])->assertRedirect(route('crm.workflow.index'));

        $rule = Workflow::query()->sole();
        $this->assertCount(2, $rule->conditions);
        $this->assertSame(['phone', 'whatsapp', 'web'], $rule->conditions[1]['value']);
        $this->assertSame([['type' => 'set_priority', 'priority' => 'urgent']], $rule->actions);

        $hot = $this->open('FIRE in the shop', '01711000901');
        $this->assertSame('urgent', $hot->fresh()->priority);
        $this->get(route('crm.workflow.index'))->assertOk()->assertSee('Fire is urgent');

        $this->post(route('crm.workflow.toggle', $rule->id))->assertRedirect();
        $this->assertFalse((bool) $rule->fresh()->is_active);
        $later = $this->open('Another fire', '01711000902');
        $this->assertNotSame('urgent', $later->fresh()->priority);
        $this->assertSame(0, WorkflowRun::query()->where('subject_id', $later->id)->count());

        $this->get(route('crm.workflow.edit', $rule->id))->assertOk()->assertSee('phone, whatsapp, web', false);
    }

    public function test_a_stranger_or_a_field_the_event_lacks_is_refused(): void
    {
        $stranger = User::factory()->create(['email' => 'stranger@else.test', 'is_active' => true]);

        $this->post(route('crm.workflow.store'), ['name' => 'Hand over', 'trigger' => 'lead.created',
            'actions' => [['type' => 'assign_user', 'user_id' => $stranger->id]]])->assertSessionHasErrors('actions');
        $this->post(route('crm.workflow.store'), ['name' => 'Bad field', 'trigger' => 'lead.created',
            'conditions' => [['field' => 'priority', 'op' => 'eq', 'value' => 'high']],
            'actions' => [['type' => 'create_todo', 'subject' => 'Call', 'days' => 1]]])->assertSessionHasErrors('actions');
        $this->post(route('crm.workflow.store'), ['name' => 'No step', 'trigger' => 'lead.created'])->assertSessionHasErrors('actions');

        $this->assertSame(0, Workflow::query()->count());
    }
}
