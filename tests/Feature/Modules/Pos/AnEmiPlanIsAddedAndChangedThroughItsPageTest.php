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
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ EMI প্ল্যানের পাতার দুটো দরজা — নতুন প্ল্যান (pos.emi_plans.store) আর সম্পাদনা (pos.emi_plans.update);
 *   টেস্ট-ফাঁক খোঁজায় (২০ ডিসেম্বর ২০২৬) দুটোরই কোনো টেস্ট ছিল না, কেবল চালু/বন্ধের ছিল।
 *
 *   ⓵ পাতা থেকে বসানো প্ল্যান চালু অবস্থায় বসে
 *   ⓶ একই কার্ডে একই মেয়াদ দুবার নয়; ব্যাংকের কার্ড নয় এমন পদ্ধতিতে EMI নয়
 *   ⓷ সম্পাদনায় চার্জ আর ন্যূনতম বিল বদলায় — কার্ড আর মেয়াদ নয়, ফর্মে পাঠালেও (নতুন মেয়াদ = নতুন প্ল্যান)
 *   ⓸ সীমার বাইরের চার্জ ফেরে, আর প্ল্যান যেমন ছিল তেমনই থাকে
 */
final class AnEmiPlanIsAddedAndChangedThroughItsPageTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private PaymentMethod $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $bank = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-EMIP', 'name_en' => 'Page Bank', 'name_bn' => 'Page Bank',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $this->card = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'EMIPAGE', 'name_en' => 'Page Bank card', 'name_bn' => 'Page Bank card',
            'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);
    }

    public function test_a_plan_added_on_the_page_starts_on_and_cannot_be_added_twice(): void
    {
        $this->post(route('pos.emi_plans.store'), ['payment_method_id' => $this->card->id, 'months' => 6, 'merchant_rate' => '3.5', 'min_amount' => '5000'])
            ->assertRedirect(route('pos.emi_plans'))->assertSessionHasNoErrors();

        $plan = EmiPlan::query()->where('payment_method_id', $this->card->id)->sole();
        $this->assertTrue((bool) $plan->is_active, '⛔ পাতা থেকে বসানো প্ল্যান বন্ধ অবস্থায় বসল।');
        $this->assertSame(6, (int) $plan->months);
        $this->assertSame(0, bccomp('3.5', (string) $plan->merchant_rate, 4));

        $this->post(route('pos.emi_plans.store'), ['payment_method_id' => $this->card->id, 'months' => 6, 'merchant_rate' => '4', 'min_amount' => '5000'])
            ->assertSessionHasErrors('months');
        $this->assertSame(1, EmiPlan::query()->where('payment_method_id', $this->card->id)->count(), '⛔ একই কার্ডে একই মেয়াদের প্ল্যান দুবার বসল।');

        $cash = PaymentMethod::query()->where('code', 'CASH')->firstOrFail();
        $this->post(route('pos.emi_plans.store'), ['payment_method_id' => $cash->id, 'months' => 3, 'merchant_rate' => '2', 'min_amount' => '0'])
            ->assertSessionHasErrors('payment_method_id');
        $this->assertSame(0, EmiPlan::query()->where('payment_method_id', $cash->id)->count(), '⛔ নগদে EMI প্ল্যান বসল।');
    }

    public function test_the_edit_changes_the_charge_and_minimum_but_never_the_card_or_the_months(): void
    {
        $this->post(route('pos.emi_plans.store'), ['payment_method_id' => $this->card->id, 'months' => 6, 'merchant_rate' => '3.5', 'min_amount' => '5000']);
        $plan = EmiPlan::query()->where('payment_method_id', $this->card->id)->sole();
        $cash = PaymentMethod::query()->where('code', 'CASH')->firstOrFail();

        $this->put(route('pos.emi_plans.update', $plan), [
            'merchant_rate' => '4.25', 'min_amount' => '8000', 'is_active' => '1',
            // ⛔ পাতায় এ দুটো ঘর নেই — হাতে পাঠালেও বদলায় না
            'months' => 24, 'payment_method_id' => $cash->id,
        ])->assertRedirect(route('pos.emi_plans'))->assertSessionHasNoErrors();

        $plan->refresh();
        $this->assertSame(0, bccomp('4.25', (string) $plan->merchant_rate, 4), '⛔ সম্পাদনায় চার্জ বদলাল না।');
        $this->assertSame(0, bccomp('8000', (string) $plan->min_amount, 4), '⛔ সম্পাদনায় ন্যূনতম বিল বদলাল না।');
        $this->assertSame(6, (int) $plan->months, '⛔ সম্পাদনায় মেয়াদ বদলে গেল — নতুন মেয়াদ নতুন প্ল্যান হওয়ার কথা।');
        $this->assertSame((int) $this->card->id, (int) $plan->payment_method_id, '⛔ সম্পাদনায় কার্ড বদলে গেল।');
        $this->assertTrue((bool) $plan->is_active);

        // ⓘ চালুর টিক না থাকলে বন্ধ — পাতার চেকবক্সের নিয়ম
        $this->put(route('pos.emi_plans.update', $plan), ['merchant_rate' => '4.25', 'min_amount' => '8000'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $plan->fresh()->is_active, '⛔ টিক তুলে দেওয়ার পরও প্ল্যান চালু রইল।');
    }

    public function test_a_charge_out_of_range_is_refused_and_the_plan_stays_as_it_was(): void
    {
        $this->post(route('pos.emi_plans.store'), ['payment_method_id' => $this->card->id, 'months' => 6, 'merchant_rate' => '3.5', 'min_amount' => '5000']);
        $plan = EmiPlan::query()->where('payment_method_id', $this->card->id)->sole();

        $this->put(route('pos.emi_plans.update', $plan), ['merchant_rate' => '150', 'min_amount' => '5000', 'is_active' => '1'])
            ->assertSessionHasErrors('merchant_rate');

        $this->assertSame(0, bccomp('3.5', (string) $plan->fresh()->merchant_rate, 4), '⛔ সীমার বাইরের চার্জ বসে গেল।');
    }
}
