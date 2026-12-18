<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৬: কাজের পাতায় যন্ত্রের ছবি আর কাগজ (জমার সময়ের দাগ-ফাটলের প্রমাণ, মেরামতের পরে)।
 *
 * ⓘ যা ধরে: কাজের পাতায় কাগজের ঘর আসে; আসল রুটে আসল ছবি কাজের নামে জমা হয় আর পাতায় দেখা যায়।
 */
final class TheJobKeepsItsPhotosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_the_job_page_has_a_place_for_photos(): void
    {
        $this->get(route('service.job.show', ['job' => $this->job()->id]))->assertOk()->assertSee('data-job-photos', false);
    }

    public function test_a_photo_is_kept_with_the_job_and_shown(): void
    {
        $job = $this->job();

        $this->post(route('attachment.store'), [
            'source_type' => JobCard::drillSourceType(), 'source_id' => $job->id, 'file' => $this->png('cracked-back.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, Attachment::query()->where('source_entity', JobCard::drillSourceType())->where('source_entity_id', $job->id)->count(),
            '⛔ ছবিটা কাজের নামে জমা হয়নি।');
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('cracked-back.png');
    }

    private function png(string $name): UploadedFile
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 200));
        $path = (string) tempnam(sys_get_temp_dir(), 'svcph');
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-F-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
