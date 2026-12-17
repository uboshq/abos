<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\FieldService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৮ — টেকনিশিয়ানের হাতের পর্দায় আজকের বাড়ির ভিজিট (সময় ধরে, ফোন/ম্যাপ, "পথে" সেখান থেকেই)।
 *
 * ⓘ যা ধরে: নিজের আজকের ভিজিট দেখা যায়, আগে-পরে সময়ের ক্রমে; কালকেরটা আর অন্যের ভিজিট দেখা যায় না;
 *   "পথে" চাপলে হাতের পর্দায় ফেরে আর ভিজিট "পথে" হয়; ভিজিটের পাতা থেকে চাপলে আগের মতো ভিজিটের পাতায় ফেরে।
 */
final class TheTechnicianSeesTodaysVisitsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Technician $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $this->tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
    }

    public function test_my_page_lists_todays_visits_in_time_order_and_starts_one(): void
    {
        $late = $this->visit($this->tech, 'Late Road 9', today()->setTime(16, 0));
        $early = $this->visit($this->tech, 'Early Road 1', today()->setTime(9, 30));
        $this->visit($this->tech, 'Tomorrow Road 5', today()->addDay()->setTime(10, 0));
        $user = User::factory()->create();
        $user->companies()->syncWithoutDetaching([CompanyContext::id() => ['is_active' => true]]);
        $other = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
        $this->visit($other, 'Someone Else Road 7', today()->setTime(12, 0));

        $this->get(route('service.my.index'))->assertOk()
            ->assertSee('data-my-visit="'.$early->id.'"', false)->assertSee('data-my-visit="'.$late->id.'"', false)
            ->assertSeeInOrder(['Early Road 1', 'Late Road 9'])->assertSee('tel:01700000002', false)
            ->assertDontSee('Tomorrow Road 5')->assertDontSee('Someone Else Road 7');

        $this->post(route('service.field.start', ['visit' => $early->id]), ['from' => 'my'])->assertRedirect(route('service.my.index'));
        $this->assertSame(FieldVisit::ON_THE_WAY, $early->fresh()->state);

        $this->post(route('service.field.start', ['visit' => $late->id]))->assertRedirect(route('service.field.show', ['visit' => $late->id]));
    }

    private function visit(Technician $tech, string $address, \Illuminate\Support\Carbon $at): FieldVisit
    {
        $visit = app(FieldService::class)->schedule($this->job(), ['technician_id' => $tech->id, 'address' => $address,
            'contact_phone' => '01700-000002', 'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'duration_minutes' => 60]);
        $visit->forceFill(['scheduled_at' => $at])->save();

        return $visit->fresh();
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-M-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'laptop', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'fan', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
