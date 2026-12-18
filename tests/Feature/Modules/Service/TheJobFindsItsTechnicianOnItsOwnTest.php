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
 * ⭐ সার্ভিসের ফাঁক ৬৪ — জমার সাথে সাথে দক্ষতা আর হাতের কাজ দেখে টেকনিশিয়ান ([[Technician::best()]]; Zoho FSM-এর auto-assign)।
 *
 * ⓘ যা ধরে: সেটিং বন্ধে কেউ বসে না; চালুতে যন্ত্রের দক্ষতা যাঁর আছে তিনি, তাঁদের মধ্যে যাঁর হাতে কম; ছুটির মানুষ নয়;
 *   হাতের কাজের সীমা ভরা থাকলে বাদ, কেউ না থাকলে ডেস্কের হাতে; ইতিহাসে "নিজে থেকে" লেখা।
 */
final class TheJobFindsItsTechnicianOnItsOwnTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.sms.on_progress', false);
        Technician::query()->withoutGlobalScopes()->update(['is_active' => false]); // ⓘ নমুনার লোক বাদ
    }

    public function test_off_by_default(): void
    {
        $this->tech(['phone']);
        $this->assertNull($this->drop()->technician_id);
    }

    /** ⭐ ফাঁক ৯৮ — সনদের মেয়াদ গেলে সেই দক্ষতায় কাজ নিজে যায় না; মেয়াদ চললে যায়; ফর্মে মেয়াদ রাখা যায় */
    public function test_an_expired_skill_certificate_does_not_count(): void
    {
        app(SettingsService::class)->set('service.auto_assign', true);
        $expired = $this->tech(['phone']);
        $expired->forceFill(['skill_valid_until' => ['phone' => now()->subDay()->toDateString()]])->save();
        $this->assertFalse($expired->fresh()->skilledIn('phone'));
        $this->assertNull($this->drop()->technician_id, '⛔ মেয়াদ যাওয়া সনদে কাজ নিজে গেল।');

        $valid = $this->tech(['phone']);
        $valid->forceFill(['skill_valid_until' => ['phone' => now()->addMonth()->toDateString()]])->save();
        $this->assertSame($valid->id, (int) $this->drop()->technician_id);

        $this->put(route('service.technician.update', ['technician' => $valid->id]), ['user_id' => $valid->user_id, 'skills' => ['phone', 'laptop'],
            'skill_valid_until' => ['phone' => '2030-01-31', 'laptop' => ''], 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['phone' => '2030-01-31'], $valid->fresh()->skill_valid_until);
    }

    public function test_the_skilled_one_with_less_work_gets_it(): void
    {
        app(SettingsService::class)->set('service.auto_assign', true);
        $laptop = $this->tech(['laptop']);
        $busy = $this->tech(['phone']);
        $free = $this->tech(['phone']);
        $this->holding($busy, 2);

        $job = $this->drop();
        $this->assertSame($free->id, (int) $job->technician_id);
        $this->assertNotSame($laptop->id, (int) $job->technician_id);
        $this->assertSame(JobCard::DIAGNOSING, $job->status);
        $this->assertSame(__('service::message.assigned_auto', ['name' => $free->name()]),
            (string) $job->events()->where('to_state', JobCard::DIAGNOSING)->value('note'));
    }

    public function test_leave_and_the_cap_are_respected(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.auto_assign', true);
        $settings->set('service.auto_assign_max', 1);
        $away = $this->tech(['phone']);
        $away->forceFill(['off_until' => now()->addDays(3)->toDateString()])->save();
        $full = $this->tech(['phone']);
        $this->holding($full, 1);

        $this->assertNull($this->drop()->technician_id, '⛔ ছুটির বা ভরা হাতের মানুষকে কাজ দেওয়া হলো।');

        $settings->set('service.auto_assign_max', 0);
        $this->assertSame($full->id, (int) $this->drop()->technician_id);
    }

    /** ⭐ abos-64 — অন্য শাখার লোক, নিষ্ক্রিয় ব্যবহারকারী আর দক্ষ কেউ না থাকা */
    public function test_other_branch_inactive_user_and_no_skill_leave_it_to_the_desk(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.auto_assign', true);
        $away = \App\Models\Branch::query()->create(['company_id' => CompanyContext::id(), 'code' => 'SV-AA', 'name_en' => 'Away', 'is_active' => true]);
        $elsewhere = $this->tech(['phone']);
        $elsewhere->forceFill(['branch_id' => $away->id])->save();
        $gone = $this->tech(['phone']);
        $gone->user->forceFill(['is_active' => false])->save();
        $laptop = $this->tech(['laptop']);

        $this->assertNull($this->drop()->technician_id, '⛔ অন্য শাখার, নিষ্ক্রিয় বা অদক্ষ লোককে কাজ দেওয়া হলো।');

        $settings->set('service.auto_assign_skilled_only', false);
        $this->assertSame($laptop->id, (int) $this->drop()->technician_id, 'ⓘ সেটিং বন্ধে দক্ষ কেউ না থাকলে কম হাতের জন');
    }

    /** ⭐ abos-64 — বসানো ব্যর্থ হলেও জমা ঠিক থাকে, কাজ ডেস্কের হাতে */
    public function test_a_failed_assignment_never_blocks_the_drop_off(): void
    {
        app(SettingsService::class)->set('service.auto_assign', true);
        $this->tech(['phone']);
        JobCard::updating(function (JobCard $job): void {
            if ($job->isDirty('technician_id')) {
                throw new \RuntimeException('assign broke');
            }
        });

        $job = $this->drop();
        $this->assertNull($job->technician_id);
        $this->assertSame(JobCard::RECEIVED, $job->status);
    }

    /** ⭐ CRM-এর রিভিউ — এই কোম্পানি থেকে সরানো কর্মী কাজ পান না */
    public function test_someone_removed_from_the_company_gets_nothing(): void
    {
        app(SettingsService::class)->set('service.auto_assign', true);
        $left = $this->tech(['phone']);
        $left->user->companies()->updateExistingPivot((int) CompanyContext::id(), ['is_active' => false]);

        $this->assertNull($this->drop()->technician_id);
    }

    private function drop(): JobCard
    {
        $this->post(route('service.job.store'), ['customer_name' => 'Rahim', 'customer_phone' => '0171100'.str_pad((string) ++$this->n, 4, '0', STR_PAD_LEFT),
            'device_type' => 'phone', 'brand' => 'Samsung', 'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1',
            'data_backup' => 'backed_up'])->assertSessionHasNoErrors();

        return JobCard::query()->latest('id')->firstOrFail();
    }

    /** @param list<string> $skills */
    private function tech(array $skills): Technician
    {
        $user = User::factory()->create(['current_company_id' => CompanyContext::id()]);
        $user->companies()->syncWithoutDetaching([(int) CompanyContext::id() => ['is_active' => true]]);

        return Technician::query()->create([
            'branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'skills' => $skills, 'is_active' => true,
        ]);
    }

    private function holding(Technician $t, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            JobCard::query()->create([
                'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-H-'.uniqid(), 'received_at' => now(), 'technician_id' => $t->id,
                'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Held', 'customer_phone' => '01711333'.str_pad((string) $i, 3, '0'),
                'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ]);
        }
    }
}
