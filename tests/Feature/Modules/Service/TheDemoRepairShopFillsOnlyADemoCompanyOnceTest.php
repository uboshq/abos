<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Service\Demo\ServiceDemoSeeder;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The sample repair shop ([[ServiceDemoSeeder]], `service:demo`; CO 20 Dec 2026): only with --demo in a demo company that runs
 * Service Management; technicians from the company's own people (no user made), a price list, loaners, machines, an estimate,
 * a draft contract and eight job cards in every state - no SMS, no mail, and a second run adds nothing.
 */
final class TheDemoRepairShopFillsOnlyADemoCompanyOnceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        Mail::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('service.enabled', true);
        config(['abos.demo_companies' => ['TDEPOT']]);
    }

    public function test_it_refuses_without_the_flag_outside_a_demo_company_and_with_service_off(): void
    {
        $this->artisan('service:demo', ['company' => 'TDEPOT', '--user' => $this->owner->id])->assertExitCode(1);
        $this->artisan('service:demo', ['company' => 'FMART', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(1);
        app(SettingsService::class)->set('service.enabled', false);
        $this->artisan('service:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(1);

        $this->assertSame(0, JobCard::query()->count());
        $this->assertEmpty(app(SettingsService::class)->get(ServiceDemoSeeder::MARK));
    }

    public function test_one_run_fills_the_shop_through_the_real_paths_and_a_second_run_adds_nothing(): void
    {
        $users = User::query()->count();
        $texts = SmsOutbox::query()->count();

        $this->artisan('service:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);

        $this->assertSame($users, User::query()->count(), 'No user is made: technicians are the company\'s own people.');
        $this->assertGreaterThanOrEqual(1, Technician::query()->count());
        $this->assertSame(5, PriceItem::query()->count());
        $this->assertSame(2, Loaner::query()->count());
        $this->assertSame(2, Equipment::query()->where('note', '[demo]')->count());
        $this->assertSame(1, Estimate::query()->whereNotNull('document_no')->count());
        $this->assertSame(0, Contract::query()->where('status', Contract::ACTIVE)->count(), 'The contract stays a draft: activating it bills.');

        $jobs = JobCard::query()->get();
        $this->assertCount(8, $jobs);
        $states = $jobs->countBy('status')->all();
        $this->assertSame(1, $states[JobCard::RECEIVED] ?? 0);
        $this->assertSame(1, $states[JobCard::DIAGNOSING] ?? 0);
        $this->assertSame(1, $states[JobCard::AWAITING_CONSENT] ?? 0);
        $this->assertSame(1, $states[JobCard::IN_REPAIR] ?? 0);
        $this->assertSame(3, $states[JobCard::READY] ?? 0, 'Ready, ready with its bill at the counter, and declined (ready to hand back).');
        $this->assertSame(1, $states[JobCard::CANCELLED] ?? 0);
        $this->assertSame(1, $jobs->where('outcome', JobCard::DECLINED)->count());
        $this->assertSame(1, $jobs->whereNotNull('sales_invoice_id')->count(), 'One bill, parked at the counter through JobBilling.');
        $this->assertSame($texts, SmsOutbox::query()->count(), 'No SMS: every sample phone starts 010.');
        Mail::assertNothingSent();
        $this->assertNotNull(app(SettingsService::class)->get(ServiceDemoSeeder::MARK));

        $this->artisan('service:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])
            ->expectsOutputToContain('Nothing done')
            ->assertExitCode(0);
        $this->assertSame(8, JobCard::query()->count());
        $this->assertSame(5, PriceItem::query()->count());
    }
}
