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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৪৫: কার্ডের পাতায় WhatsApp বোতাম ([[JobCard::whatsappUrl()]]).
 *
 * ⓘ যা ধরে: বাংলাদেশি নম্বরে wa.me লিংক, লেখায় কাজের নম্বর আর অবস্থার পাতা; নম্বর ঠিক না হলে বোতাম নেই।
 */
final class TheCounterWritesOnWhatsAppTest extends TestCase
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
    }

    public function test_the_button_opens_whatsapp_with_the_status_written(): void
    {
        $job = $this->job('01711222777');
        $url = (string) $job->whatsappUrl('Shop');

        $this->assertStringStartsWith('https://wa.me/8801711222777?text=', $url);
        $text = rawurldecode(substr($url, strpos($url, '=') + 1));
        $this->assertStringContainsString((string) $job->document_no, $text);
        $this->assertStringContainsString(route('service.track.show', ['code' => $job->public_id]), $text);

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-whatsapp', false);
    }

    public function test_no_button_without_a_good_number(): void
    {
        $job = $this->job('12345');

        $this->assertNull($job->whatsappUrl());
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertDontSee('data-job-whatsapp', false);
    }

    private function job(string $phone): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-W-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
