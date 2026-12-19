<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Platform\BusinessKinds;
use App\Core\Support\CompanyContext;
use App\Core\Support\CreateMenu;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ A company may have several business kinds (owner, 20 Dec 2026: a mobile shop that is also a gadget shop) - one plan, the union.
 *
 * ⛔ Guards: modules, counter kinds, roles and "+" items are the union; seats the largest; a depot among them makes the family
 *   depot; a screen switch is on if any kind turns it on; full access swallows the rest; an unknown kind is refused; a company
 *   from before (only business_type) reads as a list of one; the preview page takes several kinds and changes nothing; apply
 *   keeps the list and the first kind in business_type; one kind still works as before.
 */
final class ACompanyCanHaveSeveralBusinessKindsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    public function test_the_union_rules(): void
    {
        $mobile = BusinessKinds::get('mobile');
        $gadget = BusinessKinds::get('gadget_shop');
        $both = BusinessKinds::merged(['mobile', 'gadget_shop']);

        $this->assertSame('shop', $both['family']);
        $this->assertEqualsCanonicalizing(array_values(array_unique([...$mobile['modules'], ...$gadget['modules']])), $both['modules']);
        $this->assertEqualsCanonicalizing(['mobile_phone', 'electronics', 'computer_it'], $both['pos']);
        $this->assertSame(max($mobile['seats'], $gadget['seats']), $both['seats']);
        $this->assertEqualsCanonicalizing(array_values(array_unique([...$mobile['roles'], ...$gadget['roles']])), $both['roles']);
        $this->assertEqualsCanonicalizing(array_values(array_unique([...$mobile['plus'], ...$gadget['plus']])), $both['plus']);

        // a depot among them makes the family depot; a kind with no counter list adds none
        $mixed = BusinessKinds::merged(['grocery', 'distributor']);
        $this->assertSame('depot', $mixed['family']);
        $this->assertSame(BusinessKinds::get('grocery')['pos'], $mixed['pos']);
        $this->assertSame(max(BusinessKinds::get('grocery')['seats'], BusinessKinds::get('distributor')['seats']), $mixed['seats']);

        // a switch that opens screens: on wins whatever the order
        $wholesaleFirst = BusinessKinds::merged(['wholesale', 'grocery'])['settings'];
        $groceryFirst = BusinessKinds::merged(['grocery', 'wholesale'])['settings'];
        // grocery turns lots off, wholesale on - on wins whatever the order
        $this->assertTrue($wholesaleFirst['inventory.lots_always']);
        $this->assertTrue($groceryFirst['inventory.lots_always']);

        $this->assertSame([BusinessKinds::FULL], BusinessKinds::normalise(['mobile', 'full']), '⛔ full access did not swallow the rest');
        $this->assertSame(['mobile', 'grocery'], BusinessKinds::normalise(['mobile', 'MOBILE', 'grocery', 'no_such']));
        $this->assertSame(BusinessKinds::get('mobile'), BusinessKinds::merged(['mobile']), '⛔ one kind is not what it was');
    }

    public function test_an_old_single_kind_reads_as_a_list_of_one(): void
    {
        $this->company->forceFill(['business_type' => 'pharmacy', 'business_kinds' => null])->save();
        $this->assertSame(['pharmacy'], $this->company->fresh()->businessKinds());

        $this->company->forceFill(['business_type' => null, 'business_kinds' => null])->save();
        $this->assertSame([], $this->company->fresh()->businessKinds());
    }

    public function test_setting_two_kinds_unions_everything_and_keeps_the_list(): void
    {
        $setup = app(SetsUpABusinessKind::class);
        $plan = $setup->preview($this->company, ['mobile', 'gadget_shop']);
        $this->assertSame(['mobile', 'gadget_shop'], $plan['kinds']);
        $this->assertSame('mobile', $plan['kind']);
        $this->assertSame('shop', $plan['family']);
        $this->assertNull($this->company->fresh()->business_kinds, '⛔ the preview changed the company');

        $setup->apply($this->company, ['mobile', 'gadget_shop'], $this->owner);
        $company = $this->company->fresh();
        $this->assertSame(['mobile', 'gadget_shop'], $company->businessKinds());
        $this->assertSame('mobile', $company->business_type, '⛔ business_type must keep the first kind for older readers');

        // the "+" menu: both kinds' items
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $ids = app(CreateMenu::class)->ids();
        foreach (BusinessKinds::merged(['mobile', 'gadget_shop'])['plus'] as $id) {
            if (isset(config('create_menu.rows')[$id])) {
                $this->assertContains($id, $ids, "⛔ the + menu lost {$id}");
            }
        }

        // one kind still works, and replaces the list
        $setup->apply($company, 'grocery', $this->owner);
        $this->assertSame(['grocery'], $company->fresh()->businessKinds());

        $this->expectException(\InvalidArgumentException::class);
        $setup->preview($company, ['grocery', 'no_such_kind']);
    }

    public function test_a_new_company_opens_with_several_kinds_and_the_preview_page_takes_several(): void
    {
        config(['abos.platform.enabled' => true]);
        $vendor = app(\App\Core\Services\CompanyProvisioner::class)->create(['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true], \App\Core\Services\CompanyProvisioner::currentBangladeshiYear());
        $vendor->forceFill(['platform_status' => 'vendor'])->save();
        $admin = User::factory()->create(['is_active' => true]);
        app(\App\Core\Services\CompanyProvisioner::class)->grantAccess($vendor, $admin);
        $admin->forceFill(['current_company_id' => $vendor->id, 'platform_role' => \App\Core\Platform\PlatformRole::ADMIN])->save();
        $this->actingAs($admin);

        // the new-company form: the main kind and more
        $this->post(route('platform.company.store'), [
            'business_name' => 'Phone Corner', 'business_type' => 'mobile', 'business_kinds' => ['gadget_shop'],
            'plan_id' => \App\Core\Platform\Models\PlatformPlan::query()->value('id'), 'start' => 'trial',
            'admin_name' => 'Admin', 'email' => 'phonecorner@shop.test',
        ])->assertSessionHasNoErrors();
        $opened = Company::query()->where('name_en', 'Phone Corner')->firstOrFail();
        $this->assertSame(['mobile', 'gadget_shop'], $opened->businessKinds());
        $this->get(route('platform.company.create'))->assertOk()->assertSee('data-platform-more-kinds', false);

        $page = $this->get(route('platform.company.kind', [$this->company, 'kinds' => ['mobile', 'gadget_shop']]))->assertOk()
            ->assertSee('data-platform-kind-choices', false)->assertSee('data-kind="mobile,gadget_shop"', false);
        $this->assertSame(['mobile', 'gadget_shop'], $page->viewData('chosen'));
        $this->assertNull($this->company->fresh()->business_kinds);

        // an older link (?kind=) still works
        $this->get(route('platform.company.kind', [$this->company, 'kind' => 'grocery']))->assertOk();

        $this->put(route('platform.company.kind.update', $this->company), ['kinds' => ['mobile', 'gadget_shop']])
            ->assertRedirect(route('platform.company.show', $this->company))->assertSessionHas('saved');
        $this->assertSame(['mobile', 'gadget_shop'], $this->company->fresh()->businessKinds());

        $this->put(route('platform.company.kind.update', $this->company), ['kinds' => ['mobile', 'no_such_kind']])->assertSessionHasErrors('kinds.1');
    }
}
