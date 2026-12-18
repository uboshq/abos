<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\DeskMember;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketEscalation;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Crm\Models\TicketRoute;
use App\Modules\Crm\Services\CustomerTimeline;
use App\Modules\Crm\Services\SlaWatch;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\TicketRouting;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C3: অভিযোগের ঘড়ি, উপরে তোলা, দেরির সিঁড়ি, কার হাতে যাবে, CSAT (১৬ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ঘটনাগুলো NEXUS-এর CrmTickets / CrmSlaWatch-এর নিয়ম থেকে — ABOS-এর নিজের মডেলে নতুন করে লেখা।
 */
final class AComplaintHasAClockAndALadderTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private CarbonImmutable $t0;

    /** @var list<User> */
    private array $team = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        if ($this->customer->branch_id === null) {
            $this->customer->forceFill(['branch_id' => $this->company->defaultBranch()?->id])->saveQuietly();
        }
        foreach (['ana', 'bilu', 'lead'] as $n) {
            $this->team[] = User::factory()->create(['email' => "{$n}@desk.test", 'is_active' => true]);
        }
        $this->t0 = CarbonImmutable::parse('2026-12-16 10:00:00');
        CarbonImmutable::setTestNow($this->t0);
        \Illuminate\Support\Carbon::setTestNow($this->t0);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $shift): void
    {
        $now = $this->t0->modify($shift);
        CarbonImmutable::setTestNow($now);
        \Illuminate\Support\Carbon::setTestNow($now);
    }

    private function open(array $data = []): Ticket
    {
        return app(TicketDesk::class)->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'Bill CRM-T-1 is wrong', ...$data]);
    }

    public function test_a_ticket_gets_its_number_branch_and_both_due_times_from_the_starting_hours_or_the_company_own(): void
    {
        $a = $this->open(['priority' => 'high']);
        $this->assertSame('TKT-000001', $a->ticket_no);
        $this->assertSame((int) $this->customer->branch_id, (int) $a->branch_id);
        $this->assertTrue($this->t0->addHours(4)->equalTo($a->first_response_due));
        $this->assertTrue($this->t0->addHours(24)->equalTo($a->resolve_due));

        app(TicketDesk::class)->saveHours($this->company->id, ['high' => [2, 12]]);
        $b = $this->open(['priority' => 'high']);
        $this->assertSame('TKT-000002', $b->ticket_no);
        $this->assertTrue($this->t0->addHours(2)->equalTo($b->first_response_due));

        $this->expectException(InvalidArgumentException::class);
        app(TicketDesk::class)->saveHours($this->company->id, ['low' => [48, 24]]);
    }

    public function test_a_ticket_needs_a_customer_or_a_mobile_and_never_takes_a_customer_of_another_branch(): void
    {
        $walkIn = app(TicketDesk::class)->open($this->company->id, [
            'branch_id' => $this->customer->branch_id, 'contact_mobile' => '01811000222', 'subject' => 'Where is my parcel',
        ]);
        $this->assertNull($walkIn->customer_id);

        $other = DB::table('branches')->where('company_id', $this->company->id)->where('id', '!=', $this->customer->branch_id)->value('id')
            ?? DB::table('branches')->insertGetId(['company_id' => $this->company->id, 'code' => 'CRM-B2', 'name_en' => 'Second branch', 'created_at' => now(), 'updated_at' => now()]);
        try {
            $this->open(['branch_id' => $other]);
            $this->fail('A customer of one branch opened a ticket in another.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, Ticket::query()->count());
        }

        $this->expectException(InvalidArgumentException::class);
        app(TicketDesk::class)->open($this->company->id, ['branch_id' => $this->customer->branch_id, 'subject' => 'Nobody']);
    }

    public function test_the_first_customer_reply_stops_the_first_answer_clock_but_an_internal_note_does_not(): void
    {
        $t = $this->open();
        $desk = app(TicketDesk::class);
        $this->at('+1 hour');
        $desk->reply($t, 'Checking the bill', true);
        $this->assertNull($t->fresh()->first_responded_at);
        $this->assertSame('open', $t->fresh()->status);

        $this->at('+2 hours');
        $desk->reply($t->fresh(), 'We are fixing it today', false);
        $fresh = $t->fresh();
        $this->assertSame('in_progress', $fresh->status);
        $this->assertTrue($this->t0->addHours(2)->equalTo($fresh->first_responded_at));

        $this->expectException(LogicException::class);
        TicketMessage::query()->firstOrFail()->update(['body' => 'changed']);
    }

    public function test_a_new_priority_restarts_its_clock_from_when_the_ticket_was_written(): void
    {
        $t = $this->open(['priority' => 'low']);
        $this->at('+5 hours');
        $t = app(TicketDesk::class)->change($t, ['priority' => 'urgent']);
        $this->assertTrue($this->t0->addHour()->equalTo($t->first_response_due));
        $this->assertTrue($this->t0->addHours(8)->equalTo($t->resolve_due));
        $this->assertTrue(TicketDesk::breached($t, CarbonImmutable::now()));
    }

    public function test_satisfaction_comes_only_after_resolution_and_a_closed_ticket_takes_no_reply(): void
    {
        $t = $this->open();
        $desk = app(TicketDesk::class);
        try {
            $desk->change($t, ['csat_score' => 5]);
            $this->fail('Satisfaction was taken on an open ticket.');
        } catch (LogicException) {
        }
        $t = $desk->change($t, ['status' => 'resolved', 'csat_score' => 4]);
        $this->assertSame(4, $t->csat_score);
        $this->assertNotNull($t->resolved_at);

        $t = $desk->change($t, ['status' => 'closed']);
        $this->expectException(LogicException::class);
        $desk->reply($t, 'one more thing', false);
    }

    public function test_a_late_open_ticket_goes_up_one_priority_once_and_urgent_stays_urgent(): void
    {
        $normal = $this->open();
        $urgent = $this->open(['priority' => 'urgent']);
        $desk = app(TicketDesk::class);

        $this->at('+30 minutes');
        $this->assertSame(0, $desk->escalate($this->company->id));

        $this->at('+9 hours');
        $this->assertSame(2, $desk->escalate($this->company->id));
        $this->assertSame('high', $normal->fresh()->priority);
        $this->assertSame('urgent', $urgent->fresh()->priority);
        $this->assertNotNull($urgent->fresh()->escalated_at);
        $this->assertSame(0, $desk->escalate($this->company->id));
    }

    public function test_the_ladder_warns_the_holder_then_tells_the_lead_then_the_supervisor_each_step_once(): void
    {
        [$ana, , $lead] = $this->team;
        $boss = User::query()->where('email', 'owner@abos.test')->value('id');
        DeskSetting::query()->create(['company_id' => $this->company->id, 'warn_percent' => 75, 'supervisor_user_id' => $boss]);
        DeskMember::query()->create(['company_id' => $this->company->id, 'user_id' => $ana->id, 'lead_user_id' => $lead->id, 'capacity' => 5]);
        $t = $this->open(['assignee_user_id' => $ana->id]); // normal: 8 h answer, 72 h resolve
        $watch = app(SlaWatch::class);

        $this->at('+5 hours');
        $this->assertSame(0, $watch->watch($this->company->id));
        $this->at('+6 hours');
        $this->assertSame(1, $watch->watch($this->company->id));
        $this->assertSame([$ana->id], TicketEscalation::query()->where('level', 'warning')->value('told_user_ids'));

        $this->at('+73 hours'); // both late at once: each still taken once
        $this->assertSame(2, $watch->watch($this->company->id));
        $this->assertSame([$lead->id], TicketEscalation::query()->where('level', 'first_answer_late')->value('told_user_ids'));
        $this->assertEqualsCanonicalizing([(int) $boss, $lead->id], TicketEscalation::query()->where('level', 'resolution_late')->value('told_user_ids'));
        $this->assertSame(0, $watch->watch($this->company->id));
        $this->assertSame(3, TicketEscalation::query()->where('ticket_id', $t->id)->count());
    }

    public function test_an_unnamed_ticket_goes_to_the_least_loaded_member_with_room_and_waits_once_when_nobody_has_room(): void
    {
        [$ana, $bilu] = $this->team;
        DeskMember::query()->create(['company_id' => $this->company->id, 'user_id' => $ana->id, 'capacity' => 1]);
        DeskMember::query()->create(['company_id' => $this->company->id, 'user_id' => $bilu->id, 'capacity' => 1]);

        $first = $this->open();
        $second = $this->open();
        $this->assertEqualsCanonicalizing([$ana->id, $bilu->id], [(int) $first->assignee_user_id, (int) $second->assignee_user_id]);

        $third = $this->open();
        $this->assertNull($third->assignee_user_id);
        app(TicketRouting::class)->route($this->company->id);
        $this->assertSame(1, TicketRoute::query()->where('ticket_id', $third->id)->where('kind', 'waiting')->count());

        app(TicketDesk::class)->change($first->fresh(), ['status' => 'resolved']);
        $this->assertSame(1, app(TicketRouting::class)->route($this->company->id));
        $this->assertSame((int) $first->assignee_user_id, (int) $third->fresh()->assignee_user_id);

        $bilu->forceFill(['is_active' => false])->save();
        $this->expectException(InvalidArgumentException::class);
        app(TicketRouting::class)->byHand($third->fresh(), $bilu->id);
    }

    public function test_the_customer_timeline_shows_the_complaint(): void
    {
        $t = $this->open();
        $rows = app(CustomerTimeline::class)->for($this->customer)->where('kind', 'ticket');
        $this->assertSame([$t->ticket_no], $rows->pluck('documentNo')->values()->all());
    }
}
