<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\PlatformLimits;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Models\Company;
use App\Models\User;
use App\Modules\SystemAdmin\Services\BranchDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ প্ল্যানের সীমা — পরিকল্পনা ১৩ ডিসেম্বর ২০২৬, ধাপ ক: "শুরু" প্ল্যানে ৩ জন, ১ শাখা; ৮০%-এ জানান, ১০০%-এ বাংলায় থামা।
 *
 * ⛔ পাহারা: সীমা পেরোলে শাখা খোলে না; কোম্পানির নিজের সীমা প্ল্যানেরটা ছাপিয়ে যায় (খাতায় লেখা); প্ল্যাটফর্ম বন্ধ ইনস্টলে (Adi) কোনো সীমা নেই;
 *   প্ল্যাটফর্মের কর্মী গোনায় আসেন না।
 */
final class APlanStopsTheNextPersonAndBranchTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        config(['abos.platform.enabled' => true]);

        $this->company = app(CompanyProvisioner::class)->create(['code' => 'SHOP', 'name_en' => 'Corner Shop'],
            ['code' => 'SHOPHQ', 'name_en' => 'Main', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $this->company->forceFill(['platform_status' => 'trial', 'platform_plan_id' => PlatformPlan::query()->where('code', 'start')->value('id')])->save();
    }

    private function member(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);

        return $user;
    }

    public function test_the_second_branch_on_the_start_plan_is_refused_in_bengali(): void
    {
        try {
            app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'B2', 'name_en' => 'Second']);
            $this->fail('⛔ "শুরু" প্ল্যানে দ্বিতীয় শাখা খুলে গেল।');
        } catch (ValidationException $e) {
            // ⓘ মালিকের কথায় (২০ ডিসেম্বর ২০২৬): "আপনার প্যাকেজে N টা — প্যাকেজ বাড়াতে যোগাযোগ করুন"
            $this->assertStringContainsString('আপনার প্যাকেজে 1টা শাখা', $e->errors()['code'][0]);
        }

        $this->company->forceFill(['max_branches' => 2])->save();
        app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'B2', 'name_en' => 'Second']);
        $this->assertSame(2, app(PlatformLimits::class)->of($this->company->fresh(), 'branches')['used']);
    }

    public function test_people_count_up_to_the_plan_and_platform_staff_are_not_counted(): void
    {
        $limits = app(PlatformLimits::class);
        $this->member();
        $this->member();
        $staff = $this->member();
        $staff->forceFill(['platform_role' => PlatformRole::SUPPORT])->save();

        $this->assertSame(['used' => 2, 'max' => 3], $limits->of($this->company->fresh(), 'users'));
        $near = $limits->near($this->company->fresh());
        $this->assertArrayNotHasKey('users', $near, '২/৩ = ৬৭% — জানানোর সময় নয়');
        $this->assertArrayHasKey('branches', $near, 'শাখা ১/১ — জানানোর কথা');
        $limits->assertRoom($this->company->fresh(), 'users', 'companies');

        $this->member();
        $this->assertArrayHasKey('users', $limits->near($this->company->fresh()));
        $this->expectException(ValidationException::class);
        $limits->assertRoom($this->company->fresh(), 'users', 'companies');
    }

    public function test_with_the_platform_off_nothing_is_limited(): void
    {
        config(['abos.platform.enabled' => false]);

        app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'B2', 'name_en' => 'Second']);
        app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'B3', 'name_en' => 'Third']);
        $this->assertSame([], app(PlatformLimits::class)->near($this->company->fresh()));
    }

    public function test_the_platform_raises_a_companys_own_limit_and_it_is_written_down(): void
    {
        $owner = $this->platformOwner();

        $this->actingAs($owner)->put(route('platform.company.limits', $this->company), ['max_users' => 6, 'max_branches' => ''])->assertSessionHasNoErrors();

        $this->assertSame(6, (int) $this->company->fresh()->max_users);
        $this->assertSame(['used' => 0, 'max' => 6], app(PlatformLimits::class)->of($this->company->fresh(), 'users'));
        $this->assertTrue(PlatformEvent::query()->where('company_id', $this->company->id)->where('action', 'limit')->where('field', 'max_users')->where('after', '6')->exists());
    }

    /** ⭐ মালিক, ১৪ ডিসেম্বর ২০২৬: "৫০০ টাকা ডিসকাউন্ট দিয়ে ১০০০ টাকা করে দিছি" — কোম্পানির নিজের দাম, কারণসহ খাতায়; খালি করলে আবার প্ল্যানের দাম */
    public function test_a_company_may_pay_its_own_discounted_price_and_it_is_written_down(): void
    {
        $owner = $this->platformOwner();

        $this->actingAs($owner)->put(route('platform.company.price', $this->company), ['monthly_price' => '1000', 'price_note' => 'উদ্বোধনী ছাড় ৳৫০০'])->assertSessionHasNoErrors();

        $fresh = $this->company->fresh();
        $this->assertSame('1000.00', (string) $fresh->monthly_price);
        $this->assertSame('উদ্বোধনী ছাড় ৳৫০০', $fresh->price_note);
        $this->assertTrue(PlatformEvent::query()->where('company_id', $this->company->id)->where('action', 'price')->where('after', '1000.00')->where('reason', 'উদ্বোধনী ছাড় ৳৫০০')->exists());
        $this->actingAs($owner)->get(route('platform.company.show', $this->company))->assertOk()->assertSee('data-platform-own-price', false)->assertSee('উদ্বোধনী ছাড় ৳৫০০');

        $this->actingAs($owner)->put(route('platform.company.price', $this->company), ['monthly_price' => '', 'price_note' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->company->fresh()->monthly_price);
        $this->actingAs($owner)->put(route('platform.company.price', $this->company), ['monthly_price' => '-5'])->assertSessionHasErrors('monthly_price');
    }

    public function test_the_companys_admin_sees_their_own_subscription_and_a_member_does_not(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->company, $admin);
        $admin->forceFill(['current_company_id' => $this->company->id])->save();

        $this->actingAs($admin)->get(route('platform.subscription'))->assertOk()
            ->assertSee('data-subscription', false)->assertSee('data-limit-near="branches"', false)->assertSee('শুরু');

        $member = $this->member();
        $member->forceFill(['current_company_id' => $this->company->id])->save();
        $this->actingAs($member)->get(route('platform.subscription'))->assertForbidden();

        config(['abos.platform.enabled' => false]);
        $this->actingAs($admin)->get('/subscription')->assertNotFound();
    }

    public function test_a_raise_request_waits_once_and_the_platform_closes_it_without_opening_a_company(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->company, $admin);
        $admin->forceFill(['current_company_id' => $this->company->id])->save();

        $this->actingAs($admin)->post(route('platform.subscription.raise.store'), ['note' => 'আরো ৩ জন লাগবে'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('platform.subscription.raise.store'), ['note' => 'আবার'])->assertSessionHasNoErrors();
        $this->assertSame(1, PlatformRequest::query()->where('source', 'raise')->count(), 'একটা খোলা অনুরোধই থাকার কথা।');
        $this->get(route('platform.subscription'))->assertSee('আরো ৩ জন লাগবে');

        $owner = $this->platformOwner();
        $raise = PlatformRequest::query()->where('source', 'raise')->firstOrFail();

        $this->actingAs($owner)->get(route('platform.index'))->assertSee('data-raise-request', false);
        $companies = Company::query()->count();
        $this->post(route('platform.request.approve', $raise), ['start' => 'active'])->assertStatus(409);
        $this->assertSame($companies, Company::query()->count(), '⛔ সীমার অনুরোধে নতুন কোম্পানি খুলে গেল।');

        $this->post(route('platform.request.reject', $raise), ['note' => '৬ জন করা হলো'])->assertSessionHasNoErrors();
        $this->assertSame('done', $raise->fresh()->status);
    }

    /** ⓘ প্ল্যাটফর্মের কর্মী সবসময় প্ল্যাটফর্মের নিজের (vendor) কোম্পানির সদস্য — `platform:staff` ও কর্মী যোগের মতোই */
    private function platformOwner(): User
    {
        $vendor = app(CompanyProvisioner::class)->create(['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $vendor->forceFill(['platform_status' => 'vendor'])->save();

        $owner = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($vendor, $owner);
        $owner->forceFill(['current_company_id' => $vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();

        return $owner;
    }
}
