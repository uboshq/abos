<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\ContractSetting;
use App\Modules\Crm\Models\ContractTerm;
use App\Modules\Service\Models\Contract;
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
        /* ⓘ Service ডিফল্টে বন্ধ (CO, ১৬ ডিসেম্বর) — চুক্তির খাতা Service-এর, তাই এখানে চালু; বন্ধের দশা নিচের পরীক্ষা নিজে মাপে */
        CompanyContext::forCompany($this->company->id, fn () => app(\App\Core\Services\SettingsService::class)->set('service.enabled', true));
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

    /** ⓘ চুক্তি Service-এর খাতায় (খাতা একটাই, CO ১৭ ডিসেম্বর) — CRM কেবল ঘণ্টা আর শর্ত যোগ করে */
    private function contract(array $data = []): Contract
    {
        static $n = 0;
        $n++;

        return Contract::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->customer->branch_id, 'document_no' => "SCN-CRM-{$n}",
            'kind' => Contract::AMC, 'customer_id' => $this->customer->id, 'title' => 'AMC 2027', 'starts_on' => '2026-12-01',
            'ends_on' => '2027-11-30', 'price' => '12000', 'covers' => Contract::LABOUR, 'status' => Contract::ACTIVE, ...$data,
        ]);
    }

    public function test_a_covered_ticket_runs_on_the_contract_hours_and_past_its_allowance_is_chargeable(): void
    {
        $c = $this->contract();
        app(ServiceContracts::class)->setTerms($c->id, ['tickets_limit' => 1]);
        app(ServiceContracts::class)->setHours($c->id, ['normal' => [2, 12]]);
        $desk = app(TicketDesk::class);

        $first = $desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'AC not cooling']);
        $this->assertSame('covered', TicketEntitlement::query()->where('ticket_id', $first->id)->value('state'));
        $this->assertSame((int) $c->id, (int) TicketEntitlement::query()->where('ticket_id', $first->id)->value('contract_id'), 'the Service contract, the one book');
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

    public function test_a_draft_or_ended_contract_covers_nothing_and_with_service_off_the_contract_part_is_silent(): void
    {
        $this->contract(['status' => Contract::DRAFT]);
        $this->contract(['starts_on' => '2026-01-01', 'ends_on' => '2026-12-15']);
        $desk = app(TicketDesk::class);
        $t = $desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'No cover']);
        $this->assertSame(0, TicketEntitlement::query()->where('ticket_id', $t->id)->count());

        $this->contract();
        \App\Core\Support\CompanyContext::forCompany($this->company->id, fn () => app(\App\Core\Services\SettingsService::class)->set('service.enabled', false));
        $t2 = $desk->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'Service is off']);
        $this->assertSame(0, TicketEntitlement::query()->where('ticket_id', $t2->id)->count(), 'Service off: CRM does not read contracts');
        $this->assertSame([], app(ServiceContracts::class)->ofCustomer($this->customer->id));
        $this->assertSame(['told' => 0, 'tasks' => 0], app(ServiceContracts::class)->dayWork($this->company->id, CarbonImmutable::parse('2027-11-01')));
    }

    public function test_a_contract_near_its_end_opens_one_renewal_task_for_its_crm_holder_once(): void
    {
        ContractSetting::query()->create(['company_id' => $this->company->id, 'renew_days_before' => 30, 'renew_uplift_pct' => '0', 'draft_renewal' => false]);
        $renewing = $this->contract(['ends_on' => '2027-01-10']);
        app(ServiceContracts::class)->setTerms($renewing->id, ['owner_user_id' => $this->agent->id]);
        $quiet = $this->contract(['ends_on' => '2027-01-05']);
        $this->contract(['ends_on' => '2027-06-30']);

        $work = app(ServiceContracts::class)->dayWork($this->company->id, CarbonImmutable::parse('2026-12-16'));
        $this->assertSame(['told' => 2, 'tasks' => 1], $work);
        $this->assertNotNull(ContractTerm::query()->where('contract_id', $quiet->id)->value('renewal_told_at'));
        $taskId = (int) ContractTerm::query()->where('contract_id', $renewing->id)->value('renewal_activity_id');
        $task = Activity::query()->findOrFail($taskId);
        $this->assertSame((int) $this->agent->id, (int) $task->owner_user_id);
        $this->assertSame((int) $this->customer->id, (int) $task->customer_id);
        $this->assertStringContainsString((string) $renewing->document_no, (string) $task->subject);

        $again = app(ServiceContracts::class)->dayWork($this->company->id, CarbonImmutable::parse('2026-12-17'));
        $this->assertSame(['told' => 0, 'tasks' => 0], $again);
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
        SurveySetting::query()->create(['company_id' => $this->company->id, 'csat_enabled' => true, 'fatigue_days' => 30, 'expires_days' => 7, 'csat_delay_hours' => 0]);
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
