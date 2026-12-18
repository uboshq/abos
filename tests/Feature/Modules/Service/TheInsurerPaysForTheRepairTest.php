<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\InsuranceClaim;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৮ — বিমা কোম্পানির দাবির খাতা ([[InsuranceClaimController]])।
 *
 * ⓘ যা ধরে: প্রথমে কেবল "জমা"; অনুমোদিত অঙ্ক চাওয়ার বেশি নয়, গ্রাহকের ভাগ অনুমোদিতের বেশি নয়; অনুমোদিত হলে অঙ্ক লাগে;
 *   জমা → অনুমোদিত → টাকা এল; টাকা-এল আর নাকচের পরে আর বদল নয়; নাকচে অঙ্ক থাকে না; বিল বা হিসাবে কিছু হয় না;
 *   বিলের অনুমতি ছাড়া 403; তালিকা আর মোট।
 */
final class TheInsurerPaysForTheRepairTest extends TestCase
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
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-INS-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000158',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'Cracked screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    public function test_an_insurance_claim_moves_forward_only_and_never_touches_the_bill(): void
    {
        $job = $this->job();
        $go = fn (array $over) => $this->post(route('service.job.insurance', ['job' => $job->id]), [...[
            'insurer' => 'Green Delta', 'policy_no' => 'GD-PH-9', 'claim_no' => 'CL-1', 'state' => 'filed',
            'claimed_amount' => '12000', 'filed_on' => now()->toDateString(),
        ], ...$over]);

        $go(['state' => 'paid', 'approved_amount' => '10000'])->assertSessionHasErrors('state');
        $go(['claimed_amount' => '12e3'])->assertSessionHasErrors('claimed_amount');
        $go([])->assertSessionHasNoErrors();
        $claim = InsuranceClaim::query()->where('job_card_id', $job->id)->firstOrFail();
        $this->assertSame('filed', $claim->state);

        $go(['state' => 'approved'])->assertSessionHasErrors('approved_amount');
        $go(['state' => 'approved', 'approved_amount' => '13000'])->assertSessionHasErrors('approved_amount');
        $go(['state' => 'approved', 'approved_amount' => '10000', 'excess' => '10500'])->assertSessionHasErrors('excess');
        $go(['state' => 'approved', 'approved_amount' => '10000', 'excess' => '1500'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $claim->fresh()->state);
        $this->assertNotNull($claim->fresh()->decided_on);

        $go(['state' => 'filed', 'approved_amount' => '10000'])->assertSessionHasErrors('state');
        $go(['state' => 'paid', 'approved_amount' => '10000', 'excess' => '1500'])->assertSessionHasNoErrors();
        $go(['state' => 'paid', 'approved_amount' => '9000'])->assertSessionHasErrors('state');
        $this->assertSame(0, bccomp((string) $claim->fresh()->approved_amount, '10000', 2));

        // ⛔ শুধু খাতা — কাজের বিল বা টাকা বদলায়নি
        $this->assertNull($job->fresh()->sales_invoice_id);
        $this->assertSame(JobCard::IN_REPAIR, $job->fresh()->status);

        // ⓘ নাকচে অঙ্ক থাকে না
        $other = $this->job();
        $this->post(route('service.job.insurance', ['job' => $other->id]), ['insurer' => 'Pragati', 'policy_no' => 'P-1', 'state' => 'filed', 'claimed_amount' => '5000', 'filed_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('service.job.insurance', ['job' => $other->id]), ['insurer' => 'Pragati', 'policy_no' => 'P-1', 'state' => 'rejected', 'claimed_amount' => '5000', 'approved_amount' => '4000', 'filed_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertNull(InsuranceClaim::query()->where('job_card_id', $other->id)->value('approved_amount'));

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-insurance-claim="paid"', false);
        $this->get(route('service.insurance.index'))->assertOk()->assertSee('data-insurance-row="'.$claim->id.'"', false)
            ->assertSee('data-insurance-total="rejected"', false)->assertSee('Green Delta');

        // ⓘ বিলের অনুমতি ছাড়া নয়
        $viewer = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $viewer->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $viewer->givePermissionTo(['service.view', 'service.job.view']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer)->post(route('service.job.insurance', ['job' => $other->id]), ['insurer' => 'X', 'policy_no' => 'Y', 'state' => 'filed', 'claimed_amount' => '1', 'filed_on' => now()->toDateString()])->assertForbidden();
        $this->actingAs($viewer)->get(route('service.insurance.index'))->assertForbidden();
    }
}
