<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobCardService;
use App\Modules\Service\Services\WarrantyCheck;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৭: আমাদের মেরামতের ওয়ারেন্টিতে যন্ত্র ফেরত এলে বিনা টাকার কাজ, আগের কাজের সাথে বাঁধা।
 *
 * ⓘ যা ধরে: ওয়ারেন্টি চললে জমা নিজে "নিজেরা সারাই" (টাকার কাজ নয়), আগের কাজ আর দোকানের ওয়ারেন্টির দিন লেখা থাকে;
 *   মানুষ চাইলে টাকার কাজও বাছতে পারেন; পানি-দাগে ওয়ারেন্টি বাতিল; মেয়াদ পেরোলে আগের মতো টাকার কাজ; পাতায় দেখা যায়।
 */
final class ARepairUnderOurWarrantyComesBackFreeTest extends TestCase
{
    use RefreshDatabase;

    private const IMEI = '356938035643809';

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

    public function test_a_comeback_in_warranty_is_our_own_repair_tied_to_the_first_job(): void
    {
        $first = $this->delivered(now()->addDays(20)->toDateString());

        $verdict = app(WarrantyCheck::class)->check(self::IMEI);
        $this->assertSame(JobCard::OWN_REPAIR, $verdict['kind']);
        $this->assertSame($first->id, $verdict['rework_of']?->id);
        $this->assertContains(JobCard::OUTSIDE, $verdict['kinds'], 'মানুষ টাকার কাজও বাছতে পারেন (অন্য সমস্যা হলে)।');

        $job = app(JobCardService::class)->receive($this->form());
        $this->assertSame(JobCard::OWN_REPAIR, $job->intake_kind);
        $this->assertFalse($job->isChargeable(), '⛔ নিজের ওয়ারেন্টির কাজে গ্রাহকের কাছে আবার টাকা।');
        $this->assertSame($first->id, (int) $job->rework_of_id);
        $this->assertSame(JobCard::SHOP_WARRANTY, $job->warranty_kind);
        $this->assertSame(now()->addDays(20)->toDateString(), $job->fresh()->warranty_to?->toDateString());

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee(__('service::field.rework_of'))->assertSee($first->document_no);
    }

    public function test_the_counter_may_still_choose_a_paid_job(): void
    {
        $this->delivered(now()->addDays(20)->toDateString());

        $job = app(JobCardService::class)->receive($this->form(['intake_kind' => JobCard::OUTSIDE]));
        $this->assertSame(JobCard::OUTSIDE, $job->intake_kind);
        $this->assertNull($job->rework_of_id);
    }

    public function test_water_or_an_expired_warranty_means_a_paid_job(): void
    {
        $this->delivered(now()->addDays(20)->toDateString());
        $wet = app(WarrantyCheck::class)->check(self::IMEI, ['water_damage']);
        $this->assertSame(JobCard::OUTSIDE, $wet['kind'], '⛔ পানি-দাগেও বিনা টাকার কাজ।');
        $this->assertTrue($wet['rework_void']);

        JobCard::query()->update(['repair_warranty_to' => now()->subDay()->toDateString()]);
        $late = app(WarrantyCheck::class)->check(self::IMEI);
        $this->assertSame(JobCard::OUTSIDE, $late['kind'], '⛔ মেয়াদ পেরোনো মেরামতেও বিনা টাকার কাজ।');
        $this->assertNull($late['rework_of']);
    }

    private function delivered(string $until): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-RW-1', 'received_at' => now()->subDays(40),
            'intake_kind' => JobCard::OUTSIDE, 'status' => JobCard::DELIVERED, 'customer_name' => 'Rahim', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'imei1' => self::IMEI, 'delivered_at' => now()->subDays(10), 'repair_warranty_to' => $until,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function form(array $extra = []): array
    {
        return [
            'customer_name' => 'Rahim', 'customer_phone' => '01700000000', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'imei1' => self::IMEI, 'problem' => 'Screen flickers again', ...$extra,
        ];
    }
}
