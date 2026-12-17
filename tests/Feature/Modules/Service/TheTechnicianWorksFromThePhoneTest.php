<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — টেকনিশিয়ানের হাতের পর্দা ([[MyJobsController]])।
 *
 * ⓘ যা ধরে: কেবল নিজের হাতের খোলা কাজ (প্রস্তুত বা অন্যের নয়); ধাপের বোতাম আসে আর চাপলে ধাপ বদলায়;
 *   আগে/পরের ছবি কাজের নামে "before-"/"after-" সহ জমা; যন্ত্রাংশ চাইলে ইতিহাসে লেখা, ধাপ বদলায় না;
 *   তালিকায় না-থাকা মানুষ খালি পাতা আর কারণ দেখেন।
 */
final class TheTechnicianWorksFromThePhoneTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Technician $tech;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $this->tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
    }

    public function test_only_my_open_jobs_with_their_next_steps(): void
    {
        $mine = $this->job(['technician_id' => $this->tech->id, 'status' => JobCard::IN_REPAIR]);
        $ready = $this->job(['technician_id' => $this->tech->id, 'status' => JobCard::READY]);
        $other = $this->job([]);

        $this->get(route('service.my.index'))->assertOk()
            ->assertSee('data-my-job="'.$mine->id.'"', false)
            ->assertDontSee('data-my-job="'.$ready->id.'"', false)
            ->assertDontSee('data-my-job="'.$other->id.'"', false)
            ->assertSee(__('service::field.state_is.'.JobCard::QC))
            ->assertSee(__('service::field.ready_on_full'));

        $this->post(route('service.job.move', ['job' => $mine->id]), ['to' => JobCard::QC])->assertRedirect();
        $this->assertSame(JobCard::QC, $mine->fresh()->status);
    }

    public function test_photos_are_kept_as_before_and_after_and_a_part_is_asked(): void
    {
        $job = $this->job(['technician_id' => $this->tech->id, 'status' => JobCard::IN_REPAIR]);

        $this->post(route('service.my.photo', ['job' => $job->id]), ['when' => 'before', 'photo' => $this->png('a.png')])
            ->assertRedirect(route('service.my.index'))->assertSessionHasNoErrors();
        $this->post(route('service.my.photo', ['job' => $job->id]), ['when' => 'after', 'photo' => $this->png('b.png')])->assertSessionHasNoErrors();
        $this->post(route('service.my.photo', ['job' => $job->id]), ['when' => 'later', 'photo' => $this->png('c.png')])->assertSessionHasErrors('when');

        $names = Attachment::query()->where('source_entity', JobCard::drillSourceType())->where('source_entity_id', $job->id)->pluck('original_name')->sort()->values()->all();
        $this->assertSame(['after-b.png', 'before-a.png'], $names);

        $this->post(route('service.my.part', ['job' => $job->id]), ['part' => 'Charging port', 'qty' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(JobEvent::query()->where('job_card_id', $job->id)->where('note', 'like', '%Charging port%')->exists());
        $this->assertSame(JobCard::IN_REPAIR, $job->fresh()->status, '⛔ যন্ত্রাংশ চাইলে ধাপ বদলে গেছে।');
    }

    /** ⭐ ফাঁক ১৮ — চাওয়াটা ডেস্কের চাহিদার পাতায়, "দেওয়া হলো" চাপলে তালিকা থেকে সরে */
    public function test_the_ask_reaches_the_parts_page_until_given(): void
    {
        $job = $this->job(['technician_id' => $this->tech->id, 'status' => JobCard::IN_REPAIR]);
        $this->post(route('service.my.part', ['job' => $job->id]), ['part' => 'Back glass', 'qty' => 2])->assertSessionHasNoErrors();
        $ask = JobEvent::query()->where('job_card_id', $job->id)->whereNotNull('part_ask')->firstOrFail();
        $this->assertSame(2, (int) $ask->part_qty);

        $this->get(route('service.parts.index'))->assertOk()->assertSee('data-part-ask="'.$ask->id.'"', false)->assertSee('Back glass');

        $this->post(route('service.parts.ask.done', ['event' => $ask->id]))->assertRedirect(route('service.parts.index'));
        $this->assertNotNull($ask->fresh()->part_done_at);
        $this->get(route('service.parts.index'))->assertOk()->assertDontSee('data-part-ask="'.$ask->id.'"', false);
        $this->post(route('service.parts.ask.done', ['event' => $ask->id]))->assertNotFound();
    }

    public function test_someone_not_on_the_list_is_told_so(): void
    {
        $this->tech->delete();
        $this->get(route('service.my.index'))->assertOk()->assertSee(__('service::field.my_not_tech'));
    }

    private function png(string $name): UploadedFile
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 200));
        $path = (string) tempnam(sys_get_temp_dir(), 'svcmy');
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    /** @param array<string, mixed> $with */
    private function job(array $with): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-M-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
