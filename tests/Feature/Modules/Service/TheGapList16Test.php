<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\EquipmentDowntime;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\FieldService;
use App\Modules\Service\Services\OpsReports;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ষোড়শ তালিকা (ফাঁক ৩৩৬–৩৫০): টেকনিশিয়ানের দিনের সীমা, কাজের দিন, কোম্পানির ছুটির দিন, যন্ত্র বন্ধ থাকার খাতা
 *   (ছাঁকনি, KPI, খবর, চুক্তির চালু-সময়, CSV), ভিজিটের রেটিং (KPI, কম রেটিং-এর খবর), সপ্তাহের হাতে-সময়, বোর্ডে ছুটি, দরজার ছবি।
 */
final class TheGapList16Test extends TestCase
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
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L16-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L16', 'customer_phone' => '01700000336',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    private function technician(array $with = []): Technician
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);

        return Technician::query()->create($with + ['branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
    }

    private function visit(Technician $tech, string $state, ?Carbon $at = null): FieldVisit
    {
        return FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id, 'technician_id' => $tech->id,
            'address' => 'Road 16', 'scheduled_at' => $at ?? now()->startOfDay()->addHours(10), 'duration_minutes' => 60, 'state' => $state]);
    }

    private function refusal(callable $fn): string
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }

        return '';
    }

    /** ⭐ ৩৩৬ + ৩৩৭ + ৩৩৮ + ৩৪৮ + ৩৪৯ — দিনের সীমা, কাজের দিন, ছুটির দিন; সপ্তাহের হাতে-সময় আর বোর্ড */
    public function test_day_limit_work_days_holidays_and_weekly_availability(): void
    {
        $monday = Carbon::today()->next(Carbon::MONDAY);
        $tech = $this->technician(['max_visits_per_day' => 1, 'work_days' => [1, 2, 3, 4, 5]]);
        $field = app(FieldService::class);
        $row = fn (Carbon $at, bool $emergency = false) => ['technician_id' => $tech->id, 'address' => 'Road 16', 'scheduled_at' => $at->toDateTimeString(),
            'duration_minutes' => 60, 'emergency' => $emergency];

        $field->schedule($this->job(), $row($monday->copy()->addHours(10)));
        $this->assertNotSame('', $this->refusal(fn () => $field->schedule($this->job(), $row($monday->copy()->addHours(14)))), 'the day limit of 1 is full');
        $this->assertNotSame('', $this->refusal(fn () => $field->schedule($this->job(), $row($monday->copy()->addDays(5)->addHours(10)))), 'Saturday is a day off');

        $tuesday = $monday->copy()->addDay();
        app(SettingsService::class)->set('service.field.holidays', $tuesday->toDateString()."\nnot-a-date");
        $this->assertSame([$tuesday->toDateString()], FieldService::holidays());
        $this->assertNotSame('', $this->refusal(fn () => $field->schedule($this->job(), $row($tuesday->copy()->addHours(10)))), 'company holiday');
        $this->assertInstanceOf(FieldVisit::class, $field->schedule($this->job(), $row($tuesday->copy()->addHours(10), true)), 'emergency goes on a holiday');

        $week = app(OpsReports::class)->availability($monday)->firstWhere('id', $tech->id);
        $this->assertNotNull($week);
        $this->assertSame('full', $week['days'][0]['state']);
        $this->assertSame('holiday', $week['days'][1]['state']);
        $this->assertSame('open', $week['days'][2]['state']);
        $this->assertSame('day_off', $week['days'][5]['state']);
        $this->assertSame(2, $week['booked']);

        $this->get(route('service.report.availability', ['week' => $monday->toDateString()]))->assertOk()->assertSee('data-avail-row="'.$tech->id.'"', false);
        $this->get(route('service.field.board', ['date' => $monday->toDateString(), 'view' => 'week']))->assertOk()
            ->assertSee('data-board-holiday', false)->assertSee('data-board-day-off', false);
    }

    /** ⭐ ৩৩৯ + ৩৪০ + ৩৪১ + ৩৪২ + ৩৪৩ + ৩৪৬ — যন্ত্র বন্ধ আর চালু, ছাঁকনি, KPI, খবর, CSV */
    public function test_equipment_downtime_log_filter_kpi_notice_and_csv(): void
    {
        app(SettingsService::class)->set('service.equipment.down_notice', true);
        $eq = Equipment::query()->create(['customer_name' => 'Site Co', 'customer_phone' => '01711000339', 'name' => 'Chiller',
            'serial_no' => 'C-'.uniqid(), 'interval_months' => 3, 'next_service_on' => now()->addMonth()->toDateString(), 'is_active' => true]);

        $this->post(route('service.equipment.down', ['equipment' => $eq->id]), ['down_note' => 'Compressor seized'])->assertRedirect();
        $this->post(route('service.equipment.down', ['equipment' => $eq->id]), ['down_note' => 'again'])->assertSessionHasErrors('down_note');
        $this->assertSame(1, EquipmentDowntime::query()->where('equipment_id', $eq->id)->whereNull('up_at')->count());
        $this->assertGreaterThanOrEqual(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.equipment_down')->count());

        $this->get(route('service.equipment.index', ['down' => 1]))->assertOk()->assertSee('data-down-row', false);

        EquipmentDowntime::query()->where('equipment_id', $eq->id)->update(['down_at' => now()->subHours(5)]);
        $this->post(route('service.equipment.up', ['equipment' => $eq->id]))->assertRedirect();
        $this->assertSame(0, EquipmentDowntime::query()->where('equipment_id', $eq->id)->whereNull('up_at')->count());

        $kpi = app(ServiceKpis::class)->downtime(now()->subDay(), now()->addMinute());
        $this->assertGreaterThanOrEqual(5, $kpi['hours']);
        $this->assertSame(0, $kpi['down_now']);

        $csv = $this->get(route('service.equipment.downtimes_csv'));
        $csv->assertOk();
        $this->assertStringContainsString('Compressor seized', $csv->streamedContent());
    }

    /** ⭐ ৩৪৪ + ৩৪৫ + ৩৪৭ — ভিজিটের রেটিং, KPI, কম রেটিং-এর খবর */
    public function test_visit_rating_kpi_and_low_rating_notice(): void
    {
        $tech = $this->technician();
        $ratings = app(ServiceKpis::class)->visitRatings(now()->subDay(), now()->addDay());
        $this->assertIsArray($ratings);

        app(SettingsService::class)->set('service.field.low_rating_notice', 2);
        $visit = $this->visit($tech, FieldVisit::DONE);
        $visit->forceFill(['visit_rating' => 1, 'visit_comment' => 'Rude', 'finished_at' => now()])->save();
        $ctl = app(\App\Modules\Service\Http\Controllers\FieldVisitController::class);
        (new \ReflectionMethod($ctl, 'tellLowRating'))->invoke($ctl, $visit);
        $this->assertSame(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.low_rating')->count());

        $good = $this->visit($tech, FieldVisit::DONE);
        $good->forceFill(['visit_rating' => 5, 'finished_at' => now()])->save();
        (new \ReflectionMethod($ctl, 'tellLowRating'))->invoke($ctl, $good);
        $this->assertSame(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.low_rating')->count(), 'a 5 tells no one');

        $byTech = app(ServiceKpis::class)->visitRatings(now()->subDay(), now()->addDay());
        $this->assertArrayHasKey($tech->name(), $byTech);
    }

    /** ⭐ ৩৫০ — "বাড়িতে নেই" বললে দরজার ছবি লাগে */
    public function test_not_home_fail_needs_a_door_photo_when_set(): void
    {
        app(SettingsService::class)->set('service.field.no_access_photo', true);
        $visit = $this->visit($this->technician(), FieldVisit::ON_THE_WAY);

        $this->post(route('service.field.fail', ['visit' => $visit->id]), ['fail_reason' => 'Nobody home', 'fail_code' => 'not_home'])
            ->assertSessionHasErrors('proof_photo');
        $this->assertSame(FieldVisit::ON_THE_WAY, $visit->fresh()->state);

        $this->post(route('service.field.fail', ['visit' => $visit->id]), ['fail_reason' => 'Nobody home', 'fail_code' => 'not_home',
            'proof_photo' => UploadedFile::fake()->image('door.jpg', 320, 240)])->assertRedirect();
        $fresh = $visit->fresh();
        $this->assertSame(FieldVisit::FAILED, $fresh->state);
        $this->assertCount(1, (array) ($fresh->photo_ids['proof'] ?? []));
    }
}
