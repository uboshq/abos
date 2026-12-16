<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\ContractSetting;
use App\Modules\Crm\Models\ServiceContract;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\SurveySetting;
use App\Modules\Crm\Models\TicketEntitlement;
use App\Modules\Crm\Services\Knowledge;
use App\Modules\Crm\Services\ServiceContracts;
use App\Modules\Crm\Services\Surveys;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C3+ (আন্তর্জাতিক মানের ফাঁক, ১৬ ডিসেম্বর ২০২৬): সেবা চুক্তি ও নবায়ন, CSAT/NPS জরিপ, জ্ঞানভাণ্ডার।
 *
 * ⓘ নিয়মগুলো NEXUS-এর CrmContracts / CrmSurveys থেকে — ABOS-এর নিজের মডেলে নতুন করে লেখা।
 */
final class AContractASurveyAndAnAnswerKeptTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private User $agent;

    private CarbonImmutable $t0;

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
        $this->agent = User::factory()->create(['email' => 'agent@desk.test', 'is_active' => true]);
        $this->at('2026-12-16 10:00:00');
        $this->t0 = CarbonImmutable::now();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $when): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($when));
        Carbon::setTestNow(Carbon::parse($when));
    }

    private function contract(array $data = []): ServiceContract
    {
        $c = app(ServiceContracts::class)->draft($this->company->id, [
            'customer_id' => $this->customer->id, 'title' => 'AMC 2027', 'starts_on' => '2026-12-01', 'ends_on' => '2027-11-30',
            'value' => '12000', ...$data,
        ]);

        return app(ServiceContracts::class)->activate($c);
    }

    public function test_a_covered_ticket_runs_on_the_contract_hours_and_past_its_allowance_is_chargeable(): void
    {
        $c = $this->contract(['tickets_limit' => 1]);
        app(ServiceContracts::class)->setHours($c, ['normal' => [2, 12]]);
        $desk = app(TicketDesk::class);

        $first = $desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'AC not cooling']);
        $this->assertSame('covered', TicketEntitlement::query()->where('ticket_id', $first->id)->value('state'));
        $this->assertTrue($this->t0->addHours(2)->equalTo($first->first_response_due));
        $this->assertTrue($this->t0->addHours(12)->equalTo($first->resolve_due));

        $second = $desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'AC again']);
        $this->assertSame('exhausted', TicketEntitlement::query()->where('ticket_id', $second->id)->value('state'));

        $third = $desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'Fridge', 'outside_contract_reason' => 'Fridge is not in the AMC']);
        $entitlement = TicketEntitlement::query()->where('ticket_id', $third->id)->firstOrFail();
        $this->assertSame('overridden', $entitlement->state);
        $this->assertTrue($this->t0->addHours(8)->equalTo($third->first_response_due), 'outside the contract runs on the company hours');

        $this->expectException(LogicException::class);
        $entitlement->update(['state' => 'covered']);
    }

    public function test_a_contract_expires_after_its_end_and_a_renewal_is_drafted_once_with_its_uplift_and_hours(): void
    {
        ContractSetting::query()->create(['company_id' => $this->company->id, 'renew_days_before' => 30, 'renew_uplift_pct' => '10', 'draft_renewal' => false]);
        $renewing = $this->contract(['ends_on' => '2027-01-10', 'auto_renew' => true]);
        app(ServiceContracts::class)->setHours($renewing, ['urgent' => [1, 4]]);
        $quiet = $this->contract(['ends_on' => '2027-01-05']);
        $old = $this->contract(['starts_on' => '2026-01-01', 'ends_on' => '2026-12-15']);

        $work = app(ServiceContracts::class)->dayWork($this->company->id, CarbonImmutable::parse('2026-12-16'));
        $this->assertSame(['expired' => 1, 'told' => 2, 'drafted' => 1], $work);
        $this->assertSame('expired', $old->fresh()->status);
        $this->assertNotNull($quiet->fresh()->renewal_told_at);

        $renewal = ServiceContract::query()->where('renewal_of_id', $renewing->id)->firstOrFail();
        $this->assertSame('draft', $renewal->status);
        $this->assertSame('2027-01-11', $renewal->starts_on->toDateString());
        $this->assertSame(0, bccomp('13200', (string) $renewal->value, 2));
        $this->assertSame(1, \App\Modules\Crm\Models\ContractSla::query()->where('contract_id', $renewal->id)->count());

        $again = app(ServiceContracts::class)->dayWork($this->company->id, CarbonImmutable::parse('2026-12-17'));
        $this->assertSame(['expired' => 0, 'told' => 0, 'drafted' => 0], $again);
    }

    public function test_csat_goes_after_the_delay_once_per_ticket_and_a_low_answer_makes_a_to_do_for_the_holder(): void
    {
        SurveySetting::query()->create(['company_id' => $this->company->id, 'csat_enabled' => true, 'csat_delay_hours' => 2, 'csat_low_score' => 2]);
        $desk = app(TicketDesk::class);
        $t = $desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'Late delivery', 'assignee_user_id' => $this->agent->id]);
        $desk->change($t, ['status' => 'resolved']);
        $surveys = app(Surveys::class);

        $this->at('2026-12-16 11:00:00');
        $this->assertSame(0, $surveys->askCsat($this->company->id));
        $this->at('2026-12-16 12:30:00');
        $this->assertSame(1, $surveys->askCsat($this->company->id));
        $this->assertSame(0, $surveys->askCsat($this->company->id));

        $survey = Survey::query()->where('ticket_id', $t->id)->firstOrFail();
        $surveys->answer((string) $survey->token, 1, 'Nobody called me');
        $this->assertSame(1, $t->fresh()->csat_score);
        $todo = Activity::query()->findOrFail($survey->fresh()->followup_activity_id);
        $this->assertSame($this->agent->id, (int) $todo->owner_user_id);
        $this->assertSame('Nobody called me', $todo->description);

        $this->expectException(LogicException::class);
        $surveys->answer((string) $survey->token, 5);
    }

    public function test_a_survey_link_closes_after_its_days_and_a_tired_customer_is_skipped_with_the_reason(): void
    {
        SurveySetting::query()->create(['company_id' => $this->company->id, 'fatigue_days' => 30, 'expires_days' => 7, 'csat_delay_hours' => 0]);
        $desk = app(TicketDesk::class);
        foreach (['One', 'Two'] as $s) {
            $desk->change($desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => $s]), ['status' => 'resolved']);
        }
        $this->assertSame(1, app(Surveys::class)->askCsat($this->company->id));
        $this->assertSame('fatigue', Survey::query()->where('status', 'skipped')->value('skip_reason'));

        $this->at('2026-12-24 10:00:00');
        $token = (string) Survey::query()->where('status', 'ready')->value('token');
        try {
            app(Surveys::class)->answer($token, 5);
            $this->fail('An expired link took an answer.');
        } catch (LogicException) {
            $this->assertSame('expired', Survey::query()->where('token', $token)->value('status'));
        }
    }

    public function test_nps_is_promoters_less_detractors(): void
    {
        foreach ([10, 9, 8, 3] as $i => $score) {
            Survey::query()->create(['company_id' => $this->company->id, 'kind' => 'nps', 'customer_id' => $this->customer->id,
                'token' => "nps-{$i}", 'status' => 'ready', 'expires_at' => $this->t0->addDays(7)]);
            app(Surveys::class)->answer("nps-{$i}", $score);
        }
        $nps = app(Surveys::class)->nps($this->company->id, $this->t0->subDay(), $this->t0->addDay());
        $this->assertSame(['nps' => 25, 'answers' => 4, 'promoters' => 2, 'passives' => 1, 'detractors' => 1], $nps);
    }

    public function test_the_knowledge_base_finds_only_published_articles_and_customers_only_theirs(): void
    {
        $kb = app(Knowledge::class);
        $inside = $kb->publish($kb->write($this->company->id, ['title' => 'Warranty claim steps', 'body' => 'Check the serial first.']));
        $public = $kb->publish($kb->write($this->company->id, ['title' => 'How to claim warranty', 'body' => 'Bring the card.', 'for_customers' => true]));
        $kb->write($this->company->id, ['title' => 'Warranty draft', 'body' => 'not yet']);

        $this->assertEqualsCanonicalizing([$inside->id, $public->id], $kb->search($this->company->id, 'warranty')->pluck('id')->all());
        $this->assertSame([$public->id], $kb->search($this->company->id, 'warranty', true)->pluck('id')->all());

        $kb->vote($public, true);
        $kb->retire($public);
        $this->assertSame([], $kb->search($this->company->id, 'warranty', true)->pluck('id')->all());
        $this->assertSame(1, $public->fresh()->helpful);
    }
}
