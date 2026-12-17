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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৫১: মেরামত হয় না এমন যন্ত্রের চিঠি।
 *
 * ⓘ যা ধরে: সারানো কাজে কারণ লেখা যায় না, চিঠিও নেই; "সারানো গেল না" কাজে কারণ লিখলে চিঠি ছাপা হয়; ভুল কারণ ফেরত।
 */
final class ADeviceThatCannotBeRepairedGetsALetterTest extends TestCase
{
    use RefreshDatabase;

    private function job(string $outcome): JobCard
    {
        return JobCard::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-BER-'.uniqid(), 'received_at' => now()->subDays(3),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'outcome' => $outcome, 'customer_name' => 'Rahim', 'customer_phone' => '01711000151',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'dead after water', 'diagnosis' => 'board corroded', 'stage_since' => now()]);
    }

    public function test_the_letter_needs_an_unrepairable_job_and_a_reason(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $fixed = $this->job(JobCard::REPAIRED);
        $this->post(route('service.job.ber', ['job' => $fixed->id]), ['ber_reason' => 'board_damage'])->assertSessionHasErrors('ber_reason');
        $this->get(route('service.job.ber.print', ['job' => $fixed->id]))->assertNotFound();

        $dead = $this->job(JobCard::UNREPAIRABLE);
        $this->get(route('service.job.ber.print', ['job' => $dead->id]))->assertNotFound();
        $this->get(route('service.job.show', ['job' => $dead->id]))->assertOk()->assertSee('data-ber', false);
        $this->post(route('service.job.ber', ['job' => $dead->id]), ['ber_reason' => 'not_a_reason'])->assertSessionHasErrors('ber_reason');
        $this->post(route('service.job.ber', ['job' => $dead->id]), ['ber_reason' => 'liquid_damage', 'ber_value' => '12000', 'ber_note' => 'water inside'])->assertSessionHasNoErrors();

        $this->assertSame('liquid_damage', $dead->fresh()->ber_reason);
        $this->get(route('service.job.ber.print', ['job' => $dead->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
