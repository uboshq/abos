<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৬২ — কোটেশনে বিকল্প (আসল/কপি; ServiceM8-এর "quote options") ([[JobWorkflow::options()]])।
 *
 * ⓘ যা ধরে: মোট = সবচেয়ে সস্তা বিকল্পসহ; "হ্যাঁ"-তে বিকল্প না বাছলে ফেরত; বাছলে বাকি সারি মুছে মোট বাছাটার, ইতিহাসে লেখা;
 *   ট্র্যাক লিংক থেকেও বাছা যায়; একটাই বিকল্প নম্বর হলে সাধারণ কোটেশন; বিকল্প থাকলে আগাম সীমা (ফাঁক ৬৬) খাটে না।
 */
final class TheCustomerPicksOriginalOrCopyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.quote_signature', false);
        $settings->set('service.parts.reserve', false);
    }

    public function test_the_quote_starts_from_the_cheapest_option(): void
    {
        $job = $this->quoted();
        $this->assertSame(JobCard::AWAITING_CONSENT, $job->status);
        $this->assertSame([1 => '3700.0000', 2 => '1900.0000'], JobWorkflow::options($job));
        $this->assertSame('1900.0000', (string) $job->quote_total);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-consent-option', false);
        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertOk()->assertSee('data-track-options', false);
    }

    public function test_a_yes_needs_an_option_and_keeps_only_that_one(): void
    {
        $job = $this->quoted();
        try {
            app(JobWorkflow::class)->consent($job, true, 'phone', null);
            $this->fail('⛔ বিকল্প না বেছেই "হ্যাঁ" নেওয়া হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('option', $e->errors());
        }

        $done = app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', null, null, 2)->fresh();
        $this->assertSame(JobCard::IN_REPAIR, $done->status);
        $this->assertSame('1900.0000', (string) $done->quote_total);
        $this->assertSame(['Labour', 'Copy screen'], $done->lines()->orderBy('line_no')->pluck('description')->all());
        $this->assertTrue(JobWorkflow::quoteMatches($done));
    }

    public function test_the_customer_picks_on_the_track_page(): void
    {
        $job = $this->quoted();
        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'yes'])->assertSessionHasErrors('option');
        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'yes', 'option' => 1])->assertSessionHasNoErrors();
        $this->assertSame('3700.0000', (string) $job->fresh()->quote_total);
    }

    public function test_one_option_number_is_a_plain_quote_and_no_preapproval_with_options(): void
    {
        $job = $this->job('5000');
        $plain = app(JobWorkflow::class)->quote($job, 'Screen', '0', [
            ['kind' => 'labour', 'description' => 'Labour', 'qty' => '1', 'unit_price' => '400', 'option_no' => 2],
        ])->fresh();
        $this->assertSame([], JobWorkflow::options($plain));
        $this->assertSame(JobCard::IN_REPAIR, $plain->status, 'ⓘ সীমার মধ্যে সাধারণ কোটেশন — নিজে থেকে "হ্যাঁ"');

        $withOptions = $this->quoted('5000');
        $this->assertSame(JobCard::AWAITING_CONSENT, $withOptions->status, '⛔ বিকল্প থাকলে গ্রাহককেই বাছতে হয়।');
    }

    private function job(?string $limit = null): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-O-'.uniqid(), 'received_at' => now(), 'preapproved_limit' => $limit,
            'intake_signature' => 'data:image/png;base64,iVBORw0KGgo=', 'intake_signer' => 'Test',
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01711222997',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }

    private function quoted(?string $limit = null): JobCard
    {
        return app(JobWorkflow::class)->quote($this->job($limit), 'Screen broken', '200', [
            ['kind' => 'labour', 'description' => 'Labour', 'qty' => '1', 'unit_price' => '500'],
            ['kind' => 'labour', 'description' => 'Original screen', 'qty' => '1', 'unit_price' => '3000', 'option_no' => 1],
            ['kind' => 'labour', 'description' => 'Copy screen', 'qty' => '1', 'unit_price' => '1200', 'option_no' => 2],
        ])->fresh();
    }
}
