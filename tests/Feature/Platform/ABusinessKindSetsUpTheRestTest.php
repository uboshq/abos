<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Contracts\ChoosesShopKinds;
use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Module\ModuleRegistry;
use App\Core\Platform\BusinessKinds;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Core\Services\RoleTemplateRegistry;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Pos\Catalogue\KindCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ⭐ Picking a business kind sets the rest up (owner's order, 20 Dec 2026; list: config/business_kinds.php).
 *
 * ⛔ Guards: the list is whole (labels in both languages, real modules, settings, roles, permissions, counter kinds, "+" rows);
 *   opening a company sets modules, counter kinds, seats, roles and settings; preview() changes nothing and apply() changes
 *   exactly what it listed; seats never override the company's or the plan's own number; a role already there is not touched.
 */
final class ABusinessKindSetsUpTheRestTest extends TestCase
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

    public function test_the_list_is_whole(): void
    {
        $this->assertSame(['grocery', 'electronics', 'mobile', 'gadget_shop', 'service_centre', 'pharmacy', 'cosmetics', 'restaurant',
            'salon', 'wholesale', 'distributor', 'factory', 'ecommerce', 'crm_only', 'barber', 'beauty_parlour', 'spa', 'nail_studio', 'beauty_clinic', 'beauty_chain', 'full'],
            BusinessKinds::offered());
        // ⓘ each kind brings its own module (CO, 20 Dec 2026)
        foreach (['salon' => 'beauty', 'barber' => 'beauty', 'restaurant' => 'restaurant', 'ecommerce' => 'commerce', 'service_centre' => 'service'] as $kind => $code) {
            $this->assertContains($code, BusinessKinds::get($kind)['modules'], "⛔ {$kind} without {$code}");
        }
        $this->assertContains('crm', BusinessKinds::get('ecommerce')['modules']);

        $registry = app(ModuleRegistry::class);
        $codes = array_map(fn ($m) => $m->code, array_values($registry->all()));
        $permissions = [];
        foreach ($registry->all() as $module) {
            foreach ($module->permissions as $p) {
                $permissions[] = is_array($p) ? (string) ($p['key'] ?? '') : (string) $p;
            }
        }
        $settings = app(SettingsService::class)->definitions();
        $posKinds = array_merge(...array_map('array_keys', array_values(KindCatalogue::KINDS)));
        $templates = app(RoleTemplateRegistry::class)->all();

        foreach (BusinessKinds::keys() as $kind) {
            $spec = BusinessKinds::get($kind);
            foreach (['bn', 'en'] as $locale) {
                $this->assertNotSame('platform.types.'.$kind, __('platform.types.'.$kind, [], $locale), "⛔ {$kind}: no {$locale} label");
            }
            $this->assertContains($spec['family'], ['shop', 'depot', null], "⛔ {$kind}: family");
            foreach ($spec['modules'] ?? [] as $code) {
                $this->assertContains($code, $codes, "⛔ {$kind}: no module {$code}");
            }
            foreach ($spec['pos'] ?? [] as $key) {
                $this->assertContains($key, $posKinds, "⛔ {$kind}: no counter kind {$key}");
            }
            foreach (array_keys($spec['settings']) as $key) {
                $this->assertArrayHasKey($key, $settings, "⛔ {$kind}: setting {$key} is not declared in a module.php");
            }
            foreach ($spec['plus'] as $row) {
                $this->assertArrayHasKey($row, config('create_menu.rows'), "⛔ {$kind}: no + row {$row}");
            }
            foreach ($spec['roles'] as $role) {
                $this->assertTrue(isset($templates[$role]) || BusinessKinds::madeRole($role) !== [], "⛔ {$kind}: role {$role} has no permissions");
                foreach (['bn', 'en'] as $locale) {
                    $this->assertNotSame('core.role.'.$role, __('core.role.'.$role, [], $locale), "⛔ role {$role}: no {$locale} label");
                }
            }
        }
        foreach ((array) config('business_kinds.made_roles') as $role => $keys) {
            foreach ($keys as $key) {
                $this->assertContains($key, $permissions, "⛔ role {$role}: permission {$key} is not declared");
            }
        }
    }

    public function test_opening_a_mobile_shop_sets_modules_counter_kind_seats_roles_and_settings(): void
    {
        $company = $this->open('Bismillah Mobile', 'mobile');

        $this->assertSame('mobile', $company->business_type);
        $this->assertTrue($this->setting($company, 'pos.enabled'));
        $this->assertFalse($this->setting($company, 'hr.enabled'), 'a shop starts without HR');
        $this->assertSame(['mobile_phone'], app(ChoosesShopKinds::class)->on($company), 'the counter asks for the IMEI');
        $this->assertFalse($this->setting($company, 'inventory.lots_always'), 'a shop picks lots per product');
        foreach (['Manager', 'Counter', 'Warehouse', 'Accountant'] as $role) {
            $this->assertTrue(Role::query()->where('company_id', $company->id)->where('name', $role)->exists(), "⛔ no {$role}");
        }
        // ⓘ the plan names its seats - the kind's default does not override it
        $this->assertNull($company->max_users);
        $this->assertTrue(PlatformEvent::query()->where('company_id', $company->id)->where('action', 'business_kind')->where('field', 'pos_kinds')->exists());
    }

    public function test_the_preview_changes_nothing_and_apply_changes_what_it_listed(): void
    {
        $company = $this->open('Karim Store', 'grocery');
        $events = PlatformEvent::query()->count();

        $plan = app(SetsUpABusinessKind::class)->preview($company, 'distributor');

        $this->assertSame('grocery', $plan['from']);
        $this->assertSame('depot', $plan['family']);
        $this->assertContains('pos', $plan['modules_off']);
        $this->assertContains('hr', $plan['modules_on']);
        $this->assertSame(['from' => false, 'to' => true], $plan['settings']['inventory.lots_always']);
        $this->assertContains('Delivery', $plan['roles']);
        // ⓘ every company starts with the module templates' roles (CompanyProvisioner::grantAccess → PermissionSyncer::sync), Field
        //   Sales among them - so the preview lists exactly the distributor's roles the company still lacks, and only those (km1, 20 Dec)
        $have = Role::query()->where('company_id', $company->id)->pluck('name')->map(fn ($n): string => (string) $n)->all();
        $this->assertContains('Field Sales', $have, 'a new company starts without the template roles');
        $this->assertNotContains('Field Sales', $plan['roles'], '⛔ the preview offers a role the company has already');
        $this->assertSame(array_values(array_diff(BusinessKinds::get('distributor')['roles'], $have)), $plan['roles']);
        $this->assertNotContains('Manager', $plan['roles'], 'the company has a Manager already');
        $this->assertSame($events, PlatformEvent::query()->count(), '⛔ the preview wrote to the log');
        $this->assertTrue($this->setting($company->fresh(), 'pos.enabled'), '⛔ the preview switched a module');
        $this->assertSame('grocery', $company->fresh()->business_type);

        app(SetsUpABusinessKind::class)->apply($company->fresh(), 'distributor', $this->owner);

        $company = $company->fresh();
        $this->assertSame('distributor', $company->business_type);
        $this->assertFalse($this->setting($company, 'pos.enabled'));
        $this->assertTrue($this->setting($company, 'hr.enabled'));
        $this->assertTrue($this->setting($company, 'inventory.lots_always'));
        $delivery = Role::query()->where('company_id', $company->id)->where('name', 'Delivery')->firstOrFail();
        $this->assertTrue($delivery->hasPermissionTo('sales.delivery.view'));

        $again = app(SetsUpABusinessKind::class)->preview($company, 'distributor');
        $this->assertSame([[], [], [], []], [$again['modules_on'], $again['modules_off'], $again['roles'], $again['settings']], 'apply did not do all it listed');
    }

    public function test_seats_come_from_the_kind_only_when_nothing_else_names_them(): void
    {
        // ⓘ the platform's form always names a plan (and every plan its seats); a company with no plan takes the kind's number
        $company = app(CompanyProvisioner::class)->create(['code' => 'SPICE', 'name_en' => 'Spice Garden'],
            ['code' => 'SPICEHQ', 'name_en' => 'Main', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $plan = app(SetsUpABusinessKind::class)->apply($company, 'restaurant', $this->owner);
        $this->assertSame(['now' => null, 'to' => 8, 'source' => 'kind'], $plan['seats']);
        $company = $company->fresh();
        $this->assertSame(8, (int) $company->max_users, 'a restaurant starts with 8 users');
        $this->assertTrue(Role::query()->where('company_id', $company->id)->where('name', 'Waiter')->exists());

        $company->forceFill(['max_users' => 3])->save();
        app(SetsUpABusinessKind::class)->apply($company->fresh(), 'distributor', $this->owner);
        $this->assertSame(3, (int) $company->fresh()->max_users, '⛔ the kind overrode the number the platform set');
    }

    /**
     * ⛔ রেস্টুরেন্টের বিল যায় POS কাউন্টারে — কাউন্টার Sales-এর; Sales বন্ধ হলে বিল "কাউন্টারে অপেক্ষায়" থাকত অথচ কাউন্টার 404
     * (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)। Sales চালু, কেবল তার মেনু লুকানো।
     */
    public function test_a_restaurant_keeps_the_counter_its_table_bills_go_to(): void
    {
        $company = $this->open('Spice Garden', 'restaurant');

        $this->assertTrue($this->setting($company, 'sales.enabled'), 'a table bill would wait for a counter that does not open');
        $this->assertTrue($this->setting($company, 'pos.enabled'));
        $this->assertTrue($this->setting($company, 'restaurant.enabled'));
        $this->assertTrue($this->setting($company, 'sales.menu_hidden'), 'the Sales menus stay out of a restaurant\'s way');
    }

    /** ⭐ শুধু CRM (২৯ ডিসেম্বর ২০২৬) — CRM খোলে, বিক্রি-মজুদ-কাউন্টার বন্ধ; লাইসেন্সের একই সংস্করণের বাইরে কিছু চালু হয় না */
    public function test_a_crm_only_company_gets_the_crm_and_none_of_the_trade(): void
    {
        $company = $this->open('Lead House', 'crm_only');

        foreach (['crm', 'customer'] as $on) {
            $this->assertTrue($this->setting($company, $on.'.enabled'), "⛔ {$on} is off");
        }
        foreach (['sales', 'pos', 'inventory', 'purchase', 'commerce'] as $off) {
            $this->assertFalse($this->setting($company, $off.'.enabled'), "⛔ {$off} is on in a CRM-only company");
        }
        $this->assertSame([], array_diff(BusinessKinds::get('crm_only')['modules'], config('abos.licence.editions.crm')), 'the kind and the licence edition disagree');
    }

    public function test_full_access_switches_every_module_on(): void
    {
        $company = $this->open('Bismillah Pharmacy', 'pharmacy');
        $this->assertFalse($this->setting($company, 'hr.enabled'));

        app(SetsUpABusinessKind::class)->apply($company->fresh(), 'full', $this->owner);

        $this->assertTrue($this->setting($company, 'hr.enabled'));
        $this->assertTrue($this->setting($company, 'pos.enabled'));
        $this->assertSame([], app(SetsUpABusinessKind::class)->preview($company->fresh(), 'full')['modules_on']);
    }

    public function test_the_company_page_shows_the_kind_and_a_change_is_seen_before_it_is_set(): void
    {
        $company = $this->open('Karim Store', 'grocery');

        $this->get(route('platform.company.show', $company))->assertOk()->assertSee('data-platform-kind', false)
            ->assertSee(__('platform.types.grocery'))->assertSee(route('platform.company.kind', $company), false);
        $this->get(route('platform.company.edit', $company))->assertOk()->assertDontSee('name="business_type"', false)
            ->assertSee('data-platform-edit-kind', false);

        $page = $this->get(route('platform.company.kind', [$company, 'kind' => 'distributor']))->assertOk()
            ->assertSee('data-platform-kind-preview', false)->assertSee('data-kind-modules-off', false)->assertSee('data-platform-kind-apply', false);
        $this->assertSame('distributor', $page->viewData('kind'));
        $this->assertSame('grocery', $company->fresh()->business_type, '⛔ the preview page changed the kind');
        $this->assertTrue($this->setting($company, 'pos.enabled'), '⛔ the preview page switched a module');

        $this->put(route('platform.company.kind.update', $company), ['kind' => 'distributor'])
            ->assertRedirect(route('platform.company.show', $company))->assertSessionHas('saved');
        $this->assertSame('distributor', $company->fresh()->business_type);
        $this->assertFalse($this->setting($company, 'pos.enabled'));

        $this->get(route('platform.company.kind', [$company, 'kind' => 'distributor']))->assertOk()->assertSee('data-platform-kind-nothing', false)
            ->assertDontSee('data-platform-kind-apply', false);
        $this->put(route('platform.company.kind.update', $company), ['kind' => 'no_such_kind'])->assertSessionHasErrors('kind');
    }

    public function test_a_viewer_sees_the_preview_but_cannot_set_the_kind(): void
    {
        $company = $this->open('Gadget Point', 'gadget_shop');
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->companies()->attach((int) $this->owner->current_company_id, ['is_active' => true]);
        $viewer->forceFill(['current_company_id' => $this->owner->current_company_id, 'platform_role' => PlatformRole::VIEWER])->save();

        $this->actingAs($viewer)->get(route('platform.company.kind', [$company, 'kind' => 'restaurant']))->assertOk()
            ->assertDontSee('data-platform-kind-apply', false);
        $this->actingAs($viewer)->put(route('platform.company.kind.update', $company), ['kind' => 'restaurant'])->assertForbidden();
        $this->assertSame('gadget_shop', $company->fresh()->business_type);
    }

    private function open(string $name, string $type): Company
    {
        $this->actingAs($this->owner)->post(route('platform.company.store'), [
            'business_name' => $name, 'business_type' => $type, 'plan_id' => PlatformPlan::query()->value('id'), 'start' => 'trial',
            'admin_name' => 'Admin', 'email' => strtolower(str_replace(' ', '', $name)).'@shop.test',
        ])->assertSessionHasNoErrors();

        return Company::query()->where('name_en', $name)->firstOrFail();
    }

    private function setting(Company $company, string $key): bool
    {
        return (bool) CompanyContext::forCompany((int) $company->id, fn () => app(SettingsService::class)->get($key, true));
    }
}
