<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Onboarding;
use App\Modules\Crm\Models\ShopVisit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⛔ চালু করার সারি — পর্যালোচনা, ২২ ডিসেম্বর ২০২৬ ([[Onboardings::advance()]], [[ShopVisitController::agree()]])।
 *
 * ⓘ যা ধরে: একই ধাপ দেখে দুজন "এগোন" চাপলে দোকান এক ধাপই এগোয় — দ্বিতীয় চাপ বলে "এর মধ্যেই এগিয়েছে", একটা ধাপ ডিঙিয়ে তারিখ বসায় না;
 *   মাঠের যাচাইকারী নিজের যাচাইয়ে "রাজি" চাপলে সারিতে ওঠে আর তিনি প্রস্তাবের পাতায় ফেরেন — সারির পাতা ম্যানেজারের, তাঁকে ৪০৩ নয়।
 */
final class AnOnboardingStepIsTakenOnceEvenWhenTwoPressTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function visit(): ShopVisit
    {
        $this->post(route('crm.shop_visit.store'), [
            'source' => 'field', 'shop_name' => 'Rahim Store', 'owner_name' => 'Rahim', 'phone' => '01711-000002',
            'address' => 'Mirpur 10', 'interest' => 'hot', 'consent' => 1,
            'lat' => '23.8070000', 'lng' => '90.3680000', 'gps_accuracy_m' => 10,
            'package' => ['multi_branch'], 'users_count' => 2, 'offered_price' => 1200, 'setup_fee' => 3000,
        ])->assertSessionHasNoErrors();

        return ShopVisit::query()->where('shop_name', 'Rahim Store')->latest('id')->firstOrFail();
    }

    public function test_two_presses_on_the_same_step_move_the_shop_one_step(): void
    {
        $visit = $this->visit();
        $this->post(route('crm.shop_visit.agree', $visit->public_id));
        $row = Onboarding::query()->where('shop_visit_id', $visit->id)->firstOrFail();
        $this->assertSame(1, $row->step);

        $this->get(route('crm.onboarding.index'))->assertSee('name="from" value="1"', false);

        // ⓘ দুজনেই ধাপ ১ দেখে চাপলেন
        $this->post(route('crm.onboarding.next', $row->public_id), ['from' => 1])->assertSessionHasNoErrors();
        $this->post(route('crm.onboarding.next', $row->public_id), ['from' => 1])->assertSessionHasErrors('step');

        $fresh = $row->fresh();
        $this->assertSame(2, $fresh->step, '⛔ এক ধাপের জন্য দুই চাপে দোকান দুই ধাপ এগোল');
        $this->assertNull($fresh->{Onboarding::STEPS[3]}, '⛔ না-সারা ধাপের তারিখ বসে গেছে');

        // ⓘ ধাপ না পাঠালে (পুরনো ফর্ম) আগের মতো এক ধাপ
        $this->post(route('crm.onboarding.next', $row->public_id))->assertSessionHasNoErrors();
        $this->assertSame(3, $row->fresh()->step);
    }

    public function test_a_field_surveyor_who_agrees_lands_on_the_proposal_not_a_forbidden_page(): void
    {
        $visit = $this->visit();

        $surveyor = User::factory()->create(['current_company_id' => $this->company->id]);
        $surveyor->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.view', 'crm.visit.view_own', 'crm.visit.create'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $surveyor->givePermissionTo(['crm.visit.view_own', 'crm.visit.create']);
        $this->assertFalse($surveyor->can('crm.visit.view_all'));
        $visit->forceFill(['surveyed_by' => $surveyor->id])->save();

        $this->actingAs($surveyor)->post(route('crm.shop_visit.agree', $visit->public_id))
            ->assertRedirect(route('crm.shop_visit.proposal', $visit->public_id));
        $this->assertSame(1, Onboarding::query()->where('shop_visit_id', $visit->id)->count());
    }
}
