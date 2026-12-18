<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobCardService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৮ — ব্যাটারির মাপ জমায় আর দেওয়ার আগে।
 *
 * ⓘ যা ধরে: জমায় % আর চক্র বাঁচে; জমার ধাপে দেওয়ার মাপ ফেরে; ১০০-এর বেশি ফেরে; মেরামতে বাঁচে; পাতায় আগে → পরে।
 */
final class TheBatteryIsMeasuredInAndOutTest extends TestCase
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
        $settings->set('service.sms.on_progress', false);
    }

    public function test_the_reading_before_and_after_is_kept(): void
    {
        $job = app(JobCardService::class)->receive(['customer_name' => 'Rahim', 'customer_phone' => '01700000138', 'device_type' => 'phone',
            'brand' => 'Test', 'model' => 'T1', 'problem' => 'Battery drains', 'battery_in' => '71', 'cycles_in' => '812']);
        $this->assertSame(71, (int) $job->fresh()->battery_in);
        $this->assertSame(812, (int) $job->fresh()->cycles_in);

        $url = route('service.job.battery', ['job' => $job->id]);
        $this->post($url, ['battery_out' => 100])->assertSessionHasErrors('battery_out');

        $job->forceFill(['status' => JobCard::IN_REPAIR])->save();
        $this->post($url, ['battery_out' => 101])->assertSessionHasErrors('battery_out');
        $this->post($url, ['battery_out' => 100, 'cycles_out' => 0])->assertSessionHasNoErrors();
        $this->assertSame(100, (int) $job->fresh()->battery_out);

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-battery', false)->assertSee('71%')->assertSee('100%');
    }
}
