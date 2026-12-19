<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Pos\Models\Feedback;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রিটেইলের চারটা কাঁচা তালিকা নিয়মের ছাঁচে (CO, ২০ ডিসেম্বর ২০২৬): সদস্যপদ, EFD সংযোগ, EMI প্ল্যান, মতামত।
 *
 *   ⓵ চারটা পাতাই খোলে, ঘরের ছাঁচে (ছাঁকনির প্যানেল, টুলবার, x-ui.table, ⋮, পাতা)
 *   ⓶ মতামতের তারার ছাঁকনি সত্যিই ছাঁকে; পুরোনো `?status=` / `?tier=` লিংক আগের মতো চলে
 *   ⓷ EMI প্ল্যানের ⋮: বদলের পাতা খোলে, চালু/বন্ধ এক চাপে, চার্জ যেমন ছিল তেমনি থাকে
 */
final class FourRetailListsWearTheListFrameTest extends TestCase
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

    public function test_the_four_pages_open_in_the_list_frame(): void
    {
        foreach (['pos.memberships', 'pos.efd_link', 'pos.emi_plans', 'pos.feedback'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('data-boxed', false)
                ->assertSee('id="list-form"', false)
                ->assertDontSee('<table class="ui-list w-full text-sm">', false);
        }

        $this->get(route('pos.efd_link', ['status' => 'awaiting']))->assertOk();
        $this->get(route('pos.memberships', ['tier' => 0]))->assertOk()->assertSee('data-tier-list', false);
    }

    public function test_the_feedback_stars_filter_really_filters(): void
    {
        foreach ([5 => 'Lovely visit', 1 => 'Long queue'] as $rating => $word) {
            Feedback::query()->create(['company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(),
                'rating' => $rating, 'comment' => $word, 'created_by' => auth()->id()]);
        }

        $this->get(route('pos.feedback', ['stars' => 'bad']))->assertOk()->assertSee('Long queue')->assertDontSee('Lovely visit');
        $this->get(route('pos.feedback', ['q' => 'Lovely']))->assertOk()->assertSee('Lovely visit')->assertDontSee('Long queue');
        $this->get(route('pos.feedback'))->assertOk()->assertSee('data-feedback-row', false);
    }

    public function test_an_emi_plan_is_changed_on_its_own_page_and_switched_from_its_menu(): void
    {
        app(StandardChart::class)->install();
        $bank = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-EMIF', 'name_en' => 'Frame Bank', 'name_bn' => 'Frame Bank',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $card = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'EMIFRAME', 'name_en' => 'Frame Bank card', 'name_bn' => 'Frame Bank card',
            'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);
        $plan = app(EmiPlanService::class)->save(['payment_method_id' => $card->id, 'months' => 6, 'merchant_rate' => '3.5', 'min_amount' => '5000']);

        $this->get(route('pos.emi_plans'))->assertOk()->assertSee('data-emi-plan="'.$plan->id.'"', false)
            ->assertSee(e(route('pos.emi_plans.toggle', $plan)), false);
        $this->get(route('pos.emi_plans.edit', $plan))->assertOk()->assertSee('data-emi-edit', false)->assertSee('Frame Bank card');

        $this->post(route('pos.emi_plans.toggle', $plan))->assertRedirect();
        $off = EmiPlan::query()->findOrFail($plan->id);
        $this->assertFalse($off->is_active, '⛔ ⋮-এর "বন্ধ করুন" প্ল্যান বন্ধ করল না।');
        $this->assertSame(0, bccomp('3.5', (string) $off->merchant_rate, 4), '⛔ চালু/বন্ধে চার্জ বদলে গেল।');

        $this->get(route('pos.emi_plans', ['state' => 'off']))->assertOk()->assertSee('data-emi-plan="'.$plan->id.'"', false);
        $this->get(route('pos.emi_plans', ['state' => 'on']))->assertOk()->assertDontSee('data-emi-plan="'.$plan->id.'"', false);
    }
}
