<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\ShiftNote;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৪ — শিফট শেষের হস্তান্তর নোট ([[ShiftNoteController]])।
 *
 * ⓘ যা ধরে: নিজের নামে নোট হয় না; লেখকের খোলা কাজ জোড়া হয়, হাতে দেওয়া কাজ নয়; লেখক নিজে "পড়েছি" দেন না;
 *   যাঁর জন্য লেখা তিনি দেন, দ্বিতীয়বার নয়; অন্য কেউ নয়; কারও নামে না হলে যে কেউ (লেখক ছাড়া); তালিকায় কাজের নম্বর।
 */
final class TheNextShiftKnowsWhatWasLeftTest extends TestCase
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

    private function colleague(): User
    {
        $u = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $u->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $u->givePermissionTo(['service.view', 'service.job.view']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $u->id, 'skills' => ['phone'], 'is_active' => true]);

        return $u;
    }

    private function job(Technician $tech, string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-SFT-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000154',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'technician_id' => $tech->id,
        ]);
    }

    public function test_a_note_is_handed_over_with_open_jobs_and_read_by_its_receiver(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $owner->id, 'skills' => ['phone'], 'is_active' => true]);
        $open = $this->job($tech, JobCard::IN_REPAIR);
        $gone = $this->job($tech, JobCard::DELIVERED);
        $next = $this->colleague();
        $other = $this->colleague();

        $this->post(route('service.shift.store'), ['note' => 'Board on bench 2', 'to_user_id' => $owner->id])->assertSessionHasErrors('to_user_id');
        $this->post(route('service.shift.store'), ['note' => 'x', 'to_user_id' => $next->id])->assertSessionHasErrors('note');
        $this->post(route('service.shift.store'), ['note' => 'Board on bench 2, waiting for glue', 'to_user_id' => $next->id])->assertSessionHasNoErrors();
        $note = ShiftNote::query()->latest('id')->firstOrFail();
        $this->assertSame([(int) $open->id], $note->job_ids, '⛔ খোলা কাজ জোড়া হয়নি, বা হাতে দেওয়া কাজ ঢুকেছে।');
        $this->assertNotContains((int) $gone->id, $note->job_ids);

        $this->get(route('service.shift.index'))->assertOk()->assertSee('data-shift-list', false)->assertSee($open->document_no)->assertSee('waiting for glue');

        // ⓘ লেখক নিজে নয়, অন্য কেউ নয়
        $this->post(route('service.shift.read', ['note' => $note->id]))->assertSessionHasErrors('note');
        $this->actingAs($other)->post(route('service.shift.read', ['note' => $note->id]))->assertSessionHasErrors('note');
        $this->actingAs($next)->post(route('service.shift.read', ['note' => $note->id]))->assertSessionHasNoErrors();
        $this->assertSame((int) $next->id, (int) $note->fresh()->read_by);
        $this->assertNotNull($note->fresh()->read_at);
        $this->actingAs($next)->post(route('service.shift.read', ['note' => $note->id]))->assertSessionHasErrors('note');

        // ⓘ কারও নামে নয় — লেখক ছাড়া যে কেউ
        $this->actingAs($owner)->post(route('service.shift.store'), ['note' => 'Till counted, keys in drawer'])->assertSessionHasNoErrors();
        $open2 = ShiftNote::query()->latest('id')->firstOrFail();
        $this->assertNull($open2->to_user_id);
        $this->actingAs($other)->post(route('service.shift.read', ['note' => $open2->id]))->assertSessionHasNoErrors();
    }
}
