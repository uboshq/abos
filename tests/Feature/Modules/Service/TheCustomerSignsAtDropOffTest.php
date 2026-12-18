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
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ২০: জমার সময় গ্রাহকের সই।
 *
 * ⓘ যা ধরে: সেটিং বন্ধ থাকলে সই ছাড়াও জমা হয়; চালু হলে সই ছাড়া নয়; PNG ছাড়া অন্য কিছু নয়; সই রাখা আর কাজের পাতায় দেখা যায়।
 */
final class TheCustomerSignsAtDropOffTest extends TestCase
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
        $settings->set('service.sms.on_intake', false);
    }

    public function test_off_takes_it_without_a_signature(): void
    {
        $this->post(route('service.job.store'), $this->form())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(JobCard::query()->latest('id')->firstOrFail()->intake_signature);
    }

    public function test_on_needs_a_real_signature_and_shows_it(): void
    {
        app(SettingsService::class)->set('service.intake_signature', true);
        $this->get(route('service.job.create'))->assertOk()->assertSee('data-intake-signature', false);

        $this->post(route('service.job.store'), $this->form())->assertSessionHasErrors('intake_signature');
        $this->post(route('service.job.store'), $this->form(['intake_signature' => 'data:image/svg+xml;base64,PHN2Zz4=']))->assertSessionHasErrors('intake_signature');
        $this->assertSame(0, JobCard::query()->count());

        $this->post(route('service.job.store'), $this->form(['intake_signature' => $this->png(), 'intake_signer' => 'Rahim']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->assertSame('Rahim', $job->intake_signer);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-intake-signed', false);
    }

    /** @param array<string, string> $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000999', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(20, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 2, 2, 18, 18, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image, null, 0);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
