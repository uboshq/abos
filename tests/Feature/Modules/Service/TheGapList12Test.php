<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\EquipmentService;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\Tool;
use App\Modules\Service\Models\ToolLoan;
use App\Modules\Service\Models\WorkSession;
use App\Modules\Service\Services\OpsReports;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের দ্বাদশ তালিকা (ফাঁক ২৭৬–২৯০): একই সিরিয়াল একবার, এলাকা, পথের খরচ, দিনের হাতবদল, যন্ত্রপাতির CSV আর ভাঙার হিসাব,
 *   সকালের খবর, বাড়তি সময় (রিপোর্ট + CSV), একসাথে সার্ভিস, যন্ত্রের খুঁটিনাটি বদল, এলাকার সারাংশ, যাতায়াতের দাবি।
 */
final class TheGapList12Test extends TestCase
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

    private function equipment(array $with = []): Equipment
    {
        return Equipment::query()->create($with + ['customer_name' => 'Site Co', 'customer_phone' => '01711000276', 'name' => 'Chiller',
            'serial_no' => 'C-'.uniqid(), 'interval_months' => 3, 'next_service_on' => now()->subDays(2)->toDateString(), 'is_active' => true]);
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L12-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L12', 'customer_phone' => '01700000276',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    private function technician(?User $user = null): Technician
    {
        $user ??= User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);

        return Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
    }

    private function visit(Technician $tech, string $state, int $hour = 10): FieldVisit
    {
        return FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id, 'technician_id' => $tech->id,
            'address' => 'Road '.$hour, 'scheduled_at' => now()->startOfDay()->addHours($hour), 'duration_minutes' => 60, 'state' => $state]);
    }

    /** ⭐ ২৭৬ + ২৭৭ + ২৮৬ + ২৮৯ — একই সিরিয়াল আটকায়; এলাকা ধরে ছাঁকনি আর সারাংশ; খুঁটিনাটি বদলে ব্যবধান নতুন করে */
    public function test_serial_once_area_filter_summary_and_edit(): void
    {
        $a = $this->equipment(['serial_no' => 'SN-276', 'area' => 'Gulshan']);
        $this->equipment(['area' => 'Uttara', 'name' => 'Boiler']);
        $this->post(route('service.equipment.store'), ['customer_name' => 'X', 'name' => 'Dup', 'serial_no' => 'SN-276'])->assertSessionHasErrors('serial_no');
        $this->post(route('service.equipment.store'), ['customer_name' => 'X', 'name' => 'Pump', 'serial_no' => 'SN-277', 'area' => 'Gulshan'])->assertRedirect();
        $this->assertSame('Gulshan', Equipment::query()->where('serial_no', 'SN-277')->value('area'));

        $this->get(route('service.equipment.index', ['area' => 'Uttara']))->assertOk()->assertSee('Boiler')->assertDontSee('SN-276')
            ->assertSee('data-equipment-by-area', false);
        $rows = collect((fn () => $this->byArea(14))->call(app(\App\Modules\Service\Http\Controllers\EquipmentController::class)));
        $this->assertSame(2, $rows->firstWhere('area', 'Gulshan')->active);
        $this->assertSame(1, $rows->firstWhere('area', 'Gulshan')->overdue);

        $this->put(route('service.equipment.update', ['equipment' => $a->id]), ['name' => 'Chiller', 'serial_no' => 'SN-277'])->assertSessionHasErrors('serial_no');
        $a->forceFill(['last_service_on' => now()->subMonth()->toDateString()])->save();
        $this->put(route('service.equipment.update', ['equipment' => $a->id]), ['name' => 'Chiller 2', 'serial_no' => 'SN-276', 'interval_months' => 6, 'area' => 'Banani'])
            ->assertRedirect(route('service.equipment.show', ['equipment' => $a->id]));
        $a->refresh();
        $this->assertSame('Chiller 2', $a->name);
        $this->assertSame('Banani', $a->area);
        $this->assertSame(now()->subMonth()->addMonthsNoOverflow(6)->toDateString(), $a->next_service_on->toDateString());
    }

    /** ⭐ ২৮৪ — টিক দেওয়া চালু যন্ত্রগুলোর একসাথে সার্ভিস, প্রত্যেকটার আলাদা খাতা; বন্ধটা বাদ */
    public function test_many_serviced_at_once_from_the_site(): void
    {
        $one = $this->equipment();
        $two = $this->equipment(['name' => 'Second']);
        $off = $this->equipment(['name' => 'Off', 'is_active' => false]);
        $this->get(route('service.equipment.site', ['phone' => '01711000276']))->assertOk()->assertSee('data-site-serviced', false);
        $this->post(route('service.equipment.serviced_many.store'), ['ids' => [$one->id, $two->id, $off->id], 'service_note' => 'quarterly'])->assertRedirect();
        $this->assertSame(2, EquipmentService::query()->whereIn('equipment_id', [$one->id, $two->id])->where('note', 'quarterly')->count());
        $this->assertSame(0, EquipmentService::query()->where('equipment_id', $off->id)->count());
        $this->assertSame(now()->toDateString(), $one->fresh()->last_service_on->toDateString());
    }

    /** ⭐ ২৭৯ + ২৮৭ — পথের খরচে কী বাবদ লাগে; KPI-তে যোগফল; যাতায়াতের দাবির CSV */
    public function test_road_costs_and_travel_claims(): void
    {
        $tech = $this->technician($this->owner);
        $v = $this->visit($tech, FieldVisit::DONE);
        $v->forceFill(['finished_at' => now()->subHour()])->save();
        $this->post(route('service.field.travel', ['visit' => $v->id]), ['travel_minutes' => 40, 'trip_expense' => '120.50'])->assertSessionHasErrors('trip_expense_note');
        $this->post(route('service.field.travel', ['visit' => $v->id]), ['travel_minutes' => 40, 'travel_km' => '12.5', 'trip_expense' => '120.50', 'trip_expense_note' => 'toll'])->assertRedirect();
        $this->assertSame(0, bccomp((string) $v->fresh()->trip_expense, '120.50', 2));

        $t = app(ServiceKpis::class)->fieldTravel(now()->subDay(), now()->addDay());
        $this->assertSame(0, bccomp($t['expense'], '120.50', 2));
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-travel-expense', false)->assertSee('data-travel-claims', false);
        $csv = $this->get(route('service.report.travel_claims'))->assertOk()->streamedContent();
        $this->assertStringContainsString('toll', $csv);
        $this->assertStringContainsString('120.50', $csv);
    }

    /** ⭐ ২৮০ + ২৮২ — দিনের হাতবদল: শুধু রওনা-না-দেওয়া ভিজিট সরে; সকালের খবর চলে */
    public function test_day_handover_and_morning_plan(): void
    {
        $from = $this->technician($this->owner);
        $to = $this->technician();
        $planned = $this->visit($from, FieldVisit::PLANNED, 9);
        $planned->forceFill(['stop_no' => 2])->save();
        $done = $this->visit($from, FieldVisit::DONE, 11);
        $this->get(route('service.field.day_sheet'))->assertOk()->assertSee('data-day-handover', false);
        $this->post(route('service.field.handover.store'), ['date' => now()->toDateString(), 'from_technician_id' => $from->id, 'to_technician_id' => $from->id])
            ->assertSessionHasErrors('to_technician_id');
        $this->post(route('service.field.handover.store'), ['date' => now()->toDateString(), 'from_technician_id' => $from->id, 'to_technician_id' => $to->id])->assertRedirect();
        $this->assertSame($to->id, (int) $planned->fresh()->technician_id);
        $this->assertNull($planned->fresh()->stop_no);
        $this->assertSame($from->id, (int) $done->fresh()->technician_id);

        app(SettingsService::class)->set('service.field.day_plan_notice', true);
        \Illuminate\Support\Facades\Auth::forgetUser();
        $this->artisan('service:day-plan')->assertSuccessful();
    }

    /** ⭐ ২৮১ + ২৮৮ — যন্ত্রপাতির CSV; কতবার ধার আর কতবার ভাঙা ফিরল */
    public function test_tool_csv_and_damage_count(): void
    {
        $tool = Tool::query()->create(['code' => 'TL-281', 'name' => 'Crimper', 'is_active' => true]);
        $tech = $this->technician($this->owner);
        ToolLoan::query()->create(['tool_id' => $tool->id, 'technician_id' => $tech->id, 'out_at' => now()->subDays(5), 'back_at' => now()->subDays(4), 'damaged' => true]);
        ToolLoan::query()->create(['tool_id' => $tool->id, 'technician_id' => $tech->id, 'out_at' => now()->subDays(3), 'back_at' => now()->subDays(2), 'damaged' => false]);
        $this->get(route('service.tool.index'))->assertOk()->assertSee('data-tool-damaged-count', false)->assertSee('data-tool-export', false);
        $csv = $this->get(route('service.tool.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('TL-281', $csv);
        $this->assertMatchesRegularExpression('/TL-281,Crimper,1,,,,,,2,1/', $csv);
    }

    /** ⭐ ২৮৩ + ২৯০ — দিনের ঘণ্টা ছাড়ালে বাড়তি মিনিট; রিপোর্ট আর CSV */
    public function test_overtime_report_and_csv(): void
    {
        app(SettingsService::class)->set('service.work_hours_per_day', 8);
        $tech = $this->technician($this->owner);
        $job = $this->job();
        $day = now()->subDay()->startOfDay();
        WorkSession::query()->create(['job_card_id' => $job->id, 'technician_id' => $tech->id, 'started_at' => $day->copy()->addHours(8), 'ended_at' => $day->copy()->addHours(13), 'minutes' => 300]);
        WorkSession::query()->create(['job_card_id' => $job->id, 'technician_id' => $tech->id, 'started_at' => $day->copy()->addHours(14), 'ended_at' => $day->copy()->addHours(19), 'minutes' => 300]);
        $ot = app(OpsReports::class)->overtime(now()->subDays(3), now());
        $this->assertSame(120, $ot['over']);
        $this->assertSame(600, $ot['rows']->first()['minutes']);
        $this->get(route('service.report.overtime'))->assertOk()->assertSee('data-overtime-row', false)->assertSee('data-overtime-csv', false);
        $csv = $this->get(route('service.report.overtime_csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString($day->toDateString(), $csv);
        $this->assertStringContainsString(',600,120', $csv);
    }
}
