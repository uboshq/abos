<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\PickupSlots;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৪৫: যন্ত্র নিতে আসার সময়-স্লট।
 *
 * ⓘ যা ধরে: সেটিং বন্ধ = কিছু নেই; প্রস্তুত না হলে নেই; স্লট খোলা সময়ের ভিতরে, এক ঘণ্টা পরে; ভরা স্লট আর দেওয়া হয় না;
 *   ট্র্যাক পাতা থেকে বাছা; কাউন্টারের দিনের তালিকায় দেখা।
 */
final class ACustomerPicksATimeToCollectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.hours.open', '10:00');
        $settings->set('service.hours.close', '18:00');
        $settings->set('service.hours.closed_days', '');
        Carbon::setTestNow(Carbon::parse('2027-03-10 09:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function job(string $phone, string $status = JobCard::READY): JobCard
    {
        return JobCard::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-P-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Rahim', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'stage_since' => now()]);
    }

    public function test_slots_are_offered_booked_and_filled(): void
    {
        $slots = app(PickupSlots::class);
        $a = $this->job('01711000145');
        $this->assertTrue($slots->offered($a)->isEmpty(), 'off by default');

        app(SettingsService::class)->set('service.pickup_slots', true);
        app(SettingsService::class)->set('service.pickup_slot_capacity', 1);
        $this->assertTrue($slots->offered($this->job('01711000146', JobCard::IN_REPAIR))->isEmpty(), 'only ready jobs');
        $offered = $slots->offered($a);
        $this->assertSame('2027-03-10 10:00', $offered->first()->format('Y-m-d H:i'), 'first open slot an hour away');
        $this->assertTrue($offered->every(fn (Carbon $c) => $c->format('H:i') >= '10:00' && $c->format('H:i') <= '17:30'));

        $this->get(route('service.track.show', ['code' => $a->public_id]))->assertOk()->assertSee('data-pickup', false);
        $this->post(route('service.track.pickup', ['code' => $a->public_id]), ['slot' => '2027-03-10 11:00'])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-10 11:00', $a->fresh()->pickup_slot_at->format('Y-m-d H:i'));

        $b = $this->job('01711000147');
        $this->assertFalse($slots->offered($b)->contains(fn (Carbon $c) => $c->format('Y-m-d H:i') === '2027-03-10 11:00'), 'full slot not offered');
        $this->post(route('service.track.pickup', ['code' => $b->public_id]), ['slot' => '2027-03-10 11:00'])->assertSessionHasErrors('slot');
        $this->post(route('service.track.pickup', ['code' => $b->public_id]), ['slot' => '2027-03-10 03:00'])->assertSessionHasErrors('slot');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('service.pickup.index'))->assertOk()->assertSee($a->document_no);
    }
}
