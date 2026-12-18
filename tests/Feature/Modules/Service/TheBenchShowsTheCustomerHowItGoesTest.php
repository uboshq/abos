<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobUpdate;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৮ — বেঞ্চের অগ্রগতি: টীকা আর ছবি রাখা যায়, ধাপ বদলায় না; ট্র্যাক পাতায় কেবল "গ্রাহককে দেখাও"-এর টীকা আর ছবি;
 *    ছবির লিংক সেই কাজের দেখানো ছবিতেই খোলে, ভেতরের ছবিতে 404; .bmp নয়।
 */
final class TheBenchShowsTheCustomerHowItGoesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Storage::fake('local');
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_progress_notes_and_photos_reach_the_track_page_only_when_shown(): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-P-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'dead', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-progress-form', false);

        $bmp = UploadedFile::fake()->create('x.bmp', 10, 'image/bmp');
        $this->post(route('service.job.progress', ['job' => $job->id]), ['progress_note' => 'x', 'progress_photos' => [$bmp]])->assertSessionHasErrors('progress_photos.0');

        $this->post(route('service.job.progress', ['job' => $job->id]), ['progress_note' => 'Board cleaned, new port fitted', 'for_customer' => '1',
            'progress_photos' => [$this->png('board.png')]])->assertSessionHasNoErrors();
        $this->post(route('service.job.progress', ['job' => $job->id]), ['progress_note' => 'Inner note: tech used spare from bin 4',
            'progress_photos' => [$this->png('inside.png')]])->assertSessionHasNoErrors();
        $this->assertSame(JobCard::IN_REPAIR, $job->fresh()->status);

        $shown = JobUpdate::query()->where('for_customer', true)->firstOrFail();
        $inner = JobUpdate::query()->where('for_customer', false)->firstOrFail();
        $this->assertCount(1, (array) $shown->photo_ids);

        Auth::logout();
        $page = $this->get(route('service.track.show', ['code' => $job->public_id]))->assertOk();
        $page->assertSee('data-track-progress', false)->assertSee('Board cleaned, new port fitted')->assertDontSee('Inner note');
        $this->get(route('service.track.photo', ['code' => $job->public_id, 'photo' => $shown->photo_ids[0]]))->assertOk();
        $this->get(route('service.track.photo', ['code' => $job->public_id, 'photo' => $inner->photo_ids[0]]))->assertNotFound();
    }

    private function png(string $name): UploadedFile
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
        $path = (string) tempnam(sys_get_temp_dir(), 'svcpg');
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }
}
