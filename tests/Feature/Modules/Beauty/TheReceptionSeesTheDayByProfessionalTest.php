<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ রিসেপশনের ক্যালেন্ডার — কর্মী ধরে কলাম, বুকিং তার সময়ে, অবস্থার নাম লেখায়, আয় শুধু রিপোর্টের চাবিওয়ালার (নমুনা B0 ট্যাব ১)।
 */
class TheReceptionSeesTheDayByProfessionalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_booking_sits_in_its_professionals_column_with_its_state_in_words(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set((int) $company->id, $branchId);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);

        DB::table('bw_branch_profiles')->insert(['company_id' => $company->id, 'branch_id' => $branchId, 'timezone' => 'Asia/Dhaka',
            'opens' => json_encode(array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['10:00', '20:00']])),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        $pro = Professional::query()->create(['display_name' => 'Rumana Akter', 'home_branch_id' => $branchId]);
        DB::table('bw_shifts')->insert(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $branchId, 'date' => '2028-03-06',
            'start' => '10:00', 'end' => '20:00', 'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        $svc = Service::query()->create(['code' => 'HCOL', 'name_en' => 'Hair colour', 'name_bn' => 'হেয়ার কালার', 'duration_min' => 60, 'price' => '3500']);

        app(BookingEngine::class)->book(new BookingRequest((int) $company->id, $branchId, null, 'desk',
            CarbonImmutable::parse('2028-03-06 06:00:00', 'UTC'), [['service_id' => $svc->id, 'professional_id' => $pro->id]]), 'cal-1');

        $page = $this->get(route('beauty.calendar', ['date' => '2028-03-06']));

        $page->assertOk();
        $page->assertSee('Rumana Akter');
        $page->assertSee('data-calendar-card=', false);
        $page->assertSee('12:00'); // ঢাকার সময়ে দেখায় (০৬:০০ UTC)
        $page->assertSee(__('beauty::calendar.state.confirmed'));
        $page->assertSee('data-calendar-revenue', false);
    }

    public function test_the_card_moves_through_arrived_in_service_completed_and_a_cancel_needs_a_reason(): void
    {
        $this->test_the_booking_sits_in_its_professionals_column_with_its_state_in_words();
        $pid = (string) DB::table('bw_appointments')->value('public_id');
        $url = route('beauty.appointment.move', ['appointment' => $pid]);

        $this->post($url, ['to' => 'cancelled'])->assertSessionHasErrors('reason');
        foreach (['arrived', 'in_service', 'completed'] as $to) {
            $this->post($url, ['to' => $to])->assertSessionHasNoErrors();
        }

        $this->assertSame('completed', DB::table('bw_appointments')->value('state'));
        $this->assertSame(['confirmed', 'arrived', 'in_service', 'completed'], DB::table('bw_appointment_states')->orderBy('id')->pluck('to')->all());
        $this->post($url, ['to' => 'arrived'])->assertSessionHasErrors('state');
    }

    public function test_a_stranger_is_sent_to_the_login(): void
    {
        $this->get('/beauty/calendar')->assertRedirect();
    }
}
