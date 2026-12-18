<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৪০: দলের যন্ত্র একসাথে হাতে দেওয়া ([[BatchIntakeController::handover()]])।
 *
 * ⓘ যা ধরে: প্রস্তুতগুলো একসাথে হাতে; একটা প্রস্তুত না হলে একটাও নয়, কোন কার্ড বলে; অন্য দলের কার্ড ঢোকানো যায় না।
 */
final class TheBatchIsHandedOverTogetherTest extends TestCase
{
    use RefreshDatabase;

    private const REF = 'BTEST4001';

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
        $settings->set('service.sms.feedback', false);
    }

    public function test_the_ready_ones_go_together(): void
    {
        $a = $this->job(JobCard::READY);
        $b = $this->job(JobCard::READY);

        $this->get(route('service.batch.show', ['ref' => self::REF]))->assertOk()->assertSee('data-batch-handover', false);
        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id, $b->id], 'collected_by' => 'Office runner'])
            ->assertSessionHasNoErrors();

        $this->assertSame(JobCard::DELIVERED, $a->fresh()->status);
        $this->assertSame(JobCard::DELIVERED, $b->fresh()->status);
    }

    public function test_one_not_ready_keeps_them_all(): void
    {
        $a = $this->job(JobCard::READY);
        $b = $this->job(JobCard::IN_REPAIR);

        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id, $b->id]])->assertSessionHasErrors('jobs');
        $this->assertStringContainsString($b->document_no, (string) session('errors')->first('jobs'));
        $this->assertSame(JobCard::READY, $a->fresh()->status, '⛔ অর্ধেক দল হাতে চলে গেল।');
    }

    /** ⛔ abos-64 — দলেও সাথের জিনিসের যাচাই: চার্জার টিক না থাকলে টীকা লাগে */
    public function test_the_accessories_are_checked_in_a_batch_too(): void
    {
        $a = $this->job(JobCard::READY);
        $a->forceFill(['accessories' => ['charger']])->save();

        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id]])->assertSessionHasErrors('jobs');
        $this->assertSame(JobCard::READY, $a->fresh()->status);

        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id], 'returned' => [$a->id => ['charger']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(JobCard::DELIVERED, $a->fresh()->status);

        // ⓘ abos-64 — কার্ডের নিজের টীকায় কী রইল লিখলে চার্জার ছাড়াই যায়
        $b = $this->job(JobCard::READY);
        $b->forceFill(['accessories' => ['charger']])->save();
        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$b->id], 'notes' => [$b->id => 'Charger kept, cable burnt']])
            ->assertSessionHasNoErrors();
        $this->assertSame(JobCard::DELIVERED, $b->fresh()->status);
    }

    /** ⭐ ফাঁক ১৭০ (abos-64) — হাতে দেওয়ার যাচাইয়ের তালিকা দলের পথেও বাদ পড়ে না */
    public function test_the_handover_checks_are_asked_in_a_batch_too(): void
    {
        app(SettingsService::class)->set('service.handover.checks', "Powered on in front of the customer\nCustomer data checked\n");
        $hash = \App\Modules\Service\Services\FieldService::checklistHash(\App\Modules\Service\Services\JobBilling::handoverChecklist());
        $a = $this->job(JobCard::READY);

        $this->get(route('service.batch.show', ['ref' => self::REF]))->assertOk()->assertSee('data-handover-checks', false)->assertSee($hash, false);
        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id]])->assertSessionHasErrors('jobs');
        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id], 'handover_checks' => [0], 'handover_checks_hash' => $hash])
            ->assertSessionHasErrors('jobs');
        $this->assertSame(JobCard::READY, $a->fresh()->status, '⛔ যাচাই ছাড়াই দলে হাতে চলে গেল।');

        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id], 'handover_checks' => [0, 1], 'handover_checks_hash' => $hash])
            ->assertSessionHasNoErrors();
        $this->assertSame(JobCard::DELIVERED, $a->fresh()->status);
        // ⓘ sv23: রাখা হয় টিক দেওয়া তালিকার লেখাগুলো, ক্রমিক নম্বর নয় (একক হস্তান্তরের মতোই)
        $this->assertSame(\App\Modules\Service\Services\JobBilling::handoverChecklist(), $a->fresh()->handover_checks);
    }

    public function test_a_job_of_another_batch_cannot_ride_along(): void
    {
        $a = $this->job(JobCard::READY);
        $stranger = $this->job(JobCard::READY, 'BOTHER9999');

        $this->post(route('service.batch.handover', ['ref' => self::REF]), ['jobs' => [$a->id, $stranger->id]])->assertNotFound();
        $this->assertSame(JobCard::READY, $stranger->fresh()->status);
    }

    private function job(string $status, string $ref = self::REF): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-B-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Office Ltd', 'customer_phone' => '01711444555',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'outcome' => $status === JobCard::READY ? JobCard::UNREPAIRABLE : null,
            'source' => JobCard::FROM_BATCH, 'source_ref' => $ref,
        ])->fresh();
    }
}
