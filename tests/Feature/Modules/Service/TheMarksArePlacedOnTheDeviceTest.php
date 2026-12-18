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
 * ⭐ সার্ভিসের ফাঁক ১৬২ — জমার সময় দাগ-ফাটল কোথায় (জায়গা × চিহ্ন, [[JobCard::cleanZones()]])।
 *
 * ⓘ যা ধরে: জায়গা ধরে চিহ্ন জমা হয়, ফাঁকা জায়গা বাদ; অচেনা জায়গা বা চিহ্ন ফেরে; কাজের পাতায় আর স্লিপে দেখা যায়;
 *   কিছু না দিলে খালি।
 */
final class TheMarksArePlacedOnTheDeviceTest extends TestCase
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
        $settings->set('service.sms.on_intake', false);
    }

    /** @param  array<string, mixed>  $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000162', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];
    }

    public function test_the_marks_are_kept_by_part_and_shown(): void
    {
        $this->get(route('service.job.create'))->assertOk()->assertSee('data-condition-zones', false)->assertSee('name="condition_zones[screen][]"', false);

        $this->post(route('service.job.store'), $this->form(['condition_zones' => ['roof' => ['scratch']]]))->assertSessionHasErrors('condition_zones');
        $this->post(route('service.job.store'), $this->form(['condition_zones' => ['screen' => ['burnt']]]))->assertSessionHasErrors('condition_zones.screen.0');

        $this->post(route('service.job.store'), $this->form(['condition_zones' => ['screen' => ['scratch', 'crack'], 'back' => [], 'camera' => ['missing']]]))
            ->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        // ⓘ sv24: MySQL-এর JSON কলাম চাবির ক্রম নিজে সাজায় — অংশের ক্রম অর্থহীন, প্রতিটা অংশের চিহ্ন আর তার ক্রমই আসল
        $zones = $job->condition_zones;
        ksort($zones);
        $this->assertSame(['camera' => ['missing'], 'screen' => ['scratch', 'crack']], $zones);

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-condition-zones-shown', false)
            ->assertSee(__('service::field.zone_is.camera'));
        $this->get(route('service.job.slip', ['job' => $job->id]))->assertOk();

        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000163']))->assertSessionHasNoErrors();
        $this->assertNull(JobCard::query()->latest('id')->firstOrFail()->condition_zones);
    }
}
