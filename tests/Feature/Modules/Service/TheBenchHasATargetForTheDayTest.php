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
 * ⭐ সার্ভিসের ফাঁক ১৫২ — টেকনিশিয়ানের দিনের লক্ষ্য আর আজকের অর্জন ([[ServiceReports::targets()]]), বোর্ডে।
 *
 * ⓘ যা ধরে: লক্ষ্য ১–২০০, ফর্মে বাঁচে; আজ "প্রস্তুত" হওয়া কাজ গোনা হয় — এক কাজ দুবার প্রস্তুত হলে একবার, গতকালেরটা নয়;
 *   লক্ষ্য না থাকলে তালিকায় নেই; বোর্ডে "২/৩"।
 */
final class TheBenchHasATargetForTheDayTest extends TestCase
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
        $settings->set('service.sms.on_progress', false);
    }

    private function readied(Technician $tech, string $when): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-TGT-'.uniqid(), 'received_at' => now()->subDays(2),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'customer_name' => 'Test', 'customer_phone' => '01700000152',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'technician_id' => $tech->id,
        ]);
        $this->event($job, $tech, $when);

        return $job;
    }

    private function event(JobCard $job, Technician $tech, string $when): void
    {
        JobEvent::query()->create([
            'job_card_id' => $job->id, 'from_state' => JobCard::QC, 'to_state' => JobCard::READY,
            'technician_id' => $tech->id, 'user_id' => auth()->id(), 'happened_at' => $when,
        ]);
    }

    public function test_the_target_is_set_and_today_is_counted_once_per_job(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->post(route('service.technician.store'), ['user_id' => $owner->id, 'daily_target' => '0', 'is_active' => '1'])->assertSessionHasErrors('daily_target');
        $this->post(route('service.technician.store'), ['user_id' => $owner->id, 'daily_target' => '3', 'is_active' => '1'])->assertSessionHasNoErrors();
        $tech = Technician::query()->where('user_id', $owner->id)->firstOrFail();
        $this->assertSame(3, $tech->daily_target);

        $a = $this->readied($tech, now()->toDateTimeString());
        $this->event($a, $tech, now()->toDateTimeString()); // ⓘ আবার QC → প্রস্তুত — একবারই গোনা
        $this->readied($tech, now()->toDateTimeString());
        $this->readied($tech, now()->subDay()->toDateTimeString()); // ⓘ গতকাল — আজ নয়

        $row = app(ServiceReports::class)->targets(now())->firstWhere('technician', $tech->name());
        $this->assertNotNull($row, '⛔ লক্ষ্য দেওয়া টেকনিশিয়ান তালিকায় নেই।');
        $this->assertSame(2, $row['done'], '⛔ এক কাজ দুবার বা গতকালের কাজ গোনা হয়েছে।');
        $this->assertSame(3, $row['target']);
        $this->assertSame(67, $row['percent']);

        $this->get(route('service.board'))->assertOk()->assertSee('data-tech-targets', false)->assertSee('data-tech-target="2/3"', false);

        // ⓘ লক্ষ্য তুলে দিলে তালিকায় নেই
        $tech->forceFill(['daily_target' => null])->save();
        $this->assertNull(app(ServiceReports::class)->targets(now())->firstWhere('technician', $tech->name()));
        $this->get(route('service.board'))->assertOk()->assertDontSee('data-tech-targets', false);
    }
}
