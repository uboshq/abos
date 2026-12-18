<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১১: কাকে দেওয়া যায় — হাতে কত কাজ, দক্ষতা মেলে কিনা ([[Technician::choicesFor()]])।
 *
 * ⓘ যা ধরে: দক্ষতা মেলা টেকনিশিয়ান আগে, তারপর হাতে কম কাজ; "প্রস্তুত" আর হাতে-দেওয়া কাজ গোনা হয় না; নিষ্ক্রিয় কেউ নেই।
 */
final class TheJobGoesToWhoCanTakeItTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
        Technician::query()->update(['is_active' => false]);
    }

    public function test_the_fitting_and_least_busy_come_first_with_their_load(): void
    {
        $laptops = $this->tech(['laptop']);
        $busyPhones = $this->tech(['phone']);
        $freePhones = $this->tech(['phone', 'screen']);
        $off = $this->tech(['phone']);
        $off->update(['is_active' => false]);

        $this->job(['technician_id' => $busyPhones->id, 'status' => JobCard::IN_REPAIR]);
        $this->job(['technician_id' => $busyPhones->id, 'status' => JobCard::DIAGNOSING]);
        $this->job(['technician_id' => $freePhones->id, 'status' => JobCard::READY]);
        $this->job(['technician_id' => $freePhones->id, 'status' => JobCard::DELIVERED]);

        $choices = Technician::choicesFor($this->job(['device_type' => 'phone']));

        $this->assertSame([$freePhones->id, $busyPhones->id, $laptops->id], array_keys($choices),
            '⛔ দক্ষতা মেলা আর কম কাজের টেকনিশিয়ান আগে আসেনি, বা নিষ্ক্রিয় কেউ এসেছে।');
        $this->assertStringContainsString(__('service::field.in_hand', ['count' => 0]), $choices[$freePhones->id], '⛔ প্রস্তুত/হাতে দেওয়া কাজ গোনা হয়েছে।');
        $this->assertStringContainsString(__('service::field.in_hand', ['count' => 2]), $choices[$busyPhones->id]);
        $this->assertStringContainsString('✓', $choices[$busyPhones->id]);
        $this->assertStringNotContainsString('✓', $choices[$laptops->id]);
    }

    /** ⭐ ফাঁক ৬০ — ছুটির মানুষ তালিকায় নেই, কাজও দেওয়া যায় না; ছুটি শেষে আবার আসেন */
    public function test_a_technician_on_leave_is_left_out(): void
    {
        $away = $this->tech(['phone']);
        $away->forceFill(['off_until' => now()->addDays(2)->toDateString()])->save();
        $job = $this->job(['device_type' => 'phone']);

        $this->assertArrayNotHasKey($away->id, Technician::choicesFor($job));
        try {
            app(\App\Modules\Service\Services\JobWorkflow::class)->assign($job, $away->fresh());
            $this->fail('⛔ ছুটির মানুষকে কাজ দেওয়া গেল।');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertNull($job->fresh()->technician_id);
        }

        $away->forceFill(['off_until' => now()->subDay()->toDateString()])->save();
        $this->assertArrayHasKey($away->id, Technician::choicesFor($job));
    }

    /** ⛔ abos-64 — ছুটির দিনে ভিজিট নয়; ছুটি বসালে হাতে কাজ থাকলে ভাগ করার মানুষ খবর পান */
    public function test_leave_blocks_visits_and_tells_the_desk(): void
    {
        $tech = $this->tech(['phone']);
        $job = $this->job(['device_type' => 'phone', 'technician_id' => $tech->id, 'status' => JobCard::IN_REPAIR]);
        User::query()->findOrFail($tech->user_id)->companies()->syncWithoutDetaching([CompanyContext::id()]); // ⓘ ফর্মের যাচাই কোম্পানির মানুষ চায়
        $desk = $this->desk();

        $this->put(route('service.technician.update', ['technician' => $tech->id]), [
            'user_id' => $tech->user_id, 'skills' => ['phone'], 'is_active' => '1', 'off_until' => now()->addDays(3)->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertTrue(\App\Models\Notification::query()->where('type', 'service.technician_leave')
            ->where('user_id', $desk->id)->exists(), '⛔ ছুটির খবর ডেস্কে যায়নি।');

        try {
            app(\App\Modules\Service\Services\FieldService::class)->schedule($job, ['technician_id' => $tech->id,
                'scheduled_at' => now()->addDay()->setTime(11, 0)->toDateTimeString(), 'address' => 'Road 1']);
            $this->fail('⛔ ছুটির দিনে ভিজিট বসল।');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('technician_id', $e->errors());
        }
    }

    /** @param list<string> $skills */
    private function tech(array $skills): Technician
    {
        $user = User::factory()->create(['current_company_id' => CompanyContext::id()]);

        return Technician::query()->create([
            'branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'skills' => $skills, 'is_active' => true,
        ]);
    }

    /** @param array<string, mixed> $with */
    private function job(array $with): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-T-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
    /** ⓘ খবর পাওয়ার ডেস্কের মানুষ — নিজের কাজের খবর নিজে পান না (NotificationService), তাই মালিক নয়, আলাদা জন (sv22) */
    private function desk(): User
    {
        $desk = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $desk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view', 'service.job.assign'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $desk->givePermissionTo(['service.view', 'service.job.view', 'service.job.assign']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $desk;
    }
}
