<?php

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Support\DealerScreens;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ The dealer screens (dealer list, bindings, field force) follow the business kind (CO, 20 Dec 2026: a restaurant's menu showed
 *   them and they opened) - [[DealerScreens]].
 *
 * ⛔ Guards: a company with no kind (every old one, live included) sees them as before; a shop kind closes them - the menu rows
 *   leave AND the addresses answer 404, the POSTs too, not only hidden; the shared customer list stays open; a depot or full
 *   access kind opens them again; the setting is declared, labelled in both languages and starts on.
 */
final class TheDealerScreensFollowTheBusinessKindTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs($this->owner);
    }

    public function test_a_company_without_a_kind_sees_the_dealer_screens_as_before(): void
    {
        $this->assertNull($this->company->business_type, 'setup: the seeded depot has no kind');
        $this->assertTrue(DealerScreens::on());
        $this->assertOpen();
    }

    public function test_a_shop_kind_closes_them_in_the_menu_and_at_the_door_and_a_depot_kind_opens_them_again(): void
    {
        $plan = app(SetsUpABusinessKind::class)->apply($this->company, 'restaurant', $this->owner);
        $this->assertSame(['from' => true, 'to' => false], $plan['settings'][DealerScreens::SETTING]);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->assertFalse(DealerScreens::on());
        $keys = $this->menuKeys();
        foreach (['customer::menu.channel_list', 'customer::binding.menu', 'customer::fieldforce.menu'] as $row) {
            $this->assertNotContains($row, $keys, "⛔ a restaurant's menu still shows {$row}");
        }
        // ⛔ not only hidden: the addresses and the form posts answer 404
        $this->get(route('customer.binding.index'))->assertNotFound();
        $this->get(route('customer.binding.tree'))->assertNotFound();
        $this->get(route('customer.fieldforce.index'))->assertNotFound();
        $this->post(route('customer.binding.store'), [])->assertNotFound();
        // the one customer list every shop uses stays open
        $this->get(route('customer.index'))->assertOk();

        app(SetsUpABusinessKind::class)->apply($this->company->fresh(), 'distributor', $this->owner);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->assertOpen();

        app(SetsUpABusinessKind::class)->apply($this->company->fresh(), 'grocery', $this->owner);
        app(SetsUpABusinessKind::class)->apply($this->company->fresh(), 'full', $this->owner);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->assertTrue(DealerScreens::on(), '⛔ full access closed the dealer screens');
    }

    public function test_the_setting_is_declared_labelled_and_starts_on(): void
    {
        $definitions = app(SettingsService::class)->definitions();
        $this->assertArrayHasKey(DealerScreens::SETTING, $definitions);
        $this->assertTrue((bool) $definitions[DealerScreens::SETTING]['default']);
        foreach (['bn', 'en'] as $locale) {
            $this->assertNotSame('customer::settings.dealer_screens', __('customer::settings.dealer_screens', [], $locale), "no {$locale} label");
        }
    }

    private function assertOpen(): void
    {
        $this->assertTrue(DealerScreens::on());
        $keys = $this->menuKeys();
        foreach (['customer::menu.channel_list', 'customer::binding.menu', 'customer::fieldforce.menu'] as $row) {
            $this->assertContains($row, $keys, "⛔ the depot's menu lost {$row}");
        }
        $this->get(route('customer.binding.index'))->assertOk();
        $this->get(route('customer.fieldforce.index'))->assertOk();
    }

    /** @return list<string> the menu rows this user sees now, by their label key */
    private function menuKeys(): array
    {
        $out = [];
        foreach (app(MenuBuilder::class)->forUser($this->owner->fresh()) as $module) {
            foreach ($module['groups'] as $items) {
                foreach ($items as $item) {
                    $out[] = (string) ($item['key'] ?? '');
                }
            }
        }

        return $out;
    }
}
