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
use App\Modules\Service\Models\VisitRecommendation;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের সপ্তদশ তালিকা (ফাঁক ৩৫১–৩৬৫): যন্ত্রের জরুরিতা আর তার খবর/KPI, টেকনিশিয়ানের পরামর্শ (লেখা, তালিকা, ফল, CSV,
 *   স্কোরকার্ড, সোমবারের খবর, যন্ত্রের পাতা, রিপোর্ট), অফিসের টীকা, পছন্দের টেকনিশিয়ান আর ছাঁকনি, বাসায় থাকার সময়, দিনের কাগজ।
 */
final class TheGapList17Test extends TestCase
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
        return Equipment::query()->create($with + ['customer_name' => 'Site Co', 'customer_phone' => '01711000351', 'name' => 'Chiller',
            'serial_no' => 'C-'.uniqid(), 'interval_months' => 3, 'next_service_on' => now()->addMonth()->toDateString(), 'is_active' => true]);
    }

    private function job(?Equipment $eq = null): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L17-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L17', 'customer_phone' => '01700000351',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'equipment_id' => $eq?->id,
        ]);
    }

    private function technician(): Technician
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);

        return Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
    }

    private function visit(Technician $tech, string $state, ?JobCard $job = null): FieldVisit
    {
        return FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => ($job ?? $this->job())->id, 'technician_id' => $tech->id,
            'address' => 'Road 17', 'scheduled_at' => now()->startOfDay()->addHours(10), 'duration_minutes' => 60, 'state' => $state]);
    }

    /** ⭐ ৩৫১ + ৩৫২ + ৩৫৯ + ৩৬০ — জরুরিতা, তার খবর আর KPI; পছন্দের টেকনিশিয়ান আর ছাঁকনি */
    public function test_criticality_and_preferred_technician(): void
    {
        $tech = $this->technician();
        $eq = $this->equipment();
        $this->assertSame('normal', $eq->fresh()->criticality);
        $this->put(route('service.equipment.update', ['equipment' => $eq->id]), ['name' => 'Chiller', 'customer_name' => 'Site Co',
            'criticality' => 'critical', 'preferred_technician_id' => $tech->id])->assertSessionHasNoErrors();
        $eq->refresh();
        $this->assertSame('critical', $eq->criticality);
        $this->assertSame($tech->id, (int) $eq->preferred_technician_id);

        $this->get(route('service.equipment.index', ['critical' => 1]))->assertOk()->assertSee('data-critical-row', false);
        $this->get(route('service.equipment.index', ['tech' => $tech->id]))->assertOk()->assertSee($eq->tagNo());
        $this->get(route('service.equipment.show', ['equipment' => $eq->id]))->assertOk()->assertSee('data-equipment-preferred', false);

        app(SettingsService::class)->set('service.equipment.down_notice', true);
        $this->post(route('service.equipment.down', ['equipment' => $eq->id]), ['down_note' => 'Stopped'])->assertRedirect();
        $this->assertSame('high', Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.equipment_down')->latest('id')->value('priority'));
        EquipmentDowntime::query()->where('equipment_id', $eq->id)->update(['down_at' => now()->subHours(3)]);
        $kpi = app(ServiceKpis::class)->downtime(now()->subDay(), now()->addMinute());
        $this->assertGreaterThanOrEqual(3, $kpi['critical_hours']);
        $this->assertSame(1, $kpi['critical_down_now']);
    }

    /** ⭐ ৩৫৩ + ৩৫৪ + ৩৫৫ + ৩৫৬ + ৩৫৭ + ৩৬১ + ৩৬২ + ৩৬৩ — পরামর্শ: লেখা, তালিকা, ফল, CSV, স্কোরকার্ড, খবর, যন্ত্রের পাতা, রিপোর্ট */
    public function test_recommendations_from_the_field(): void
    {
        $tech = $this->technician();
        $eq = $this->equipment();
        $visit = $this->visit($tech, FieldVisit::DONE, $this->job($eq));
        $visit->forceFill(['arrived_at' => now()->subHour(), 'finished_at' => now(), 'signer_name' => 'Rahim'])->save();

        $this->post(route('service.field.recommend', ['visit' => $visit->id]), ['rec_work' => 'Replace fan motor', 'rec_amount' => '4500', 'rec_urgency' => 'soon'])->assertRedirect();
        $this->post(route('service.field.recommend', ['visit' => $visit->id]), ['rec_work' => 'Descale coil', 'rec_amount' => '1200', 'rec_urgency' => 'later'])->assertRedirect();
        $recs = VisitRecommendation::query()->where('field_visit_id', $visit->id)->orderBy('id')->get();
        $this->assertCount(2, $recs);
        $this->assertSame($eq->id, (int) $recs[0]->equipment_id);
        $this->assertSame('4500.0000', (string) $recs[0]->est_amount);

        $this->get(route('service.recommendation.index'))->assertOk()->assertSee('Replace fan motor');
        $this->get(route('service.equipment.show', ['equipment' => $eq->id]))->assertOk()->assertSee('data-equipment-rec="'.$recs[0]->id.'"', false);
        $this->get(route('service.field.report', ['visit' => $visit->id]))->assertOk();

        $this->post(route('service.recommendation.decide', ['recommendation' => $recs[1]->id]), ['decision' => 'declined'])->assertSessionHasErrors('decided_note');
        $this->post(route('service.recommendation.decide', ['recommendation' => $recs[0]->id]), ['decision' => 'won'])->assertSessionHasNoErrors();
        $this->post(route('service.recommendation.decide', ['recommendation' => $recs[0]->id]), ['decision' => 'declined', 'decided_note' => 'x'])->assertSessionHasErrors('decision');
        $this->assertSame(VisitRecommendation::WON, $recs[0]->fresh()->state);

        $csv = $this->get(route('service.recommendation.csv'));
        $csv->assertOk();
        $this->assertStringContainsString('Descale coil', $csv->streamedContent());

        $mine = app(ServiceKpis::class)->recommendations(now()->subDay(), now()->addDay())[$tech->name()] ?? null;
        $this->assertSame(['n' => 2, 'won' => 1], $mine);

        app(SettingsService::class)->set('service.field.recommendation_notice', true);
        VisitRecommendation::query()->whereKey($recs[1]->id)->update(['created_at' => now()->subDays(8)]);
        Artisan::call('service:recommendations-open');
        $this->assertSame(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.recommendations_open')->count());
    }

    /** ⭐ ৩৫৮ + ৩৬৪ + ৩৬৫ — অফিসের টীকা, বাসায় থাকার সময়, দিনের কাগজ */
    public function test_office_note_on_site_time_and_day_sheet(): void
    {
        $tech = $this->technician();
        $eq = $this->equipment(['criticality' => 'critical', 'access_note' => 'Gate code 4411']);
        $visit = $this->visit($tech, FieldVisit::PLANNED, $this->job($eq));

        $this->post(route('service.field.internal_note', ['visit' => $visit->id]), ['internal_note' => 'Customer pays late'])->assertRedirect();
        $this->assertSame('Customer pays late', $visit->fresh()->internal_note);
        $this->get(route('service.field.show', ['visit' => $visit->id]))->assertOk()->assertSee('data-internal-note', false);

        $this->get(route('service.field.day_sheet'))->assertOk()
            ->assertSee('data-day-sheet-critical', false)->assertSee('Gate code 4411')->assertSee('Customer pays late');

        $done = $this->visit($tech, FieldVisit::DONE);
        $done->forceFill(['arrived_at' => now()->subMinutes(120), 'finished_at' => now(), 'duration_minutes' => 60])->save();
        $on = app(ServiceKpis::class)->onSite(now()->subDay(), now()->addMinute());
        $this->assertSame(1, $on['visits']);
        $this->assertSame(120, $on['avg_on_site']);
        $this->assertSame(1, $on['over']);
    }
}
