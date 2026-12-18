<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobSublet;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১১১: যন্ত্র বাইরের মেরামতকারীর কাছে (sublet)।
 *
 * ⓘ যা ধরে: পাঠানো আর ফেরত কাজের পাতা থেকে; একসাথে দুইবার বাইরে নয়; ফেরতে আসল খরচ; দুইবার ফেরত নয়;
 *   বন্ধ কাজে পাঠানো নয়; অন্য কাজের সাব-লেট এই কাজের ঠিকানায় ফেরত নয়; খরচ কাজের লাভ থেকে বাদ যায়।
 */
final class AJobGoesOutToAnotherRepairerTest extends TestCase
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
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.sms.stages', '');
    }

    public function test_the_device_goes_out_and_comes_back_with_its_cost(): void
    {
        $job = $this->job(JobCard::IN_REPAIR);
        $this->actingAs($this->owner);

        $this->post(route('service.job.sublet', ['job' => $job->id]), [
            'vendor_name' => 'Board Lab', 'vendor_phone' => '01711000000', 'work' => 'IC reball', 'cost' => '1500',
            'expected_on' => now()->addDays(3)->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $s = JobSublet::query()->where('job_card_id', $job->id)->sole();
        $this->assertNull($s->returned_at);
        $this->assertSame('1500.0000', (string) $s->cost);

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-sublet="out"', false)->assertSee('Board Lab');

        $this->post(route('service.job.sublet', ['job' => $job->id]), ['vendor_name' => 'X', 'work' => 'Y'])
            ->assertSessionHasErrors('sublet');
        $this->assertSame(1, JobSublet::query()->where('job_card_id', $job->id)->count(), '⛔ যন্ত্র একসাথে দুই জায়গায় বাইরে গেল।');

        $this->post(route('service.job.sublet.back', ['job' => $job->id, 'sublet' => $s->id]), ['cost' => '1800'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertNotNull($s->returned_at);
        $this->assertSame('1800.0000', (string) $s->cost, 'ফেরতের আসল খরচ লেখা হয়নি।');

        $this->post(route('service.job.sublet.back', ['job' => $job->id, 'sublet' => $s->id]), ['cost' => '1'])
            ->assertSessionHasErrors('sublet');
        $this->assertSame('1800.0000', (string) $s->fresh()->cost, '⛔ দুইবার ফেরত খরচ বদলে দিল।');
    }

    public function test_a_closed_job_does_not_go_out_and_another_jobs_sublet_is_not_reachable(): void
    {
        $this->actingAs($this->owner);
        $closed = $this->job(JobCard::DELIVERED);
        // ⓘ বন্ধ কাজে ভার দেওয়ার চাবিই খাটে না (নীতি) — ৪০৩ (sv22)
        $this->post(route('service.job.sublet', ['job' => $closed->id]), ['vendor_name' => 'X', 'work' => 'Y'])
            ->assertForbidden();
        $this->assertSame(0, JobSublet::query()->where('job_card_id', $closed->id)->count());

        $a = $this->job(JobCard::IN_REPAIR);
        $b = $this->job(JobCard::IN_REPAIR);
        $this->post(route('service.job.sublet', ['job' => $a->id]), ['vendor_name' => 'X', 'work' => 'Y'])->assertSessionHasNoErrors();
        $s = JobSublet::query()->where('job_card_id', $a->id)->sole();
        $this->post(route('service.job.sublet.back', ['job' => $b->id, 'sublet' => $s->id]), ['cost' => '5'])->assertNotFound();
    }

    public function test_the_outside_cost_comes_off_the_jobs_profit(): void
    {
        $this->actingAs($this->owner);
        $job = $this->job(JobCard::DELIVERED);
        $job->forceFill(['delivered_at' => Carbon::parse('2027-01-15 12:00')])->save();
        JobSublet::query()->create(['company_id' => $job->company_id, 'job_card_id' => $job->id, 'vendor_name' => 'Lab', 'work' => 'reball',
            'cost' => '700', 'sent_at' => Carbon::parse('2027-01-11'), 'returned_at' => Carbon::parse('2027-01-13')]);

        $p = app(ServiceReports::class)->profit(Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31 23:59:59'));
        $row = $p['jobs']->firstWhere('id', (int) $job->id);
        $this->assertNotNull($row, 'হাতে দেওয়া কাজটা লাভের তালিকায় নেই।');
        $this->assertSame(0, bccomp($row['sublet'], '700', 4));
        $this->assertSame(0, bccomp($row['profit'], bcsub(bcsub(bcsub(bcsub($row['revenue'], $row['parts'], 4), $row['labour'], 4), $row['incentive'], 4), '700', 4), 4),
            '⛔ বাইরের খরচ লাভ থেকে বাদ যায়নি।');
        $this->assertSame(0, bccomp($p['total']['sublet'], $p['jobs']->reduce(fn (string $c, array $r) => bcadd($c, $r['sublet'], 4), '0'), 4));
    }

    private function job(string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-SL-'.uniqid(), 'received_at' => now()->subDays(2),
            'intake_kind' => JobCard::OWN_REPAIR, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0',
            'stage_since' => now()->subHour(),
        ])->fresh();
    }
}
