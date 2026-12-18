<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\ContractItem;
use App\Modules\Service\Models\ContractVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\ContractVisits;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৫ — চুক্তির নিয়মিত রক্ষণাবেক্ষণ:
 *    সময় হলে (আগাম দিনসহ) চুক্তির শাখায় একটা কাজ, ভিজিটে আর চুক্তিতে বাঁধা; দুবার চালালেও একটাই;
 *    দূরের ভিজিটে এখনো নয়; বাতিল বা মেয়াদ শেষে বাদ, কাজ নয়; কাজ দেওয়া হলে ভিজিট "হলো"; সুইচ বন্ধে কাজ নয়।
 */
final class AContractMaintenanceVisitOpensItsOwnJobTest extends TestCase
{
    use RefreshDatabase;

    private Contract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.pm.lead_days', 3);

        $this->contract = Contract::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'SCN-PM-1', 'kind' => 'amc', 'customer_id' => Customer::query()->value('id'),
            'title' => 'Yearly care', 'starts_on' => now()->subMonth(), 'ends_on' => now()->addMonths(11), 'price' => '0',
            'covers' => 'labour', 'visits_per_year' => 4, 'status' => Contract::ACTIVE,
        ]);
        ContractItem::query()->create(['contract_id' => $this->contract->id, 'code' => 'AC-SN-1001', 'device_type' => 'other', 'brand' => 'Gree', 'model' => '1.5T', 'location' => 'Office']);
    }

    public function test_a_due_visit_opens_one_job_bound_to_it_and_the_contract(): void
    {
        $soon = $this->visit(now()->addDays(2));
        $far = $this->visit(now()->addDays(40));

        $runner = app(ContractVisits::class);
        $this->assertSame(1, $runner->run()['opened']);
        $this->assertSame(0, $runner->run()['opened'], 'দ্বিতীয়বার চালালে নতুন কাজ নয়');

        $soon->refresh();
        $this->assertNotNull($soon->job_card_id);
        $job = JobCard::query()->findOrFail($soon->job_card_id);
        $this->assertSame($this->contract->id, (int) $job->contract_id);
        $this->assertSame(JobCard::FROM_CONTRACT_VISIT, $job->source);
        $this->assertSame((string) $soon->id, (string) $job->source_ref);
        $this->assertSame((int) $this->contract->branch_id, (int) $job->branch_id);
        $this->assertStringContainsString('SCN-PM-1', (string) $job->problem);
        $this->assertSame(1, JobCard::query()->where('source', JobCard::FROM_CONTRACT_VISIT)->count());

        $this->assertNull($far->fresh()->job_card_id, 'দূরের ভিজিট এখনো নয়');
        $this->travelTo(Carbon::parse($far->due_on)->subDays(3));
        $this->assertSame(1, app(ContractVisits::class)->run()['opened']);
    }

    public function test_a_handed_over_job_closes_the_visit(): void
    {
        $visit = $this->visit(now()->addDay());
        app(ContractVisits::class)->run();
        $job = JobCard::query()->findOrFail($visit->fresh()->job_card_id);
        $job->forceFill(['status' => JobCard::DELIVERED, 'delivered_at' => now()])->save();

        $this->assertSame(1, app(ContractVisits::class)->run()['done']);
        $this->assertSame(ContractVisit::DONE, $visit->fresh()->state);
        $this->assertSame(today()->toDateString(), $visit->fresh()->done_on?->toDateString());
    }

    public function test_an_ended_or_cancelled_contract_opens_nothing_and_skips_its_visits(): void
    {
        $visit = $this->visit(now()->addDay());
        $this->contract->forceFill(['ends_on' => now()->subDay()])->save();

        $result = app(ContractVisits::class)->run();
        $this->assertSame(0, $result['opened']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(ContractVisit::SKIPPED, $visit->fresh()->state);
        $this->assertSame(0, JobCard::query()->where('source', JobCard::FROM_CONTRACT_VISIT)->count());

        $this->contract->forceFill(['ends_on' => now()->addMonths(6), 'status' => Contract::CANCELLED])->save();
        $other = $this->visit(now()->addDay());
        app(ContractVisits::class)->run();
        $this->assertSame(ContractVisit::SKIPPED, $other->fresh()->state);
        $this->assertNull($other->fresh()->job_card_id);
    }

    public function test_switched_off_means_no_job_and_the_command_runs(): void
    {
        app(SettingsService::class)->set('service.pm.auto_job', false);
        $visit = $this->visit(now());
        $this->assertSame(0, app(ContractVisits::class)->run()['opened']);
        $this->assertNull($visit->fresh()->job_card_id);

        $this->artisan('service:contract-visits')->assertSuccessful();
    }

    private function visit(Carbon $on): ContractVisit
    {
        return ContractVisit::query()->create(['contract_id' => $this->contract->id, 'due_on' => $on->toDateString(), 'state' => ContractVisit::DUE]);
    }
}
