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
use Tests\TestCase;

/**
 * ⭐ দোকান যাচাই → প্রস্তাবের কাগজ → চালু করার সারি (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক;
 * [[ShopVisitController::proposal()]], [[OnboardingController]], [[Onboardings]])।
 *
 * ⓘ যা ধরে: প্রস্তাবের পাতায় প্যাকেজ, মাসিক ভাড়া, সেটআপ খরচ আর খোলা মডিউল যাচাই থেকে নিজে আসে, WhatsApp লিংক দোকানের নম্বরে;
 *   "রাজি" একবারই সারিতে তোলে; ধাপ একটা একটা এগোয়, তারিখ বসে; পাঁচে চালু, আর এগোয় না;
 *   একই ধাপে সীমার বেশি দিন হলে লাল।
 */
final class AnAgreedShopWalksFiveStepsToGoingLiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function visit(): ShopVisit
    {
        $this->post(route('crm.shop_visit.store'), [
            'source' => 'field', 'shop_name' => 'Karim Mobile', 'owner_name' => 'Karim', 'phone' => '01711-000001',
            'address' => 'Jamuna Future Park', 'interest' => 'hot', 'consent' => 1,
            'lat' => '23.8130000', 'lng' => '90.4240000', 'gps_accuracy_m' => 10,
            'package' => ['multi_branch', 'receipt_printer'], 'users_count' => 3, 'offered_price' => 1500, 'setup_fee' => 5000,
        ])->assertSessionHasNoErrors();

        return ShopVisit::query()->where('shop_name', 'Karim Mobile')->latest('id')->firstOrFail();
    }

    public function test_the_proposal_builds_itself_from_the_survey(): void
    {
        $visit = $this->visit();
        $this->assertSame(0, bccomp((string) $visit->setup_fee, '5000', 4), '⛔ সেটআপ খরচ যাচাইয়ে বসেনি');

        $this->get(route('crm.shop_visit.proposal', $visit->public_id))->assertOk()
            ->assertSee('data-proposal-monthly', false)->assertSee('1,500')
            ->assertSee('5,000')
            ->assertSee(__('crm::onboarding.mod_branches'))
            ->assertSee(__('crm::shop_visit.pkg_receipt_printer'))
            ->assertSee('https://wa.me/8801711000001', false)
            ->assertSee('data-proposal-agree', false);
    }

    public function test_agreeing_queues_the_shop_once_and_it_walks_to_live(): void
    {
        $visit = $this->visit();

        $this->post(route('crm.shop_visit.agree', $visit->public_id))->assertRedirect(route('crm.onboarding.index'));
        $this->post(route('crm.shop_visit.agree', $visit->public_id));
        $this->assertSame(1, Onboarding::query()->where('shop_visit_id', $visit->id)->count(), '⛔ এক দোকান দুইবার সারিতে');

        $row = Onboarding::query()->where('shop_visit_id', $visit->id)->firstOrFail();
        $this->get(route('crm.onboarding.index'))->assertOk()->assertSee('data-onboarding-row="'.$row->public_id.'"', false)->assertSee('data-step="1"', false);

        foreach ([2, 3, 4, 5] as $step) {
            $this->post(route('crm.onboarding.next', $row->public_id), ['note' => 'ধাপ '.$step])->assertRedirect(route('crm.onboarding.index'));
            $fresh = $row->fresh();
            $this->assertSame($step, $fresh->step);
            $this->assertNotNull($fresh->{Onboarding::STEPS[$step]}, "⛔ ধাপ {$step}-এর তারিখ বসেনি");
        }

        $this->assertTrue($row->fresh()->isLive());
        $this->post(route('crm.onboarding.next', $row->public_id))->assertSessionHasErrors('step');
        $this->get(route('crm.shop_visit.proposal', $visit->public_id))->assertSee('data-proposal-queue', false);
    }

    public function test_a_shop_stuck_on_a_step_turns_red(): void
    {
        $visit = $this->visit();
        $this->post(route('crm.shop_visit.agree', $visit->public_id));
        $row = Onboarding::query()->where('shop_visit_id', $visit->id)->firstOrFail();

        $this->get(route('crm.onboarding.index'))->assertSee('data-late="0"', false);

        $row->forceFill(['agreed_at' => now()->subDays(5)])->save();
        $this->get(route('crm.onboarding.index'))->assertSee('data-late="1"', false);
    }
}
