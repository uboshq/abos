<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\MembershipBenefits;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ abos-64-এর ডেমো (CO, ২০ ডিসেম্বর ২০২৬) — অতিথির পাতার "সদস্যপদ, প্যাকেজ আর ওয়ালেট" ঘর:
 *   - স্থগিত সদস্যপদও ঘরে, "স্থগিত, … পর্যন্ত" — "কিছু নেই" নয়;
 *   - এই মেয়াদে সেবা ধরে কয়টা ফ্রি সেশন বাকি, মেয়াদ শেষের তারিখসহ; একটা দিলে কমে;
 *   - সদস্যপদের দাম দায়ে বসে আর মেয়াদ জুড়ে দিনে দিনে আয়ে নামে (IFRS 15) — স্থগিত থাকাকালে নামে না।
 */
final class TheGuestPageShowsAPausedMembershipAndItsFreeSessionsLeftTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private Customer $customer;

    private Service $service;

    private Membership $membership;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();

        $product = Product::query()->create([
            'code' => 'BW-BLOW-GPM', 'name_en' => 'Blow dry GPM', 'is_service' => true, 'sale_price' => '1000',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'BLOW-GPM', 'name_en' => 'Blow dry GPM', 'duration_min' => 30, 'price' => '1000',
            'product_id' => $product->id,
        ]);
        $plan = MembershipPlan::query()->create([
            'name_en' => 'Gold GPM', 'period' => 'month', 'price' => '3000', 'is_active' => true, 'freeze_max_days' => 15,
            'benefits' => ['discount_percent' => '10', 'free' => [(string) $this->service->id => 2]],
        ]);
        $this->membership = Membership::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $this->customer->id, 'sold_branch_id' => $this->branch, 'price' => '3000',
            'starts_on' => CarbonImmutable::today()->subDays(3)->toDateString(), 'ends_on' => CarbonImmutable::today()->addDays(26)->toDateString(),
            'state' => Holding::ACTIVE, 'benefits' => $plan->benefits,
        ]);
    }

    private function page(): \Illuminate\Testing\TestResponse
    {
        return $this->get(route('beauty.customer.show', $this->customer->public_id))->assertOk();
    }

    public function test_the_free_sessions_left_show_by_service_and_go_down_when_one_is_given(): void
    {
        $this->page()->assertSee('data-guest-free="'.$this->service->id.'"', false)
            ->assertSee(__('beauty::guest.free_left', ['service' => 'Blow dry GPM', 'left' => 2, 'total' => 2]))
            ->assertSee(__('beauty::guest.until', ['date' => CarbonImmutable::today()->addDays(26)->format('d/m/Y')]));

        $at = Carbon::today()->setTime(12, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => BookingFlow::IN_SERVICE,
            'customer_id' => $this->customer->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30),
        ]);
        AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(30), 'price' => '1000',
        ]);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => (int) Warehouse::query()->where('is_default', true)->value('id')])
            ->assertSessionHasNoErrors();

        $this->page()->assertSee(__('beauty::guest.free_left', ['service' => 'Blow dry GPM', 'left' => 1, 'total' => 2]));
    }

    public function test_a_paused_membership_stays_in_the_box_with_its_date(): void
    {
        $paused = app(MembershipBenefits::class)->freeze($this->membership, 5, auth()->user(), CarbonImmutable::today());

        $this->page()->assertSee('data-guest-holding="membership"', false)
            ->assertSee('data-guest-holding-paused', false)
            ->assertSee(__('beauty::guest.paused_until', ['date' => $paused->frozen_until->format('d/m')]))
            ->assertDontSee(__('beauty::guest.no_prepaid'));
    }

    public function test_the_membership_price_is_earned_day_by_day_over_the_term_and_not_while_paused(): void
    {
        // ⓘ ৩০ দিনের মেয়াদ, শুরুর দিনসহ ৪ দিন গেছে — ৩০০০ × ৪/৩০ = ৪০০ আয়ে, বাকিটা দায়ে
        app(PrepaidEngine::class)->accrue(CarbonImmutable::today());
        $this->assertSame('400.0000', bcadd((string) $this->membership->fresh()->released, '0', 4));

        app(PrepaidEngine::class)->accrue(CarbonImmutable::today()); // ⓘ একই দিনে দুবার নয়
        $this->assertSame('400.0000', bcadd((string) $this->membership->fresh()->released, '0', 4));

        app(MembershipBenefits::class)->freeze($this->membership->fresh(), 5, auth()->user(), CarbonImmutable::today());
        app(PrepaidEngine::class)->accrue(CarbonImmutable::today()->addDay());
        $this->assertSame('400.0000', bcadd((string) $this->membership->fresh()->released, '0', 4), 'nothing is earned while paused');
    }
}
