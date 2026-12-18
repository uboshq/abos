<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\FieldService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৮ — বাড়ির ভিজিটে আগে/পরের ছবি আর চেকলিস্ট ([[FieldService::finish()]]; ServiceM8-এর forms)।
 *
 * ⓘ যা ধরে: পৌঁছানোর পরে ছবি কাজের কাগজে "visit{id}-before/after-" নামে; চেকলিস্টের প্রতিটা কথার ফল না দিলে শেষ নয়;
 *   সেটিং চালু থাকলে "পরের" ছবি ছাড়া শেষ নয়; শেষ হলে উত্তর ভিজিটে থেকে যায় আর পাতায় দেখা যায়; চেকলিস্ট খালি হলে আগের মতো।
 */
final class TheHouseVisitKeepsPhotosAndAChecklistTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Storage::fake('local');
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_the_checklist_and_the_after_photo_are_needed_to_finish(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.field.checklist', "Power tested\nArea cleaned\nCustomer shown the fix, with notes");
        $settings->set('service.field.after_photo', true);
        $visit = $this->arrived();
        $this->get(route('service.field.show', ['visit' => $visit->id]))->assertOk()
            ->assertSee('data-visit-photos', false)->assertSee('data-visit-checklist', false)->assertSee('Area cleaned');

        $finish = ['work_done' => 'Fixed the fan', 'signer_name' => 'Mr Rahim', 'signature' => $this->sign(),
            'checklist_hash' => FieldService::checklistHash(FieldService::checklist())];
        $this->post(route('service.field.finish', ['visit' => $visit->id]), $finish + ['checks' => ['ok', 'ok']])->assertSessionHasErrors('checks.2');
        $this->post(route('service.field.finish', ['visit' => $visit->id]), $finish + ['checks' => ['ok', 'ok', 'fault']])->assertSessionHasErrors('photo');

        $this->post(route('service.field.photo', ['visit' => $visit->id]), ['when' => 'before', 'photo' => $this->png('a.png')])->assertSessionHasNoErrors();
        $this->post(route('service.field.photo', ['visit' => $visit->id]), ['when' => 'after', 'photo' => $this->png('b.png')])->assertSessionHasNoErrors();
        $this->assertSame(['before' => 1, 'after' => 1], FieldService::photos($visit));

        $this->post(route('service.field.finish', ['visit' => $visit->id]), $finish + ['checks' => ['ok', 'ok', 'fault']])->assertSessionHasNoErrors();
        $done = $visit->fresh();
        $this->assertSame(FieldVisit::DONE, $done->state);
        $this->assertSame(['item' => 'Customer shown the fix, with notes', 'result' => 'fault'], $done->checks[2], 'ⓘ কমা কথার ভেতরে থাকে');
        $this->get(route('service.field.show', ['visit' => $visit->id]))->assertOk()->assertSee('data-visit-checks', false);
    }

    /** ⭐ abos-64 — নাম দিয়ে "পরের" ছবির শর্ত পেরোনো যায় না */
    public function test_a_paper_named_like_an_after_photo_does_not_count(): void
    {
        app(SettingsService::class)->set('service.field.after_photo', true);
        $visit = $this->arrived();
        $stored = app(\App\Core\Engines\Attachment\AttachmentEngine::class)->store(file: $this->png('fake.png'),
            module: (string) app(\App\Core\Engines\Drill\DrillResolver::class)->moduleFor(JobCard::drillSourceType()),
            entity: JobCard::drillSourceType(), entityId: (int) $visit->job_card_id);
        \App\Models\Attachment::query()->whereKey($stored->id)->update(['original_name' => FieldService::photoPrefix($visit, 'after').'fake.png']);

        $this->assertSame(0, FieldService::photos($visit)['after']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(FieldService::class)->finish($visit, 'Fixed', 'Mr Rahim', $this->sign(), [], FieldService::checklistHash([]));
    }

    /** ⭐ abos-64 — ফর্ম খোলার পরে তালিকা বদলালে পুরনো ফর্ম ফেরত */
    public function test_an_old_form_after_the_checklist_changed_is_refused(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.field.checklist', "Power tested\nArea cleaned");
        $visit = $this->arrived();
        $old = FieldService::checklistHash(FieldService::checklist());
        $settings->set('service.field.checklist', "Area cleaned\nPower tested");

        $this->post(route('service.field.finish', ['visit' => $visit->id]), ['work_done' => 'Fixed', 'signer_name' => 'Mr Rahim',
            'signature' => $this->sign(), 'checks' => ['ok', 'ok'], 'checklist_hash' => $old])->assertSessionHasErrors('checks');
        $this->assertSame(FieldVisit::ARRIVED, $visit->fresh()->state);
    }

    public function test_no_checklist_finishes_as_before(): void
    {
        $visit = $this->arrived();
        app(FieldService::class)->finish($visit, 'Fixed', 'Mr Rahim', $this->sign());
        $this->assertSame(FieldVisit::DONE, $visit->fresh()->state);
        $this->assertNull($visit->fresh()->checks);
    }

    public function test_a_photo_only_after_arriving(): void
    {
        $job = $this->job();
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        $visit = app(FieldService::class)->schedule($job, ['technician_id' => $tech->id, 'address' => 'House 1', 'scheduled_at' => now()->addDay()->setTime(11, 0)->format('Y-m-d H:i:s')]);
        $this->post(route('service.field.photo', ['visit' => $visit->id]), ['when' => 'before', 'photo' => $this->png('x.png')])->assertStatus(422);
    }

    private function arrived(): FieldVisit
    {
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        $field = app(FieldService::class);
        $visit = $field->schedule($this->job(), ['technician_id' => $tech->id, 'address' => 'House 1, Road 2',
            'scheduled_at' => now()->addDay()->setTime(11, 0)->format('Y-m-d H:i:s'), 'duration_minutes' => 60]);
        $field->arrive($visit, '23.78', '90.4'); // ⓘ sv24: অবস্থান লেখা হিসেবে আসে (decimal:7)

        return $visit->fresh();
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-V-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'laptop', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'fan', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }

    private function png(string $name): UploadedFile
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 200));
        $path = (string) tempnam(sys_get_temp_dir(), 'svcvp');
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function sign(): string
    {
        $image = imagecreatetruecolor(20, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 2, 2, 18, 18, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image, null, 0);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
