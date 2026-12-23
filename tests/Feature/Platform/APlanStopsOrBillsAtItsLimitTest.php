<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Billing\PlatformBilling;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\PlatformLimits;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\SystemAdmin\Services\BranchDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সীমায় পৌঁছালে — প্ল্যান বলে থামবে না বিলে যাবে; ৮০%-এ একবার জানান; কোম্পানিরও সীমা; "আমার প্যাকেজ" (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬)।
 *
 * দাবি:
 *  - শুরুর নিয়ম: মাসে ৩,০০০ বা কম → block, বেশি → charge (মাইগ্রেশন);
 *  - block-এ পরেরটা থামে বাংলায় "আপনার প্যাকেজে…"; charge-এ চলে, বাড়তিটা বিলের আগাম হিসাবে ওঠে;
 *  - প্ল্যাটফর্মের কর্মী সীমার বাইরে;
 *  - ৮০% পেরোলে প্ল্যাটফর্মের খাতায় একবার আর মালিকের ঘণ্টায় একবার; নিচে নেমে আবার পেরোলে আবার;
 *  - কোম্পানির সীমা: গ্রাহক নিজে খোলা কোম্পানি মূলের প্যাকেজে গোনা; সীমা পূর্ণ হলে block-এ থামে;
 *  - "আমার প্যাকেজ": প্ল্যান, পরের বিল, তিন সীমা; "প্যাকেজ বাড়ান" প্ল্যাটফর্মের খাতায় লেখে।
 */
final class APlanStopsOrBillsAtItsLimitTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['abos.platform.enabled' => true]);

        $this->company = app(CompanyProvisioner::class)->create(['code' => 'SHOP', 'name_en' => 'Corner Shop'],
            ['code' => 'SHOPHQ', 'name_en' => 'Main', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $this->company->forceFill(['platform_status' => 'active', 'platform_plan_id' => $this->plan('start')->id])->save();
        $this->owner = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->company, $this->owner);
        $this->owner->forceFill(['current_company_id' => $this->company->id])->save();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    private function plan(string $code): PlatformPlan
    {
        return PlatformPlan::query()->where('code', $code)->firstOrFail();
    }

    private function member(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);

        return $user;
    }

    public function test_cheap_plans_stop_and_dear_plans_bill(): void
    {
        $this->assertSame('block', $this->plan('start')->limit_mode, 'শুরু ৳১,৫০০ — থামার কথা।');
        $this->assertSame('charge', $this->plan('small')->limit_mode, 'ছোট ব্যবসা ৳১০,০০০ — বিলে যাওয়ার কথা।');
    }

    public function test_block_stops_the_next_branch_and_charge_lets_it_in_and_bills_it(): void
    {
        try {
            app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'B2', 'name_en' => 'Second']);
            $this->fail('⛔ block প্ল্যানে সীমার পরের শাখা খুলে গেল।');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('আপনার প্যাকেজে 1টা শাখা — প্যাকেজ বাড়াতে যোগাযোগ করুন', $e->errors()['code'][0]);
        }

        $small = $this->plan('small');
        $small->forceFill(['extra_branch_price' => '500.00'])->save();
        $this->company->forceFill(['platform_plan_id' => $small->id, 'max_branches' => 1])->save();

        app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'B2', 'name_en' => 'Second']);
        $this->assertSame(2, app(PlatformLimits::class)->of($this->company->fresh(), 'branches')['used']);
    }

    public function test_charge_bills_what_is_over_the_plan(): void
    {
        $small = $this->plan('small');
        $small->forceFill(['extra_branch_price' => '500.00', 'max_branches' => 1])->save();
        $this->company->forceFill(['platform_plan_id' => $small->id])->save();
        app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'B2', 'name_en' => 'Second']);

        $bill = app(PlatformBilling::class)->preview($this->company->fresh()->load('platformPlan'), today());
        $this->assertContains('500.00', array_column($bill['lines'], 'amount'), '⛔ charge-এ বাড়তি শাখা বিলে ওঠেনি।');
    }

    public function test_platform_staff_are_not_stopped(): void
    {
        $staff = User::factory()->create(['is_active' => true]);
        $staff->forceFill(['platform_role' => PlatformRole::ADMIN])->save();

        app(PlatformLimits::class)->assertRoom($this->company->fresh(), 'branches', 'code', 1, $staff);
        $this->expectException(ValidationException::class);
        app(PlatformLimits::class)->assertRoom($this->company->fresh(), 'branches', 'code', 1, $this->owner);
    }

    public function test_crossing_eighty_percent_tells_the_platform_and_the_owner_once_per_crossing(): void
    {
        $limits = app(PlatformLimits::class);
        $this->company->forceFill(['max_users' => 5, 'max_branches' => 10])->save();
        // ⓘ মালিক নিজে একজন — আরো তিনজন = ৪/৫ = ৮০%
        $this->member();
        $this->member();
        $limits->noticeIfNear($this->company->fresh());
        $this->assertSame(0, PlatformEvent::query()->where('action', 'limit_near')->count(), '৩/৫ — জানানোর সময় নয়।');

        $third = $this->member();
        $limits->noticeIfNear($this->company->fresh());
        $limits->noticeIfNear($this->company->fresh());
        $this->assertSame(1, PlatformEvent::query()->where('action', 'limit_near')->where('field', 'users')->count(), '⛔ একই পেরোনোয় দুইবার জানান।');
        $this->assertSame(1, CompanyContext::forCompany($this->company->id, fn (): int => Notification::query()
            ->where('user_id', $this->owner->id)->where('type', 'platform.limit_near')->count()), '⛔ মালিক ঘণ্টায় জানলেন না।');

        $third->forceFill(['is_active' => false])->save();
        $limits->noticeIfNear($this->company->fresh());
        $third->forceFill(['is_active' => true])->save();
        $limits->noticeIfNear($this->company->fresh());
        $this->assertSame(2, PlatformEvent::query()->where('action', 'limit_near')->where('field', 'users')->count(), '⛔ নিচে নেমে আবার পেরোলে আবার জানানোর কথা।');
    }

    public function test_a_company_the_customer_opens_counts_on_the_first_companys_package(): void
    {
        $start = $this->plan('start');
        $start->forceFill(['max_companies' => 1])->save();

        $form = [
            'name_en' => 'Second Shop', 'code' => 'SHOP2', 'branch_name_en' => 'Main', 'branch_code' => 'SH2HQ',
            'year_name' => 'FY', 'year_starts_on' => now()->startOfYear()->toDateString(), 'year_ends_on' => now()->endOfYear()->toDateString(),
        ];
        $this->actingAs($this->owner)->post(route('system_admin.company.store'), $form)->assertSessionHasErrors('name_en');
        $this->assertNull(Company::query()->where('code', 'SHOP2')->first(), '⛔ block-এ সীমার পরের কোম্পানি খুলে গেল।');

        $start->forceFill(['max_companies' => 2])->save();
        $this->actingAs($this->owner)->post(route('system_admin.company.store'), $form)->assertSessionHasNoErrors();
        $second = Company::query()->where('code', 'SHOP2')->firstOrFail();
        $this->assertSame($this->company->id, (int) $second->platform_parent_id, '⛔ নতুন কোম্পানি মূলের প্যাকেজে বসেনি।');
        $this->assertSame(['used' => 2, 'max' => 2], app(PlatformLimits::class)->of($second, 'companies'), 'গোনা মূলের প্যাকেজে।');
        $this->assertTrue(PlatformEvent::query()->where('company_id', $this->company->id)->where('action', 'company_opened')->exists(),
            '⛔ গ্রাহকের কোম্পানি খোলা প্ল্যাটফর্মের খাতায় নেই।');
    }

    /**
     * ⭐ গ্রাহকের নিজের কোম্পানি খোলার দরজা — শর্ত কড়া (CO, ২৩ ডিসেম্বর ২০২৬): charge-এ সীমা পেরিয়েও খোলে, সাধারণ সদস্য পারেন না,
     *   আর প্ল্যাটফর্ম বন্ধে আগের নিয়ম (গোটা ব্যবস্থার মালিক ছাড়া ৪০৩)।
     */
    public function test_only_the_customers_own_super_admin_opens_a_company_and_charge_lets_it_pass_the_limit(): void
    {
        // ⓘ আরেকটা কোম্পানি ডাটাবেসে — তাই গ্রাহক "গোটা ব্যবস্থার মালিক" নন, দরজা কেবল প্যাকেজের পথে খোলে
        $other = app(CompanyProvisioner::class)->create(['code' => 'OTHR', 'name_en' => 'Other Customer'],
            ['code' => 'OTHRHQ', 'name_en' => 'Main', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $other->forceFill(['platform_status' => 'active', 'platform_plan_id' => $this->plan('start')->id])->save();

        $start = $this->plan('start');
        $start->forceFill(['max_companies' => 1, 'limit_mode' => 'charge'])->save();
        $form = fn (string $code): array => [
            'name_en' => 'Shop '.$code, 'code' => $code, 'branch_name_en' => 'Main', 'branch_code' => $code.'HQ',
            'year_name' => 'FY', 'year_starts_on' => now()->startOfYear()->toDateString(), 'year_ends_on' => now()->endOfYear()->toDateString(),
        ];

        // ⛔ সাধারণ সদস্য — super_admin নন
        $this->actingAs($this->member())->post(route('system_admin.company.store'), $form('MEMB'))->assertForbidden();
        $this->assertNull(Company::query()->where('code', 'MEMB')->first());

        // ⭐ charge — সীমা পেরিয়েও খোলে, মূলের প্যাকেজে
        $this->actingAs($this->owner)->post(route('system_admin.company.store'), $form('CHRG'))->assertSessionHasNoErrors();
        $opened = Company::query()->where('code', 'CHRG')->firstOrFail();
        $this->assertSame($this->company->id, (int) $opened->platform_parent_id, '⛔ অন্য গ্রাহকের প্যাকেজে বসল।');
        $this->assertSame(['used' => 2, 'max' => 1], app(PlatformLimits::class)->of($this->company->fresh(), 'companies'));
        $this->assertSame(1, app(PlatformLimits::class)->of($other->fresh(), 'companies')['used'], '⛔ অন্য গ্রাহকের গোনায় উঠল।');

        // ⛔ প্ল্যাটফর্ম বন্ধ — আগের নিয়ম: গোটা ব্যবস্থার মালিক নন, তাই ৪০৩
        config(['abos.platform.enabled' => false]);
        $this->actingAs($this->owner)->post(route('system_admin.company.store'), $form('OFFP'))->assertForbidden();
        $this->assertNull(Company::query()->where('code', 'OFFP')->first());
    }

    public function test_my_package_shows_the_plan_the_next_bill_and_the_three_limits_and_asks_to_raise(): void
    {
        $html = (string) $this->actingAs($this->owner)->get(route('system_admin.package'))->assertOk()->getContent();

        foreach (['data-package-plan', 'data-package-next-bill', 'data-usage="users"', 'data-usage="branches"', 'data-usage="companies"', 'data-raise-package'] as $part) {
            $this->assertStringContainsString($part, $html, "⛔ আমার প্যাকেজে {$part} নেই।");
        }
        $this->assertStringContainsString('শুরু', $html);
        if (! class_exists('App\\Core\\Platform\\StorageUsage')) {
            $this->assertStringNotContainsString('data-usage="storage"', $html, 'জায়গার হিসাব না থাকলে সারিও নেই।');
        }

        $this->from(route('system_admin.package'))->post(route('platform.subscription.raise.store'))->assertRedirect(route('system_admin.package'));
        $this->assertTrue(PlatformEvent::query()->where('company_id', $this->company->id)->where('action', 'package_raise')->exists(), '⛔ প্যাকেজ বাড়ানোর অনুরোধ খাতায় নেই।');

        config(['abos.platform.enabled' => false]);
        $this->get(route('system_admin.package'))->assertNotFound();
    }

    public function test_the_platform_company_page_meters_the_limits_and_lists_plan_changes(): void
    {
        $vendor = app(CompanyProvisioner::class)->create(['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $vendor->forceFill(['platform_status' => 'vendor'])->save();
        $staff = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($vendor, $staff);
        $staff->forceFill(['current_company_id' => $vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();

        PlatformEvent::write($staff, $this->company->id, 'plan', 'platform_plan_id', (string) $this->plan('start')->id, (string) $this->plan('small')->id);

        $html = (string) $this->actingAs($staff)->get(route('platform.company.show', $this->company))->assertOk()->getContent();
        $this->assertStringContainsString('data-usage-meters', $html);
        $this->assertStringContainsString('data-usage="companies"', $html);
        $this->assertStringContainsString('data-plan-history', $html);
        $this->assertStringContainsString('ছোট ব্যবসা', $html, '⛔ প্ল্যান বদলের ইতিহাসে নতুন প্ল্যানের নাম নেই।');
    }
}
