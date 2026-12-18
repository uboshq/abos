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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ২৯: কোটেশনের মেয়াদ ([[JobWorkflow::quoteValidUntil()]])।
 *
 * ⓘ যা ধরে: কোটেশন পাঠালে দিন লেখা হয়; মেয়াদের ভেতরে "হ্যাঁ" চলে; পেরোলে "হ্যাঁ" ফেরত, "না" চলে; নতুন কোটেশনে মেয়াদ আবার শুরু;
 *   সেটিং ০ = মেয়াদ নেই; গ্রাহকের ট্র্যাক লিংক থেকেও একই নিয়ম।
 */
final class AnOldQuoteCannotBeSaidYesToTest extends TestCase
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
        $settings->set('service.quote_valid_days', 7);
    }

    public function test_a_yes_inside_the_days_goes_through(): void
    {
        $job = $this->quoted();
        $this->assertNotNull($job->quote_sent_at);

        $this->travel(6)->days();
        $done = app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', 'ok');

        $this->assertSame('approved', $done->consent_state);
    }

    public function test_a_yes_after_the_days_is_refused_but_a_no_is_taken(): void
    {
        $job = $this->quoted();
        $this->travel(9)->days();

        try {
            app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', 'late yes');
            $this->fail('an expired quote took a yes');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('via', $e->errors());
        }
        $this->assertSame(JobCard::AWAITING_CONSENT, $job->fresh()->status);

        $no = app(JobWorkflow::class)->consent($job->fresh(), false, 'phone', 'no thanks');
        $this->assertSame('declined', $no->consent_state);
    }

    public function test_a_late_yes_from_the_track_page_is_sent_back(): void
    {
        $job = $this->quoted();
        $this->assertNotNull($job->public_id);
        $this->travel(9)->days();
        auth()->logout();

        // ⛔ গ্রাহকের লিংক থেকেও একই পাহারা — মেয়াদ পেরোলে "হ্যাঁ" ফেরত, কার্ড যেমন ছিল তেমনই
        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'yes'])
            ->assertRedirect()->assertSessionHasErrors('via');
        $late = $job->fresh();
        $this->assertSame(JobCard::AWAITING_CONSENT, $late->status);
        $this->assertNull($late->consent_at);

        // ⓘ "না" লিংক থেকেও নেওয়া যায়
        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'no'])
            ->assertRedirect(route('service.track.show', ['code' => $job->public_id]))->assertSessionHasNoErrors();
        $this->assertSame('declined', $job->fresh()->consent_state);
    }

    public function test_a_yes_from_the_track_page_inside_the_days_goes_through(): void
    {
        $job = $this->quoted();
        $this->travel(6)->days();
        auth()->logout();

        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'yes'])
            ->assertSessionHasNoErrors();
        $this->assertSame('approved', $job->fresh()->consent_state);
    }

    public function test_a_new_quote_starts_the_days_again(): void
    {
        $job = $this->quoted();
        $this->travel(9)->days();

        app(JobWorkflow::class)->quote($job->fresh(), 'Screen broken', '200', [
            ['kind' => 'labour', 'description' => 'Screen fit', 'qty' => '1', 'unit_price' => '900'],
        ]);
        $done = app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', 'ok');

        $this->assertSame('approved', $done->consent_state);
    }

    /** ⭐ ফাঁক ১১৩ — প্রস্তাবের সংস্করণ: দাম বাড়লে নতুন সংস্করণ, আগেরটা মোছে না; "হ্যাঁ" কেবল নতুনটায়; পাতায় দুটোই */
    public function test_every_quote_keeps_its_versions_and_the_answer_sits_on_its_own(): void
    {
        $job = $this->quoted();
        app(JobWorkflow::class)->quote($job->fresh(), 'Screen broken', '200', [
            ['kind' => 'labour', 'description' => 'Screen fit', 'qty' => '1', 'unit_price' => '800'],
            ['kind' => 'labour', 'description' => 'Frame fix', 'qty' => '1', 'unit_price' => '300'],
        ]);
        app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', 'ok');

        $v = \App\Modules\Service\Models\QuoteVersion::query()->where('job_card_id', $job->id)->orderBy('id')->get();
        $this->assertCount(2, $v, '⛔ নতুন প্রস্তাব আগেরটা মুছে দিল।');
        $this->assertSame([1, 2], $v->pluck('version')->all());
        $this->assertNull($v[0]->consent_state, '⛔ পুরোনো সংস্করণে "হ্যাঁ" বসল।');
        $this->assertSame('approved', $v[1]->consent_state, '"হ্যাঁ" নতুন সংস্করণে বসেনি।');
        $this->assertCount(1, $v[0]->lines);
        $this->assertCount(2, $v[1]->lines);
        $this->assertSame(0, bccomp((string) $v[0]->total, '1000', 4));
        $this->assertSame(0, bccomp((string) $v[1]->total, '1300', 4));

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()
            ->assertSee('data-quote-versions', false)->assertSee('Frame fix');
    }

    public function test_zero_days_means_no_limit(): void
    {
        app(SettingsService::class)->set('service.quote_valid_days', 0);
        $job = $this->quoted();
        $this->travel(60)->days();

        $this->assertSame('approved', app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', 'ok')->consent_state);
    }

    private function quoted(): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-Q-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01711222999',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();

        return app(JobWorkflow::class)->quote($job, 'Screen broken', '200', [
            ['kind' => 'labour', 'description' => 'Screen fit', 'qty' => '1', 'unit_price' => '800'],
        ])->fresh();
    }
}
