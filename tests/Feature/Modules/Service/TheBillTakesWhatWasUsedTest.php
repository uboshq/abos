<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobBilling;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৪: কোটেশনের যন্ত্রাংশ বনাম সত্যিই লাগা ([[JobBilling::recordUse()]])।
 *
 * ⓘ যা ধরে: কিছু না বললে বিল কোটেশনের মতোই; কম লাগলে বিল কমে; একটাও না লাগলে সারি বিলে ওঠে না; কোটেশনের চেয়ে বেশি নয়;
 *   বিল হয়ে গেলে আর বদলায় না; কাজের পাতায় ঘরটা আসে।
 */
final class TheBillTakesWhatWasUsedTest extends TestCase
{
    use RefreshDatabase;

    private JobCard $job;

    private QuoteLine $screen;

    private QuoteLine $glue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.fee_waived_on_repair', true);

        $this->job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-U-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'outcome' => JobCard::REPAIRED,
            'customer_name' => 'Test', 'customer_phone' => '01700000000', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        $this->screen = $this->line(QuoteLine::PART, 'Screen', '2', '1000', 1);
        $this->glue = $this->line(QuoteLine::PART, 'Glue', '1', '50', 2);
        $this->line(QuoteLine::LABOUR, 'Fitting', '1', '300', 3);
    }

    public function test_the_bill_follows_what_was_actually_used(): void
    {
        $billing = app(JobBilling::class);
        $this->assertSame(0, bccomp('2350', $billing->total($this->job), 4), 'কিছু না বললে কোটেশনের মতোই।');

        $this->post(route('service.job.used', ['job' => $this->job->id]), ['used' => [$this->screen->id => '1', $this->glue->id => '0']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, bccomp('1300', $billing->total($this->job->fresh()), 4), '⛔ বিল সত্যিই লাগা যন্ত্রাংশ মানেনি।');
        $this->assertSame(0, bccomp('0', $this->glue->fresh()->billedAmount(), 4), '⛔ একটাও না লাগা সারির দাম রয়ে গেছে।');
        $this->get(route('service.job.show', ['job' => $this->job->id]))->assertOk()->assertSee('data-parts-used', false)
            ->assertSee(__('service::field.used_differs'));
    }

    public function test_more_than_quoted_and_after_billing_are_refused(): void
    {
        $this->post(route('service.job.used', ['job' => $this->job->id]), ['used' => [$this->screen->id => '3']])
            ->assertSessionHasErrors('used.'.$this->screen->id);
        $this->assertNull($this->screen->fresh()->used_qty);

        $this->get(route('service.job.show', ['job' => $this->job->id]))->assertOk()->assertDontSee('data-used-locked', false);
        $this->job->forceFill(['parts_issued_at' => now()])->save();
        $this->get(route('service.job.show', ['job' => $this->job->id]))->assertOk()->assertSee(__('service::field.used_locked'));
        $this->post(route('service.job.used', ['job' => $this->job->id]), ['used' => [$this->screen->id => '1']])->assertSessionHasErrors('used');
        $this->assertNull($this->screen->fresh()->used_qty, '⛔ মাল কাটা হয়ে যাওয়ার পরেও লাগা সংখ্যা বদলেছে।');
    }

    /** ⛔ abos-64 — সব ঘর খালি করে সংরক্ষণ = কোটেশনের পুরোটায় ফেরা */
    public function test_emptying_the_used_boxes_goes_back_to_the_quote(): void
    {
        $this->post(route('service.job.used', ['job' => $this->job->id]), ['used' => [$this->screen->id => '1']])->assertSessionHasNoErrors();
        $this->assertNotNull($this->screen->fresh()->used_qty);
        $this->post(route('service.job.used', ['job' => $this->job->id]), ['used' => [$this->screen->id => '', $this->glue->id => '']])->assertSessionHasNoErrors();
        $this->assertNull($this->screen->fresh()->used_qty);
    }

    /** ⭐ ফাঁক ৪২ — পুরনো যন্ত্রাংশের কী হলো: বিলের পরেও লেখা যায়, প্রতিবেদনে ছাপা হয়, হাতে দেওয়ার পরে নয় */
    public function test_the_old_part_is_written_and_printed(): void
    {
        $this->job->forceFill(['parts_issued_at' => now()])->save();
        $this->post(route('service.job.used', ['job' => $this->job->id]), ['old_part' => [$this->screen->id => 'returned']])
            ->assertSessionHasNoErrors();
        $this->assertSame('returned', $this->screen->fresh()->old_part);

        $this->post(route('service.job.used', ['job' => $this->job->id]), ['old_part' => [$this->glue->id => 'stolen']])
            ->assertSessionHasErrors('old_part.'.$this->glue->id);

        // ⓘ রিপোর্ট এখন PDF (লেখা চাপা থাকে) — কাগজ আসে কিনা দেখা, আর লেখাটা কাজের পাতায় (sv22)
        $this->get(route('service.job.report', ['job' => $this->job->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('service.job.show', ['job' => $this->job->id]))->assertOk()
            ->assertSee(__('service::field.old_part_is.returned'));

        $this->job->forceFill(['status' => JobCard::DELIVERED])->save();
        $this->post(route('service.job.used', ['job' => $this->job->id]), ['old_part' => [$this->screen->id => 'scrapped']]);
        $this->assertSame('returned', $this->screen->fresh()->old_part, '⛔ হাতে দেওয়ার পরেও বদলাল।');
    }

    private function line(string $kind, string $what, string $qty, string $price, int $no): QuoteLine
    {
        return QuoteLine::query()->create([
            'job_card_id' => $this->job->id, 'kind' => $kind, 'description' => $what, 'qty' => $qty, 'unit_price' => $price,
            'amount' => bcmul($qty, $price, 4), 'line_no' => $no,
        ]);
    }
}
