<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\CustomerTier;
use App\Modules\Promotion\Models\MemberTier;
use App\Modules\Promotion\Models\TierChange;
use App\Modules\Promotion\Services\BillPointRule;
use App\Modules\Promotion\Services\MemberTiers;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সদস্যপদ ও স্তর (মালিক, ১৭ ডিসেম্বর ২০২৬; [[MemberTiers]], [[MembershipController]])।
 *
 * ⓘ যা ধরে: গত ১২ মাসের কেনা (ফেরত বাদে) দিয়ে স্তর নিজে ওঠে আর নামে; স্তরের গুণে বিলের পয়েন্ট বাড়ে;
 *   হাতে বদল সই ছাড়া বসে না (সই হলে বসে, ফেরালে না), আর হাতে বসানো স্তর রাতের হিসাব ছোঁয় না;
 *   সইয়ের ধারা বন্ধ থাকলে কেবল সুপার অ্যাডমিন সরাসরি বসান; পাতা খোলে, ফর্ম চলে।
 */
final class AMemberMovesUpByWhatTheyBuyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->customer = Customer::query()->firstOrFail();
        MemberTier::ensureFor();
    }

    public function test_the_tier_follows_the_last_twelve_months_both_ways(): void
    {
        $tiers = app(MemberTiers::class);
        $start = $tiers->spendOf([(int) $this->customer->id])[(int) $this->customer->id] ?? '0';

        // সীমা ধরে নেওয়া মোটের ওপর বসাই, যাতে ডেমোর আগের বিল ফল না বদলায়
        $silver = MemberTier::query()->where('code', 'SILVER')->firstOrFail();
        $gold = MemberTier::query()->where('code', 'GOLD')->firstOrFail();
        $silver->update(['min_spend' => bcadd($start, '1000', 4)]);
        $gold->update(['min_spend' => bcadd($start, '5000', 4)]);
        MemberTier::query()->whereNotIn('id', [$silver->id, $gold->id])->where('min_spend', '>', 0)->update(['is_active' => false]);

        $bill = $this->aBill('6000');
        $tiers->recalculate([(int) $this->customer->id]);
        $this->assertSame('GOLD', $tiers->rowOf((int) $this->customer->id)?->tier?->code, '⛔ কেনার মোটে স্তর উঠল না।');
        $this->assertSame(CustomerTier::AUTO, $tiers->rowOf((int) $this->customer->id)?->source);

        // বছরের আগের বিল হিসাবে নেই → স্তর নামে
        $bill->forceFill(['trx_date' => now()->subMonths(13)->toDateString()])->save();
        $this->aBill('1500');
        $tiers->recalculate([(int) $this->customer->id]);
        $this->assertSame('SILVER', $tiers->rowOf((int) $this->customer->id)?->tier?->code, '⛔ পুরোনো কেনা বাদ গেলেও স্তর নামল না।');
    }

    public function test_the_tier_multiplies_the_bill_points(): void
    {
        app(SettingsService::class)->set('promotion.points_auto', true);
        app(SettingsService::class)->set('promotion.points_per_amount', 100);
        $rule = app(BillPointRule::class);
        $base = $rule->pointsFor('1000', '1000', '0');

        $gold = MemberTier::query()->where('code', 'GOLD')->firstOrFail();
        $gold->update(['points_multiplier' => '2']);
        CustomerTier::query()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id,
            'tier_id' => $gold->id, 'source' => CustomerTier::AUTO, 'spend_12m' => '0', 'since' => now()]);

        $this->assertSame(bcmul($base, '2', 0), $rule->pointsFor('1000', '1000', '0', (int) $this->customer->id), '⛔ সোনার সদস্যের পয়েন্ট দ্বিগুণ হলো না।');
        $this->assertSame($base, $rule->pointsFor('1000', '1000', '0'), 'ক্রেতা ছাড়া বিলে গুণ নেই।');
    }

    public function test_a_hand_change_waits_for_the_signature_and_the_night_leaves_it_alone(): void
    {
        $signer = $this->aStaff();
        $flow = ApprovalFlow::query()->create(['company_id' => $this->company->id, 'module' => MemberTiers::MODULE,
            'action' => MemberTiers::ACTION, 'threshold_amount' => null, 'is_active' => true]);
        ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $signer->id]);

        $platinum = MemberTier::query()->where('code', 'PLATINUM')->firstOrFail();
        $tiers = app(MemberTiers::class);
        $change = $tiers->requestChange($this->customer, $platinum, 'পুরোনো বড় ক্রেতা', $this->owner);

        $this->assertSame(TierChange::PENDING, $change->status);
        $this->assertNotNull($change->approval_id, '⛔ হাতে বদলের কোনো সইয়ের কাগজ হলো না।');
        $this->assertNotSame('PLATINUM', $tiers->rowOf((int) $this->customer->id)?->tier?->code, '⛔ সইয়ের আগেই স্তর বসে গেল।');

        $this->expectsTheSecondAsk(fn () => $tiers->requestChange($this->customer, $platinum, 'আবার', $this->owner));

        app(ApprovalEngine::class)->approve(Approval::query()->findOrFail($change->approval_id), $signer);

        $this->assertSame(TierChange::APPLIED, $change->fresh()->status, '⛔ সই হলেও বদল বসল না।');
        $row = $tiers->rowOf((int) $this->customer->id);
        $this->assertSame('PLATINUM', $row?->tier?->code);
        $this->assertSame(CustomerTier::MANUAL, $row?->source);

        $tiers->recalculate([(int) $this->customer->id]);
        $this->assertSame('PLATINUM', $tiers->rowOf((int) $this->customer->id)?->tier?->code, '⛔ রাতের হিসাব সইয়ে বসানো স্তর মুছে দিল।');
    }

    public function test_a_refused_change_leaves_the_tier_where_it_was(): void
    {
        $signer = $this->aStaff();
        $flow = ApprovalFlow::query()->create(['company_id' => $this->company->id, 'module' => MemberTiers::MODULE,
            'action' => MemberTiers::ACTION, 'threshold_amount' => null, 'is_active' => true]);
        ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $signer->id]);

        $tiers = app(MemberTiers::class);
        $before = $tiers->rowOf((int) $this->customer->id)?->tier_id;
        $change = $tiers->requestChange($this->customer, MemberTier::query()->where('code', 'GOLD')->firstOrFail(), 'চেনা মুখ', $this->owner);
        app(ApprovalEngine::class)->reject(Approval::query()->findOrFail($change->approval_id), $signer, 'কেনা কম');

        $this->assertSame(TierChange::REJECTED, $change->fresh()->status);
        $this->assertSame($before, $tiers->rowOf((int) $this->customer->id)?->tier_id, '⛔ ফেরানো বদলও বসে গেল।');
    }

    public function test_with_signing_off_only_the_super_admin_sets_it_directly(): void
    {
        $tiers = app(MemberTiers::class);
        $gold = MemberTier::query()->where('code', 'GOLD')->firstOrFail();

        $staff = $this->aStaff(['pos.view', 'pos.membership.manage']);
        try {
            $tiers->requestChange($this->customer, $gold, 'চেষ্টা', $staff);
            $this->fail('⛔ সইয়ের ধারা বন্ধ থাকায় সাধারণ কর্মী সই ছাড়াই স্তর বসালেন।');
        } catch (ValidationException) {
            $this->assertNotSame($gold->id, $tiers->rowOf((int) $this->customer->id)?->tier_id, '⛔ ফেরানো চেষ্টাতেও স্তর বসল।');
        }

        $change = $tiers->requestChange($this->customer, $gold, 'মালিক নিজে', $this->owner);
        $this->assertSame(TierChange::APPLIED, $change->status);
        $this->assertSame('GOLD', $tiers->rowOf((int) $this->customer->id)?->tier?->code);

        // স্তর ফাঁকা পাঠালে আবার "নিজে থেকে"
        $back = $tiers->requestChange($this->customer, null, 'আবার নিয়মে', $this->owner);
        $this->assertSame(TierChange::APPLIED, $back->status);
        $this->assertSame(CustomerTier::AUTO, $tiers->rowOf((int) $this->customer->id)?->source);
    }

    public function test_the_page_opens_and_its_forms_work(): void
    {
        $this->get(route('pos.memberships'))->assertOk()->assertSee('data-tier-list', false)->assertSee('GOLD');

        $this->post(route('pos.memberships.tiers'), ['code' => 'DIAMOND', 'name_en' => 'Diamond', 'name_bn' => 'হীরা',
            'min_spend' => '900000', 'points_multiplier' => '4', 'discount_percent' => '5', 'colour' => '#3366ff', 'is_active' => '1'])
            ->assertRedirect(route('pos.memberships'));
        $this->assertTrue(MemberTier::query()->where('code', 'DIAMOND')->where('is_active', true)->exists());

        $this->post(route('pos.memberships.recalculate'))->assertRedirect(route('pos.memberships'));

        $this->post(route('pos.memberships.change'), ['customer' => $this->customer->code, 'tier_id' => '', 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $viewer = $this->aStaff(['pos.view']);
        $this->actingAs($viewer)->get(route('pos.memberships'))->assertOk()->assertDontSee('data-tier-change>', false);
        $this->actingAs($viewer)->post(route('pos.memberships.recalculate'))->assertForbidden();
    }

    private function expectsTheSecondAsk(callable $ask): void
    {
        try {
            $ask();
            $this->fail('⛔ একই ক্রেতার জন্য দ্বিতীয় অপেক্ষমাণ বদল খুলে গেল।');
        } catch (ValidationException) {
            $this->assertSame(1, TierChange::query()->where('customer_id', $this->customer->id)->where('status', TierChange::PENDING)->count());
        }
    }

    private function aBill(string $total): SalesInvoice
    {
        return SalesInvoice::query()->create(['document_no' => 'MT-'.uniqid(), 'customer_id' => $this->customer->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => $total, 'discount' => '0', 'tax' => '0', 'total' => $total, 'status' => DocumentStatus::CONFIRMED]);
    }

    /** @param list<string> $keys */
    private function aStaff(array $keys = ['pos.view']): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($user, $keys): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'tier-test-'.\Illuminate\Support\Str::random(5), 'guard_name' => 'web']);
            $role->givePermissionTo(array_map(fn (string $k) => \Spatie\Permission\Models\Permission::findOrCreate($k, 'web'), $keys));
            $user->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
