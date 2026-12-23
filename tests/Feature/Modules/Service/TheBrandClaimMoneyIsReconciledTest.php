<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Http\Controllers\RmaController;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৬ — ব্র্যান্ডের কাছে দাবির টাকা মেলানো ([[RmaController::reconcile()]])।
 *
 * ⓘ যা ধরে: আংশিক টাকা লেখা যায়; দাবির বেশি নয়; টাকা না লিখে "পাওয়া গেছে" নয়; পাতায় দাবি/এল/বাকি/বাতিল,
 *   বাকির বয়স আর ব্র্যান্ড ধরে বাকি।
 */
final class TheBrandClaimMoneyIsReconciledTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_claims_are_reconciled_with_partial_money_and_ages(): void
    {
        $a = $this->job('Acme');
        $this->post(route('service.job.claim', ['job' => $a->id]), ['claim_amount' => '1000', 'claim_state' => 'open', 'claim_received' => '1200'])->assertSessionHasErrors('claim_received');
        $this->post(route('service.job.claim', ['job' => $a->id]), ['claim_amount' => '1000', 'claim_state' => 'settled'])->assertSessionHasErrors('claim_received');
        $this->post(route('service.job.claim', ['job' => $a->id]), ['claim_amount' => '1000', 'claim_state' => 'open', 'claim_received' => '400'])->assertSessionHasNoErrors();
        // ⓘ abos-64: "1e3" ঘরে ৫০০ নয়, ভুল দেখায়; দাবি ফাঁকা থাকলে রাখা দাবির সঙ্গে মেলে
        $this->post(route('service.job.claim', ['job' => $a->id]), ['claim_amount' => '1e3', 'claim_state' => 'open'])->assertSessionHasErrors('claim_amount');
        $this->post(route('service.job.claim', ['job' => $a->id]), ['claim_state' => 'open', 'claim_received' => '1e2'])->assertSessionHasErrors('claim_received');
        $this->post(route('service.job.claim', ['job' => $a->id]), ['claim_state' => 'open', 'claim_received' => '1500'])->assertSessionHasErrors('claim_received');
        $this->post(route('service.job.claim', ['job' => $a->id]), ['claim_state' => 'open', 'claim_received' => '400'])->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp((string) $a->fresh()->claim_amount, '1000', 2));
        $back = $this->job('Acme');
        $this->post(route('service.job.claim', ['job' => $back->id]), ['claim_amount' => '300', 'claim_state' => 'rejected', 'claim_received' => '100'])->assertSessionHasNoErrors();
        $this->assertNull($back->fresh()->claim_received);
        // ⓘ sv22: মেমোরির $back পুরোনো (null) — refresh ছাড়া forceFill 'বদল নেই' ভেবে সংরক্ষণ করত না
        $back->refresh()->forceFill(['claim_amount' => null, 'claim_state' => null])->save();
        $this->assertSame(now()->toDateString(), $a->fresh()->claim_opened_on->toDateString());

        $old = $this->job('Zeta');
        $old->forceFill(['claim_amount' => '500', 'claim_state' => 'open', 'claim_opened_on' => now()->subDays(75)->toDateString()])->save();
        $gone = $this->job('Acme');
        $gone->forceFill(['claim_amount' => '300', 'claim_state' => 'rejected'])->save();
        $paid = $this->job('Acme');
        $paid->forceFill(['claim_amount' => '200', 'claim_received' => '200', 'claim_state' => 'settled'])->save();
        $short = $this->job('Zeta');
        $short->forceFill(['claim_amount' => '100', 'claim_received' => '60', 'claim_state' => 'settled'])->save();

        $r = RmaController::reconcile();
        // দাবি = এল + বাকি + মাফ + বাতিল
        $this->assertSame(0, bccomp($r['claimed'], '2100', 2));
        $this->assertSame(0, bccomp($r['received'], '660', 2));
        $this->assertSame(0, bccomp($r['outstanding'], '1100', 2));
        $this->assertSame(0, bccomp($r['waived'], '40', 2));
        $this->assertSame(0, bccomp($r['rejected'], '300', 2));
        $this->assertSame(0, bccomp($r['ages']['0_30'], '600', 2));
        $this->assertSame(0, bccomp($r['ages']['61_90'], '500', 2));
        $this->assertSame('Acme', $r['brands']->first()['brand']);

        $this->get(route('service.claim.index'))->assertOk()->assertSee('data-claim-recon', false)->assertSee('data-claim-ages', false);
    }

    /**
     * ⛔ input-shape পুনঃপাঠ (২৪ ডিসেম্বর ২০২৬): ঠিকানায় অবস্থা না থাকলে "খোলা"; ছাঁকনির "—" (`?state=`) মানে যেকোনো অবস্থা —
     *   খালিটা "খোলা" দিয়ে ঢাকলে "সব" বাছাই চুপচাপ "খোলা" হয়ে যেত।
     */
    public function test_an_empty_state_filter_shows_every_claim_and_no_filter_shows_the_open_ones(): void
    {
        $open = $this->job('Acme');
        $open->forceFill(['claim_amount' => '500', 'claim_state' => 'open'])->save();
        $gone = $this->job('Zeta');
        $gone->forceFill(['claim_amount' => '300', 'claim_state' => 'rejected'])->save();

        $this->get(route('service.claim.index'))->assertOk()->assertSee($open->document_no)->assertDontSee($gone->document_no);
        $this->get(route('service.claim.index').'?state=')->assertOk()->assertSee($open->document_no)->assertSee($gone->document_no);
        $this->get(route('service.claim.index', ['state' => 'rejected']))->assertOk()->assertDontSee($open->document_no)->assertSee($gone->document_no);
        $this->get(route('service.claim.index').'?state[]=open')->assertOk();
    }

    private function job(string $brand): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-C-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_REPAIR, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000008',
            'device_type' => 'phone', 'brand' => $brand, 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
