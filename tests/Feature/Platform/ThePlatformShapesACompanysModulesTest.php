<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SystemAdmin\Support\PlatformModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্ল্যাটফর্ম › কোম্পানি › মডিউল ও মেনু, আর ব্যবসার ধরনের সাজ — পরিকল্পনা ১৩ ডিসেম্বর ২০২৬, ধাপ ক।
 *
 * ⛔ পাহারা: দোকান খুললে HR বন্ধ, POS চালু; ডিস্ট্রিবিউটরে উল্টো; তালাবন্ধ (হিসাব) কখনো বন্ধ নয়; একটা কোম্পানির বদল অন্যটায় যায় না;
 *   শুধু-দেখা কর্মী বদলাতে পারেন না; প্রতিটা বদল খাতায়।
 */
final class ThePlatformShapesACompanysModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['abos.platform.enabled' => true]);

        $vendor = app(CompanyProvisioner::class)->create(['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $vendor->forceFill(['platform_status' => 'vendor'])->save();

        $this->owner = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($vendor, $this->owner);
        $this->owner->forceFill(['current_company_id' => $vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();
    }

    private function open(string $name, string $type): Company
    {
        $this->actingAs($this->owner)->post(route('platform.company.store'), [
            'business_name' => $name, 'business_type' => $type, 'plan_id' => PlatformPlan::query()->value('id'), 'start' => 'trial',
            'admin_name' => 'Admin', 'email' => strtolower(str_replace(' ', '', $name)).'@shop.test',
        ])->assertSessionHasNoErrors();

        return Company::query()->where('name_en', $name)->firstOrFail();
    }

    private function on(Company $company, string $key): bool
    {
        return (bool) CompanyContext::forCompany((int) $company->id, fn () => app(SettingsService::class)->get($key, true));
    }

    public function test_a_shop_opens_with_pos_on_and_hr_off_and_a_distributor_the_other_way(): void
    {
        $shop = $this->open('Gadget Point', 'gadget_shop');
        $this->assertTrue($this->on($shop, 'pos.enabled'));
        $this->assertFalse($this->on($shop, 'hr.enabled'), 'দোকানে HR শুরুতে বন্ধ থাকার কথা।');
        $this->assertTrue(PlatformEvent::query()->where('company_id', $shop->id)->where('action', 'preset')->where('field', 'hr.enabled')->exists());

        $dist = $this->open('Rahman Distribution', 'distributor');
        $this->assertFalse($this->on($dist, 'pos.enabled'));
        $this->assertTrue($this->on($dist, 'hr.enabled'));
        $this->assertTrue($this->on($shop, 'pos.enabled'), '⛔ এক কোম্পানির সাজ অন্যটায় গেল।');
    }

    public function test_other_keeps_everything_on(): void
    {
        $company = $this->open('Misc Trading', 'other');
        $this->assertTrue($this->on($company, 'hr.enabled'));
        $this->assertFalse(PlatformEvent::query()->where('company_id', $company->id)->where('action', 'preset')->exists());
    }

    public function test_the_tree_page_shows_and_saves_only_what_changed_and_locked_stays_on(): void
    {
        $company = $this->open('Gadget Point', 'gadget_shop');

        $this->get(route('platform.company.modules', $company))->assertOk()->assertSee('data-platform-modules', false)->assertSee('data-module="accounts"', false);
        $this->get(route('platform.company.show', $company))->assertSee('data-platform-modules-link', false);

        $tree = app(PlatformModules::class)->tree($company);
        $on = [];
        foreach ($tree as $m) {
            if ($m['on'] && ! $m['locked'] && $m['code'] !== 'promotion') {
                $on[] = $m['key'];
            }
            foreach ($m['groups'] as $g) {
                if ($g['on']) {
                    $on[] = $g['key'];
                }
                foreach ($g['items'] as $i) {
                    if ($i['on']) {
                        $on[] = $i['key'];
                    }
                }
            }
        }
        $on[] = 'hr.enabled';

        $before = PlatformEvent::query()->where('action', 'module')->count();
        $this->put(route('platform.company.modules.update', $company), ['on' => $on])->assertSessionHasNoErrors()->assertSessionHas('saved');

        $this->assertFalse($this->on($company, 'promotion.enabled'));
        $this->assertTrue($this->on($company, 'hr.enabled'));
        $this->assertTrue($this->on($company, 'accounts.enabled'), '⛔ তালাবন্ধ হিসাব মডিউল বন্ধ হয়ে গেল।');
        $this->assertSame(2, PlatformEvent::query()->where('action', 'module')->count() - $before, 'কেবল বদলানো দুইটা চাবি খাতায় আসার কথা।');
    }

    public function test_a_viewer_sees_but_cannot_change(): void
    {
        $company = $this->open('Gadget Point', 'gadget_shop');
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->companies()->attach((int) $this->owner->current_company_id, ['is_active' => true]);
        $viewer->forceFill(['current_company_id' => $this->owner->current_company_id, 'platform_role' => PlatformRole::VIEWER])->save();

        $this->actingAs($viewer)->get(route('platform.company.modules', $company))->assertOk();
        $this->actingAs($viewer)->put(route('platform.company.modules.update', $company), ['on' => []])->assertForbidden();
        $this->assertTrue($this->on($company, 'pos.enabled'));
    }
}
