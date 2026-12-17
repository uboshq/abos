<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১২১: গ্রাহক "না" বলা কাজ।
 *
 * ⓘ যা ধরে: "না" বলা কাজ তালিকায়; এক ক্লিকে এস্টিমেট "না"-র সারি আর দামসহ, দ্বিতীয় ক্লিকে নতুন নয়; সময় হলে একবার SMS,
 *   এস্টিমেট হয়ে গেলে বা গ্রাহক পরে এলে নয়।
 */
final class DeclinedWorkComesBackLaterTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.quote_signature', false);
        $settings->set('service.parts.reserve', false);
        $settings->set('service.declined_remind_days', 5);
    }

    public function test_the_declined_lines_become_one_estimate(): void
    {
        $job = $this->declined('01711000101');

        $this->get(route('service.declined.index'))->assertOk()->assertSee('data-declined', false)->assertSee($job->document_no);

        $this->post(route('service.declined.estimate', ['job' => $job->id]))->assertRedirect();
        $estimate = Estimate::query()->latest('id')->firstOrFail();
        $this->assertSame(0, bccomp((string) $estimate->total, '1300', 4));
        $this->assertSame(['Screen fit', 'Frame fix'], array_column($estimate->lines, 'description'));
        $this->assertSame((int) $estimate->id, (int) $job->fresh()->declined_estimate_id);

        $this->post(route('service.declined.estimate', ['job' => $job->id]))->assertRedirect(route('service.estimate.show', ['estimate' => $estimate->id]));
        $this->assertSame(1, Estimate::query()->where('problem', 'like', '%'.$job->document_no.'%')->count(), '⛔ দ্বিতীয় ক্লিকে আরেকটা এস্টিমেট।');
    }

    public function test_one_reminder_when_due_and_none_after_an_estimate(): void
    {
        SmsGatewayPhone::query()->create(['company_id' => $this->company, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-declined-test'),
            'daily_limit' => 500, 'is_active' => true]);
        $remind = $this->declined('01711000102');
        $made = $this->declined('01711000103');
        $this->post(route('service.declined.estimate', ['job' => $made->id]));

        $this->travel(6)->days();
        $this->artisan('service:declined-work')->assertSuccessful();
        $phones = SmsOutbox::query()->where('company_id', $this->company)->pluck('phone')->map(fn ($p) => preg_replace('/\D/', '', (string) $p));
        $this->assertSame(1, $phones->filter(fn ($p) => str_ends_with($p, '1711000102'))->count());
        $this->assertSame(0, $phones->filter(fn ($p) => str_ends_with($p, '1711000103'))->count(), '⛔ এস্টিমেট হয়ে যাওয়ার পরেও SMS।');
        $this->assertNotNull($remind->fresh()->declined_reminded_at);

        $count = SmsOutbox::query()->where('company_id', $this->company)->count();
        $this->travel(1)->days();
        $this->artisan('service:declined-work')->assertSuccessful();
        $this->assertSame($count, SmsOutbox::query()->where('company_id', $this->company)->count(), '⛔ একই কাজে আবার SMS।');
    }

    private function declined(string $phone): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-D-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        app(JobWorkflow::class)->quote($job, 'Screen broken', '0', [
            ['kind' => 'labour', 'description' => 'Screen fit', 'qty' => '1', 'unit_price' => '1000'],
            ['kind' => 'labour', 'description' => 'Frame fix', 'qty' => '1', 'unit_price' => '300'],
        ]);
        app(JobWorkflow::class)->consent($job->fresh(), false, 'phone', 'too much');

        return $job->fresh();
    }
}
