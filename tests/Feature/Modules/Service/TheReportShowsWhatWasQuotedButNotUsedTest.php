<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\ExportLog;
use App\Models\User;
use App\Modules\Service\Http\Controllers\QueueScreenController;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৫০: কোটেশন বনাম সত্যিই লাগা যন্ত্রাংশ ([[ServiceReports::partsVariance()]])।
 *
 * ⓘ যা ধরে: হাতে দেওয়া কাজের কম-লাগা সারি যন্ত্রাংশ ধরে যোগ, বিলে কত কম; কোটেশনের মতোই লাগা আর চলতি কাজ নেই; রিপোর্টের পাতায় আসে।
 */
final class TheReportShowsWhatWasQuotedButNotUsedTest extends TestCase
{
    use RefreshDatabase;

    /** ⛔ ২৪ ডিসেম্বর ২০২৬: অপেক্ষার ঘরের পর্দা লাইভের মতো ওয়েব অনুরোধে — দরজা খালি প্রসঙ্গে 500 দিত ([[RequestsLikeTheWeb]]) */
    protected bool $requestsLikeTheWeb = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_the_less_used_parts_add_up_by_part(): void
    {
        $this->line($this->job(JobCard::DELIVERED), 'Screen', '2', '1', '1000');
        $this->line($this->job(JobCard::DELIVERED), 'Screen', '1', '0', '1000');
        $this->line($this->job(JobCard::DELIVERED), 'Battery', '1', '1', '800');   // ⓘ যেমন বলা তেমনই লাগা — নেই
        $this->line($this->job(JobCard::IN_REPAIR), 'Screen', '3', '1', '1000');  // ⓘ চলতি কাজ — নেই

        $rows = app(ServiceReports::class)->partsVariance(now()->subDays(29)->startOfDay(), now()->endOfDay());

        $this->assertCount(1, $rows);
        $this->assertSame('Screen', $rows[0]['part']);
        $this->assertSame(2, $rows[0]['lines']);
        $this->assertSame(0, bccomp('3', $rows[0]['quoted'], 4));
        $this->assertSame(0, bccomp('1', $rows[0]['used'], 4));
        $this->assertSame(0, bccomp('2000', $rows[0]['less_value'], 4));

        $this->get(route('service.report.index'))->assertOk()->assertSee('data-parts-variance', false)->assertSee('Screen');
    }

    /** ⭐ ফাঁক ৭৫ — এক ভিজিটেই শেষ = প্রথমবারেই; "হলো না"-র পরে আবার গিয়ে শেষ = নয়; বাতিল ভিজিট গোনে না */
    public function test_the_field_first_time_fix_counts_one_visit_jobs(): void
    {
        $one = $this->job(JobCard::DELIVERED);
        $this->visit($one, FieldVisit::DONE);
        $this->visit($one, FieldVisit::CANCELLED);
        $two = $this->job(JobCard::DELIVERED);
        $this->visit($two, FieldVisit::FAILED);
        $this->visit($two, FieldVisit::DONE);
        $this->visit($this->job(JobCard::IN_REPAIR), FieldVisit::PLANNED); // ⓘ শেষ হয়নি — গোনে না

        $ftf = app(ServiceReports::class)->firstTimeFix(now()->subDays(29)->startOfDay(), now()->endOfDay());

        $this->assertSame(['jobs' => 2, 'first_time' => 1, 'rate' => 50.0], $ftf);
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-first-time-fix', false)->assertSee('50%');
    }

    private function visit(JobCard $job, string $state): void
    {
        $v = new FieldVisit(['branch_id' => $job->branch_id, 'job_card_id' => $job->id, 'address' => 'Dhaka', 'scheduled_at' => now()->subDays(2)]);
        $v->forceFill(['state' => $state, 'finished_at' => in_array($state, [FieldVisit::DONE, FieldVisit::FAILED], true) ? now()->subDay() : null])->save();
    }

    /** ⭐ ফাঁক ৯৭ — কাজের তালিকা CSV: খোঁজ মানে, রপ্তানির খাতায় লেখা, সূত্রের মতো লেখা নিরীহ */
    public function test_the_job_list_comes_down_as_csv(): void
    {
        $a = $this->job(JobCard::DELIVERED);
        $a->forceFill(['customer_name' => '=HYPERLINK("x")'])->save();
        $b = $this->job(JobCard::IN_REPAIR);
        $logs = ExportLog::query()->count();

        $csv = $this->get(route('service.job.export', ['q' => $a->document_no]))->assertOk()->streamedContent();

        $this->assertStringContainsString($a->document_no, $csv);
        $this->assertStringNotContainsString($b->document_no, $csv, '⛔ খোঁজের বাইরের কাজও নামল।');
        $this->assertStringContainsString("'=HYPERLINK", $csv, '⛔ সূত্রের মতো লেখা Excel-এ চলত।');
        $this->assertSame($logs + 1, ExportLog::query()->count(), '⛔ রপ্তানির খাতায় লেখা হয়নি।');
    }

    /** ⭐ ফাঁক ৯৯ — মতামতের পাতা: গড়, খুশি − অখুশি, অখুশিদের তালিকা আর ফোন-ফেরত লেখা */
    public function test_unhappy_customers_are_listed_until_called_back(): void
    {
        $sad = $this->job(JobCard::DELIVERED);
        $sad->forceFill(['csat_score' => 1, 'csat_note' => 'late', 'csat_at' => now()])->save();
        $this->job(JobCard::DELIVERED)->forceFill(['csat_score' => 5, 'csat_at' => now()])->save();

        $this->get(route('service.report.csat'))->assertOk()->assertSee('data-unhappy="'.$sad->id.'"', false)
            ->assertSee('data-csat-score', false)->assertSee('0'); // ⓘ ৫০% − ৫০% = ০

        $this->post(route('service.csat.follow', ['job' => $sad->id]), ['note' => 'called, sorry given'])->assertSessionHasNoErrors();
        $this->assertNotNull($sad->fresh()->csat_followed_at);
        $this->get(route('service.report.csat', ['open' => 1]))->assertOk()->assertDontSee('data-unhappy="'.$sad->id.'"', false);
    }

    private function job(string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-V-'.uniqid(), 'received_at' => now()->subDays(3),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01711666777',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'delivered_at' => $status === JobCard::DELIVERED ? now()->subDay() : null,
        ])->fresh();
    }

    private function line(JobCard $job, string $what, string $qty, string $used, string $price): void
    {
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'description' => $what, 'qty' => $qty,
            'unit_price' => $price, 'amount' => bcmul($qty, $price, 4), 'line_no' => 1, 'used_qty' => $used]);
    }

    /** ⭐ ফাঁক ১০৫ — অপেক্ষার ঘরের পর্দা: চলমান আর প্রস্তুত আলাদা, নাম ঢাকা, নম্বরের শেষ চার; চাবি ছাড়া নয় */
    public function test_the_waiting_room_screen_masks_names(): void
    {
        $this->assertSame('R••• U•••', QueueScreenController::mask('Rahim Uddin Khan'));
        $kiosk = $this->get(route('service.queue.screen'))->assertRedirect()->headers->get('Location');
        $token = (string) app(SettingsService::class)->get('service.queue_token', '');
        $this->assertSame(40, strlen($token), '⛔ কিয়স্ক-চাবি তৈরি হয়নি।');
        $this->get((string) $kiosk)->assertOk();
        $this->assertGuest(); // ⛔ টিভিতে কর্মীর লগইন থাকে না
        $page = $this->get((string) $kiosk)->assertOk()->assertSee('data-queue-working', false)->assertSee('data-queue-ready', false)
            ->assertSee('http-equiv="refresh"', false);
        $this->assertStringNotContainsString('01711', (string) $page->getContent(), '⛔ পর্দায় ফোন নম্বর।');
        $this->get(str_replace($token, str_repeat('x', 40), (string) $kiosk))->assertNotFound();
        $this->get(route('service.queue.screen'))->assertRedirect(route('login'));
    }
}
