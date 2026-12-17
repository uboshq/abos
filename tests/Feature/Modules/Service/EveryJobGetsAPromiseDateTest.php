<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Services\JobCardService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪০ — ঠিক-করা দেওয়ার দিন ([[JobCardService::defaultPromise()]])।
 *
 * ⓘ যা ধরে: সেটিং ০ = তারিখ নেই; ৪ দিন = জমার ৪ দিন পর; জরুরিতে ২; কাউন্টারের দেওয়া তারিখই থাকে।
 */
final class EveryJobGetsAPromiseDateTest extends TestCase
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

    private function receive(array $extra = []): ?string
    {
        static $n = 0;
        $n++;

        return app(JobCardService::class)->receive(['customer_name' => 'Rahim', 'customer_phone' => '0170000014'.$n, 'device_type' => 'laptop',
            'brand' => 'Test', 'model' => 'L'.$n, 'problem' => 'No power', ...$extra])->fresh()->promised_on?->toDateString();
    }

    public function test_an_empty_promise_takes_the_days_set_for_the_device(): void
    {
        $this->assertNull($this->receive());

        app(SettingsService::class)->set('service.promise_days.laptop', 4);
        $this->assertSame(now()->addDays(4)->toDateString(), $this->receive());
        $this->assertSame(now()->addDays(2)->toDateString(), $this->receive(['express' => true]));
        $this->assertSame(now()->addDays(9)->toDateString(), $this->receive(['promised_on' => now()->addDays(9)->toDateString()]));
    }
}
