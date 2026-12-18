<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Service\Models\Bulletin;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের নবম তালিকা (ফাঁক ২৩১–২৪৫): যাওয়া-আসা, আবার যাওয়া, PO, বুলেটিন, প্রথম সাড়া, যন্ত্রের খাতা ও তার খবর,
 *   একসাথে SMS, আনুমানিক বনাম আসল, একসাথে জমা, যাওয়া-আসার KPI, আবার যাওয়ার হার, যন্ত্রের কাজ, ওয়ারেন্টির প্রমাণ, যাতায়াত ভাতা।
 */
final class TheGapList9Test extends TestCase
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

    private function job(array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L9-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L9 '.uniqid(), 'customer_phone' => '01700000231',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'Galaxy A54', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    private function visit(string $state, array $with = []): FieldVisit
    {
        $v = FieldVisit::query()->create($with + ['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id, 'technician_id' => $this->tech->id,
            'address' => 'Road 1', 'contact_phone' => '01700000231', 'scheduled_at' => now()->subHours(3), 'duration_minutes' => 60, 'state' => $state]);
        if ($state === FieldVisit::DONE) {
            $v->forceFill(['finished_at' => now()->subHour()])->save();
        }

        return $v;
    }

    /** ⭐ ২৩১ + ২৪১ + ২৪৫ — শেষ ভিজিটে যাওয়া-আসা লেখা; খোলা ভিজিটে নয়; KPI-তে যোগ আর ভাতা */
    public function test_a_done_visit_logs_travel_and_the_kpi_adds_it_up(): void
    {
        $done = $this->visit(FieldVisit::DONE);
        $this->post(route('service.field.travel', ['visit' => $done->id]), ['travel_minutes' => 35, 'travel_km' => '12.5'])->assertRedirect();
        $this->assertSame(35, (int) $done->fresh()->travel_minutes);
        $this->assertSame('12.5', (string) $done->fresh()->travel_km);
        $open = $this->visit(FieldVisit::PLANNED);
        $this->post(route('service.field.travel', ['visit' => $open->id]), ['travel_minutes' => 10])->assertForbidden();
        $this->post(route('service.field.travel', ['visit' => $done->id]), ['travel_minutes' => 10, 'travel_km' => '1.25'])->assertSessionHasErrors('travel_km');

        app(SettingsService::class)->set('service.field.km_rate', 8);
        $t = app(ServiceKpis::class)->fieldTravel(now()->subDay(), now()->addMinute());
        $this->assertSame(1, $t['logged']);
        $this->assertSame(35, $t['minutes']);
        $this->assertSame(0, bccomp($t['km'], '12.5', 1));
        $this->assertSame('100.00', $t['allowance']);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-travel', false)->assertSee('data-travel-allowance', false);
    }

    /** ⭐ ২৩২ + ২৪২ — ব্যর্থ ভিজিট থেকে আবার যাওয়া; নতুনটা আগেরটার কথা জানে; হারে ধরা পড়ে */
    public function test_a_failed_visit_books_its_revisit_and_counts_in_the_rate(): void
    {
        $failed = $this->visit(FieldVisit::FAILED);
        $this->visit(FieldVisit::DONE);
        $res = $this->post(route('service.field.revisit', ['visit' => $failed->id]), ['scheduled_at' => now()->addDay()->setTime(11, 0)->format('Y-m-d\TH:i'), 'reason' => 'part arrived']);
        $new = FieldVisit::query()->where('revisit_of_id', $failed->id)->firstOrFail();
        $res->assertRedirect(route('service.field.show', ['visit' => $new->id]));
        $this->assertSame($this->tech->id, (int) $new->technician_id);
        $this->assertSame(FieldVisit::PLANNED, $new->state);
        $this->post(route('service.field.revisit', ['visit' => $new->id]), ['scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'reason' => 'again'])->assertStatus(422);

        $r = app(ServiceKpis::class)->revisitRate(now()->subDay(), now()->addMinute());
        $this->assertSame(2, $r['visits']);
        $this->assertSame(1, $r['revisited']);
        $this->assertSame('50.0', $r['rate']);
    }

    /** ⭐ ২৩৩ — PO নম্বর রাখা, তালিকায় খোঁজা */
    public function test_a_job_keeps_the_customer_po_and_is_found_by_it(): void
    {
        $job = $this->job();
        $this->post(route('service.job.customer_po', ['job' => $job->id]), ['customer_po' => 'PO-2027/118'])->assertRedirect();
        $this->assertSame('PO-2027/118', $job->fresh()->customer_po);
        $this->get(route('service.job.index', ['q' => 'PO-2027/118']))->assertOk()->assertSee($job->document_no);
        $this->post(route('service.job.customer_po', ['job' => $job->id]), ['customer_po' => '<script>'])->assertSessionHasErrors('customer_po');
    }

    /** ⭐ ২৩৪ — মডেল মিললে কাজের পাতায় বুলেটিন, না মিললে নয়; বন্ধ করলে দেখায় না */
    public function test_a_bulletin_shows_on_a_matching_job_only(): void
    {
        $this->post(route('service.bulletin.store'), ['brand' => 'test', 'model_match' => 'a54', 'title' => 'Check charging IC first', 'body' => 'Known fault'])->assertRedirect();
        $b = Bulletin::query()->latest('id')->firstOrFail();
        $match = $this->job();
        $other = $this->job(['model' => 'Note 9']);
        $this->get(route('service.job.show', ['job' => $match->id]))->assertOk()->assertSee('Check charging IC first');
        $this->get(route('service.job.show', ['job' => $other->id]))->assertOk()->assertDontSee('Check charging IC first');
        $this->post(route('service.bulletin.toggle', ['bulletin' => $b->id]))->assertRedirect();
        $this->get(route('service.job.show', ['job' => $match->id]))->assertOk()->assertDontSee('Check charging IC first');
        $this->get(route('service.bulletin.index'))->assertOk()->assertSee('data-bulletin-list', false);
    }

    /** ⭐ ২৩৫ — জমা হয়ে লক্ষ্যের বেশি পড়ে থাকা কাজ "দেরি"; KPI পাতায় অংশ */
    public function test_first_response_counts_untouched_jobs_past_target(): void
    {
        $this->job(['status' => JobCard::RECEIVED, 'received_at' => now()->subHours(10)]);
        $this->job(['status' => JobCard::RECEIVED, 'received_at' => now()->subHour()]);
        $f = app(ServiceKpis::class)->firstResponse(now()->subDay(), now()->addMinute());
        $this->assertSame(1, $f['overdue_now']);
        $this->assertSame(4, $f['target_hours']);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-first-response', false)->assertSee('data-kpi-variance', false)->assertSee('data-kpi-revisit', false);
    }

    /** ⭐ ২৩৬ + ২৩৭ + ২৪৩ — যন্ত্র রাখা, পরের দিন, "সার্ভিস হলো", বাকির খবর, যন্ত্রের কাজ */
    public function test_site_equipment_rolls_its_service_date_and_tells_field_managers(): void
    {
        $this->post(route('service.equipment.store'), ['customer_name' => 'Acme Ltd', 'customer_phone' => '01711000236', 'name' => 'Split AC', 'brand' => 'Gree',
            'serial_no' => 'GR-1', 'installed_on' => now()->subMonths(3)->subDays(2)->toDateString(), 'interval_months' => 3])->assertRedirect();
        $e = Equipment::query()->where('serial_no', 'GR-1')->firstOrFail();
        $this->assertTrue($e->isDue());
        $this->get(route('service.equipment.index', ['due' => 1]))->assertOk()->assertSee('GR-1');

        app(SettingsService::class)->set('service.equipment.due_notice', true);
        // ⓘ কনসোলে কেউ লগ-ইন নেই — পরীক্ষাতেও তাই (নইলে "নিজের খবর নিজে নয়" নিয়মে মালিকের খবর আটকায়)
        \Illuminate\Support\Facades\Auth::forgetUser();
        $this->artisan('service:equipment-due')->assertSuccessful();
        $this->assertTrue(Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.equipment_due')->exists());
        $this->artisan('service:equipment-due')->assertSuccessful();
        $this->assertSame(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.equipment_due')->count());

        $this->actingAs($this->owner);
        $this->post(route('service.equipment.serviced', ['equipment' => $e->id]))->assertRedirect();
        $e->refresh();
        $this->assertSame(Carbon::today()->toDateString(), $e->last_service_on?->toDateString());
        $this->assertSame(Carbon::today()->addMonthsNoOverflow(3)->toDateString(), $e->next_service_on?->toDateString());
        $this->get(route('service.equipment.index', ['due' => 1]))->assertOk()->assertDontSee('GR-1');

        $job = $this->job(['equipment_id' => $e->id]);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-equipment', false);
        $this->get(route('service.equipment.index'))->assertOk()->assertSee('data-equipment-jobs', false);
    }

    /** ⭐ ২৩৮ — "প্রস্তুত" তালিকার এক চাপ: ফোন না থাকা কাজ নিজের নিয়মে বাদ, বাকি পাতায় ফল */
    public function test_the_bulk_ready_reminder_skips_what_resend_would_refuse(): void
    {
        $this->job(['status' => JobCard::READY, 'stage_since' => now()->subDays(5), 'customer_phone' => '']);
        $this->job(['status' => JobCard::READY, 'stage_since' => now()]);
        $this->get(route('service.job.index', ['state' => JobCard::READY]))->assertOk()->assertSee('data-ready-remind-all', false);
        $this->post(route('service.ready_remind.store'))
            ->assertRedirect(route('service.job.index', ['state' => JobCard::READY]))
            ->assertSessionHas('saved', fn (string $m) => str_contains($m, '0') && str_contains($m, '1'));
    }

    /** ⭐ ২৪০ — একসাথে জমা: দলের নম্বর, কাজের পাতায় দলের বাকি কাজ আর "আরেকটা যন্ত্র" */
    public function test_jobs_of_one_batch_see_each_other(): void
    {
        $a = $this->job(['batch_ref' => 'JOB-B1']);
        $b = $this->job(['batch_ref' => 'JOB-B1']);
        $this->assertSame([$b->id], $a->batchMates()->pluck('id')->all());
        $this->get(route('service.job.show', ['job' => $a->id]))->assertOk()->assertSee($b->document_no)->assertSee('data-batch-add', false);
        $this->get(route('service.job.create', ['batch_of' => $a->id, 'name' => 'X', 'phone' => '01700000000']))->assertOk()->assertSee('data-batch-of', false);
    }

    /** ⭐ ২৪৪ — চালু থাকলে ওয়ারেন্টির জমায় ছবি বাধ্যতামূলক; নিজের টাকার কাজে নয় */
    public function test_a_warranty_intake_needs_proof_when_switched_on(): void
    {
        app(SettingsService::class)->set('service.intake.warranty_proof', true);
        $this->post(route('service.job.store'), ['intake_kind' => JobCard::BRAND_WARRANTY])->assertSessionHasErrors('intake_photos');
        $this->post(route('service.job.store'), ['intake_kind' => JobCard::OWN_PAID])->assertSessionDoesntHaveErrors('intake_photos');
    }
}
