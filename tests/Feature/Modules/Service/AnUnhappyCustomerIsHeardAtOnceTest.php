<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৩: কম নম্বর দেওয়া গ্রাহকের খবর ম্যানেজারের কাছে তখনই ([[UnhappyCustomer]])।
 *
 * ⓘ যা ধরে: ১–২ তারায় সেটিংসের চাবিওয়ালার কাছে খবর যায় (গ্রাহকের নাম-ফোন সহ); ৪ তারায় যায় না; সীমা ০ হলে বন্ধ।
 */
final class AnUnhappyCustomerIsHeardAtOnceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_a_low_score_reaches_the_manager_and_a_good_one_does_not(): void
    {
        $sad = $this->delivered();
        $happy = $this->delivered();

        $this->post(route('service.track.rate', ['code' => $sad->public_id]), ['score' => 1, 'note' => 'still not charging'])->assertRedirect();
        $this->post(route('service.track.rate', ['code' => $happy->public_id]), ['score' => 4])->assertRedirect();

        $notes = Notification::query()->where('type', 'service.csat_low')->where('user_id', $this->owner->id)->get();
        $this->assertCount(1, $notes, '⛔ অখুশি গ্রাহকের খবর ম্যানেজারের কাছে যায়নি, বা খুশি গ্রাহকেরটাও গেছে।');
        $this->assertStringContainsString($sad->document_no, (string) $notes->first()->title);
    }

    public function test_zero_turns_it_off(): void
    {
        app(SettingsService::class)->set('service.csat.alert_below', 0);
        $job = $this->delivered();

        $this->post(route('service.track.rate', ['code' => $job->public_id]), ['score' => 1])->assertRedirect();
        $this->assertSame(0, Notification::query()->where('type', 'service.csat_low')->count());
    }

    private function delivered(): JobCard
    {
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-C-'.uniqid(), 'received_at' => now()->subDays(3),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED, 'customer_name' => 'Rahim', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'charging', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'outcome' => JobCard::REPAIRED, 'delivered_at' => now()->subDay(),
        ])->fresh();
    }
}
