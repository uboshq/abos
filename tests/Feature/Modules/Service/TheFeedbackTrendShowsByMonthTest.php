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
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৬৭: গ্রাহকের মতামতের মাসভিত্তিক ধারা।
 *
 * ⓘ যা ধরে: শেষ ১২ মাসের প্রতি মাসে কতজন আর খুশি% − অখুশি%; ১২ মাসের আগের মতামত ধারায় নেই।
 */
final class TheFeedbackTrendShowsByMonthTest extends TestCase
{
    use RefreshDatabase;

    private function rated(int $score, Carbon $at): void
    {
        JobCard::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-CS-'.uniqid(), 'received_at' => $at->copy()->subDays(2),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED, 'customer_name' => 'Rahim', 'customer_phone' => '01711000167',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'no power', 'stage_since' => $at])
            ->forceFill(['csat_score' => $score, 'csat_at' => $at])->save();
    }

    public function test_the_feedback_page_shows_twelve_months(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-15 12:00'));
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->rated(5, Carbon::parse('2027-03-10 10:00'));
        $this->rated(1, Carbon::parse('2027-03-11 10:00'));
        $this->rated(4, Carbon::parse('2027-01-05 10:00'));
        $this->rated(5, Carbon::parse('2026-01-05 10:00')); // ১২ মাসের আগের

        $page = $this->get(route('service.report.csat'))->assertOk()->assertSee('data-csat-trend', false)->getContent();

        $this->assertSame(12, substr_count($page, 'data-csat-month="'));
        $this->assertMatchesRegularExpression('/data-csat-month="2027-03".*?data-csat-month-count>2<.*?data-csat-month-score>0</s', $page);
        $this->assertMatchesRegularExpression('/data-csat-month="2027-01".*?data-csat-month-count>1<.*?data-csat-month-score>100</s', $page);
        $this->assertStringNotContainsString('data-csat-month="2026-01"', $page);
    }
}
