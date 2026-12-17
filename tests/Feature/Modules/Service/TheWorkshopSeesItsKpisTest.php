<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৬ — দোকানের কাজের KPI ([[ServiceReports::benchKpis()]]): প্রথমবারেই ঠিক, কথা রাখা, ধাপ সময়ে,
 *   যন্ত্রের ধরন ধরে গড় ঘণ্টা, টেকনিশিয়ানের ব্যস্ততা; রিপোর্টের পাতায় আর ড্যাশবোর্ডে।
 */
final class TheWorkshopSeesItsKpisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sla.'.JobCard::DIAGNOSING, 4);
        $settings->set('service.work_hours_per_day', 7);
    }

    public function test_the_kpis_are_counted(): void
    {
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => User::factory()->create()->id, 'is_active' => true]);
        // ⓘ দুটো ফোন: একটা কথার দিনের মধ্যে (১০ ঘণ্টায়), একটা দেরিতে (৩০ ঘণ্টায়); একটা ল্যাপটপ কথা ছাড়া (৫০ ঘণ্টায়)
        $kept = $this->readyJob('phone', 10, now()->toDateString(), $tech, 120);
        $late = $this->readyJob('phone', 30, now()->subDays(3)->toDateString(), $tech, 60);
        $this->readyJob('laptop', 50, null, null, 0);
        // ⓘ রোগনির্ণয় ধাপ: একটা ৩ ঘণ্টায় (সময়ে), একটা ৬ ঘণ্টায় (দেরিতে)
        $this->step($kept, JobCard::DIAGNOSING, 180);
        $this->step($late, JobCard::DIAGNOSING, 360);

        $k = app(ServiceReports::class)->benchKpis(now()->subDays(29)->startOfDay(), now()->endOfDay());
        $this->assertSame(50.0, $k['promise_kept']);
        $this->assertSame(50.0, $k['stages_on_time']);
        $this->assertSame(['laptop', 'phone'], $k['by_device']->pluck('device_type')->all());
        $this->assertSame(20.0, (float) $k['by_device']->firstWhere('device_type', 'phone')['avg_hours']);
        $this->assertSame(3.0, (float) $k['utilisation']->first()['hours']);

        // ⭐ CRM রিভিউ — মিনিট সময়কাল আর সেই সময়ের টেকনিশিয়ান ধরে: পুরনো মাসের ঘড়ি বাদ, হাতবদলের আগের মিনিট আগের জনের
        $other = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => User::factory()->create()->id, 'is_active' => true]);
        \App\Modules\Service\Models\WorkSession::query()->create(['job_card_id' => $kept->id, 'technician_id' => $tech->id,
            'started_at' => now()->subDays(60), 'ended_at' => now()->subDays(60)->addMinutes(600), 'minutes' => 600]);
        \App\Modules\Service\Models\WorkSession::query()->create(['job_card_id' => $kept->id, 'technician_id' => $other->id,
            'started_at' => now()->subHours(5), 'ended_at' => now()->subHours(5)->addMinutes(30), 'minutes' => 30]);
        $k = app(ServiceReports::class)->benchKpis(now()->subDays(29)->startOfDay(), now()->endOfDay());
        $this->assertSame(3.0, (float) $k['utilisation']->firstWhere('technician', $tech->name())['hours']);
        $this->assertSame(0.5, (float) $k['utilisation']->firstWhere('technician', $other->name())['hours']);

        $this->get(route('service.report.index'))->assertOk()->assertSee('data-bench-kpis', false)->assertSee(__('service::field.kpi_is.promise_kept'));
    }

    private function readyJob(string $type, int $hours, ?string $promised, ?Technician $tech, int $minutes): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-KP-'.uniqid(), 'received_at' => now()->subHours($hours)->subMinutes(1),
            'promised_on' => $promised, 'technician_id' => $tech?->id, 'work_minutes' => $minutes,
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'outcome' => JobCard::REPAIRED, 'customer_name' => 'Test',
            'customer_phone' => '01700000004', 'device_type' => $type, 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0',
            'stage_since' => now(),
        ])->fresh();
        JobEvent::query()->create(['job_card_id' => $job->id, 'from_state' => JobCard::IN_REPAIR, 'to_state' => JobCard::READY,
            'happened_at' => $job->received_at->copy()->addHours($hours)]);
        if ($tech !== null && $minutes > 0) {
            \App\Modules\Service\Models\WorkSession::query()->create(['job_card_id' => $job->id, 'technician_id' => $tech->id,
                'started_at' => now()->subHours(3), 'ended_at' => now()->subHours(3)->addMinutes($minutes), 'minutes' => $minutes]);
        }

        return $job;
    }

    private function step(JobCard $job, string $from, int $minutes): void
    {
        JobEvent::query()->create(['job_card_id' => $job->id, 'from_state' => $from, 'to_state' => JobCard::IN_REPAIR,
            'minutes_in_stage' => $minutes, 'happened_at' => now()->subMinutes(5)]);
    }
}
