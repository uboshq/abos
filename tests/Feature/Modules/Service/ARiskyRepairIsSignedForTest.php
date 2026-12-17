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
 * ⭐ সার্ভিসের ফাঁক ১২০ — ঝুঁকির মেরামত: কোটেশনে টিক দেওয়া ঝুঁকি কাজে থাকে আর সম্মতির জায়গায় দেখায়; তখন ফোনে "হ্যাঁ" নয়,
 *    আর সই-সেটিং বন্ধ থাকলেও সই আর নাম লাগে; সই দিলে "হ্যাঁ" হয়। ঝুঁকি ছাড়া কোটেশনে আগের মতো।
 */
final class ARiskyRepairIsSignedForTest extends TestCase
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
        $settings->set('service.quote_signature', false);
    }

    public function test_a_risky_quote_needs_a_signed_yes(): void
    {
        $quote = ['diagnosis' => 'Liquid inside, board corrosion', 'diagnosis_fee' => '0',
            'lines' => [['kind' => 'labour', 'description' => 'Board clean', 'qty' => '1', 'unit_price' => '800']]];
        $job = $this->job();
        $this->post(route('service.job.quote', ['job' => $job->id]), $quote + ['risks' => ['liquid_damage', 'nonsense']])->assertSessionHasErrors('risks.1');
        $this->post(route('service.job.quote', ['job' => $job->id]), $quote + ['risks' => ['liquid_damage', 'data_loss']])->assertSessionHasNoErrors();
        $job->refresh();
        $this->assertSame(['liquid_damage', 'data_loss'], $job->risk_kinds);
        $this->assertSame(JobCard::AWAITING_CONSENT, $job->status);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-risk-waiver', false);

        $this->post(route('service.job.consent', ['job' => $job->id]), ['answer' => 'yes', 'via' => 'phone'])->assertSessionHasErrors('via');
        $this->post(route('service.job.consent', ['job' => $job->id]), ['answer' => 'yes', 'via' => 'in_store'])->assertSessionHasErrors('signature');
        $this->post(route('service.job.consent', ['job' => $job->id]), ['answer' => 'yes', 'via' => 'in_store', 'signer_name' => 'Rahim', 'signature' => $this->png()])
            ->assertSessionHasNoErrors();
        $this->assertSame('approved', $job->fresh()->consent_state);
        $this->assertSame('Rahim', $job->fresh()->consent_signer);

        // ⓘ ঝুঁকি ছাড়া — সেটিং বন্ধ, ফোনে "হ্যাঁ" আগের মতো
        $plain = $this->job();
        $this->post(route('service.job.quote', ['job' => $plain->id]), $quote)->assertSessionHasNoErrors();
        $this->assertNull($plain->fresh()->risk_kinds);
        $this->post(route('service.job.consent', ['job' => $plain->id]), ['answer' => 'yes', 'via' => 'phone'])->assertSessionHasNoErrors();
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-R-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'wet', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(20, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 2, 2, 18, 18, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image, null, 0);
        $raw = (string) ob_get_clean();

        return 'data:image/png;base64,'.base64_encode($raw);
    }
}
