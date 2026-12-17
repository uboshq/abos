<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১০০ — জমার সময়ের ছবি বাধ্যতামূলক করার সেটিং, আর হাতে দেওয়ার সময় সেই ছবি পাশে।
 *
 * ⓘ যা ধরে: সেটিং বন্ধে ছবি ছাড়াই জমা; চালু হলে ছবি ছাড়া নয়; ছবিগুলো কাজের কাগজে, নম্বর কাজে লেখা;
 *   প্রস্তুত কাজের হাতে দেওয়ার অংশে ছবিগুলো দেখা যায়।
 */
final class TheDropOffPhotosComeBackAtHandOverTest extends TestCase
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
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_photos_are_required_when_set_and_shown_at_hand_over(): void
    {
        $this->get(route('service.job.create'))->assertOk()->assertSee('data-intake-photos-input', false)->assertSee('multipart/form-data', false);
        $this->post(route('service.job.store'), $this->form())->assertSessionHasNoErrors();

        app(SettingsService::class)->set('service.intake_photo_required', true);
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000881']))->assertSessionHasErrors('intake_photos');

        // ⓘ abos-64: অন্য ধরন (.bmp) ফেরত, কাজও তৈরি হয় না
        $bmp = UploadedFile::fake()->create('scratch.bmp', 10, 'image/bmp');
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000883', 'intake_photos' => [$bmp]]))->assertSessionHasErrors('intake_photos.0');
        $this->assertFalse(JobCard::query()->where('customer_phone', '01711000883')->exists());

        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000882', 'intake_photos' => [$this->png('front.png'), $this->png('back.png')]]))
            ->assertSessionHasNoErrors();
        $job = JobCard::query()->where('customer_phone', '01711000882')->firstOrFail();
        $this->assertCount(2, (array) $job->intake_photo_ids);

        $job->forceFill(['status' => JobCard::READY, 'outcome' => JobCard::DECLINED, 'diagnosis_fee' => '0'])->save();
        $job->lines()->delete();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-intake-photos', false);
    }

    /** @param  array<string, mixed>  $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000880', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];
    }

    private function png(string $name): UploadedFile
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 120, 20));
        $path = (string) tempnam(sys_get_temp_dir(), 'svcin');
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }
}
