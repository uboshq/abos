<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\CustomerFlag;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৪ — গ্রাহকের সতর্কতা ফোন ধরে ([[CustomerFlag]])।
 *
 * ⓘ যা ধরে: জবের পাতা থেকে সতর্কতা যোগ হয়, একই ফোনের (অন্য লেখায়, +880…) আরেক জবের মাথায় দেখায়; অচেনা ধরন ফেরে;
 *   একই ধরন দুবার দিলে একটাই সারি; তালিকা থেকে সরাতে কারণ লাগে, সরালে জবে আর দেখায় না।
 */
final class TheCounterKnowsThisCustomerTest extends TestCase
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
    }

    private function job(string $phone): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-FLG-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    public function test_an_alert_follows_the_phone_to_every_job(): void
    {
        $first = $this->job('01712-345678');
        $second = $this->job('+8801712345678');

        $this->post(route('service.job.flag', ['job' => $first->id]), ['kind' => 'nobody'])->assertSessionHasErrors('kind');
        $this->post(route('service.job.flag', ['job' => $first->id]), ['kind' => 'bad_payer', 'note' => 'Owes 2000'])->assertSessionHasNoErrors();
        $this->post(route('service.job.flag', ['job' => $first->id]), ['kind' => 'bad_payer', 'note' => 'Owes 3000'])->assertSessionHasNoErrors();
        $this->assertSame(1, CustomerFlag::query()->count());
        $flag = CustomerFlag::query()->firstOrFail();
        $this->assertSame('8801712345678', $flag->phone);
        $this->assertSame('Owes 3000', $flag->note);

        $this->get(route('service.job.show', ['job' => $second->id]))->assertOk()->assertSee('data-customer-flag="bad_payer"', false);
        $this->get(route('service.job.show', ['job' => $this->job('01800000000')->id]))->assertOk()->assertDontSee('data-customer-flag=', false);

        $this->get(route('service.flags.index'))->assertOk()->assertSee('8801712345678');
        $this->delete(route('service.flags.destroy', ['flag' => $flag->id]))->assertSessionHasErrors('why');
        $this->delete(route('service.flags.destroy', ['flag' => $flag->id]), ['why' => 'Paid in full'])->assertSessionHasNoErrors();
        $this->get(route('service.job.show', ['job' => $second->id]))->assertDontSee('data-customer-flag=', false);
    }
}
