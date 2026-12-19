<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ A shop's menu carried a depot's screens (routes, schemes, deposit notices, shipments, RFQs, purchase contracts) and a
 *   restaurant's counter carried layaway, pre-orders, warranty and EMI (CO, 20 Dec 2026, demo walk) - they now follow the
 *   business kind, the way the dealer screens do ([[\Tests\Feature\Customer\TheDealerScreensFollowTheBusinessKindTest]]).
 *
 * ⛔ Guards: a company with no kind (every old one, live included) sees everything as before; a shop kind closes the depot screens -
 *   the menu rows leave AND the addresses answer 404, not only hidden; dealer commission leaves the Sales menu but its address stays
 *   open (the counter's staff commission row opens it); a restaurant closes layaway, pre-orders and the device screens; a device
 *   shop keeps them; a wholesaler keeps the depot's distribution screens; a depot and full access open everything again; every new
 *   setting is declared, labelled in both languages and starts on.
 */
final class TheDepotAndDeviceScreensFollowTheBusinessKindTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = [
        'sales.distribution_screens' => 'sales::settings.distribution_screens',
        'purchase.screen_contracts' => 'purchase::settings.screen_contracts',
        'pos.device_screens' => 'pos::settings.device_screens',
        'pos.advance_screens' => 'pos::settings.advance_screens',
    ];

    /** @var list<string> the depot rows a shop must not see, by their label key */
    private const DEPOT_ROWS = ['sales::route.title', 'sales::menu.schemes', 'sales::menu.commission', 'sales::menu.deposit_claims',
        'sales::loading.title', 'purchase::menu.contracts', 'purchase::menu.rfqs'];

    /** @var list<string> the depot screens' addresses */
    private const DEPOT_DOORS = ['sales.route.index', 'sales.scheme.index', 'sales.claim.index', 'sales.loading_sheet.index',
        'purchase.contract.index', 'purchase.rfq.index'];

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->enter();
        $this->actingAs($this->owner);
    }

    public function test_a_company_without_a_kind_sees_every_screen_as_before(): void
    {
        $this->assertNull($this->company->business_type, 'setup: the seeded depot has no kind');
        foreach (array_keys(self::SETTINGS) as $key) {
            $this->assertTrue((bool) app(SettingsService::class)->get($key), "⛔ {$key} is off in a company with no kind");
        }
        $this->assertDepotOpen();
    }

    public function test_a_shop_closes_the_depot_screens_in_the_menu_and_at_the_door_and_a_depot_opens_them_again(): void
    {
        $plan = $this->pick('pharmacy');
        $this->assertSame(['from' => true, 'to' => false], $plan['settings']['sales.distribution_screens']);

        $keys = $this->menuKeys();
        foreach (self::DEPOT_ROWS as $row) {
            $this->assertNotContains($row, $keys, "⛔ a pharmacy's menu still shows {$row}");
        }
        foreach (self::DEPOT_DOORS as $door) {
            $this->get(route($door))->assertNotFound();
        }
        // ⛔ the counter's staff commission row opens this address - it stays open, only the Sales row leaves
        $this->get(route('sales.commission.index'))->assertOk();
        // a pharmacy sells no devices: warranty and EMI leave too, layaway stays
        $this->assertNotContains('pos::menu.warranty', $keys);
        $this->assertContains('pos::menu.layaway', $keys);
        $this->get(route('pos.warranty'))->assertNotFound();

        $this->pick('distributor');
        $this->assertDepotOpen();

        $this->pick('grocery');
        $this->pick('full');
        $this->assertDepotOpen();
        foreach (array_keys(self::SETTINGS) as $key) {
            $this->assertTrue((bool) app(SettingsService::class)->get($key), "⛔ full access left {$key} off");
        }
    }

    public function test_a_restaurant_closes_layaway_and_the_device_screens_and_a_device_shop_keeps_them(): void
    {
        $this->pick('restaurant');
        $keys = $this->menuKeys();
        foreach (['pos::menu.layaway', 'pos::menu.preorders', 'pos::menu.warranty', 'pos::menu.installments', 'pos::menu.emi_plans'] as $row) {
            $this->assertNotContains($row, $keys, "⛔ a restaurant's menu still shows {$row}");
        }
        foreach (['pos.layaway', 'pos.preorders', 'pos.warranty', 'pos.installments', 'pos.emi_plans'] as $door) {
            $this->get(route($door))->assertNotFound();
        }

        $this->pick('electronics');
        $keys = $this->menuKeys();
        foreach (['pos::menu.layaway', 'pos::menu.preorders', 'pos::menu.warranty', 'pos::menu.installments', 'pos::menu.emi_plans'] as $row) {
            $this->assertContains($row, $keys, "⛔ an electronics shop lost {$row}");
        }
        $this->get(route('pos.warranty'))->assertOk();
        $this->get(route('pos.layaway'))->assertOk();
    }

    public function test_a_wholesaler_keeps_the_distribution_screens(): void
    {
        $this->pick('wholesale');
        $this->assertTrue((bool) app(SettingsService::class)->get('sales.distribution_screens'));
        $this->assertTrue((bool) app(SettingsService::class)->get('sales.screen_shipments'));
        $this->assertContains('sales::route.title', $this->menuKeys());
        $this->get(route('sales.route.index'))->assertOk();
    }

    public function test_the_settings_are_declared_labelled_and_start_on(): void
    {
        $definitions = app(SettingsService::class)->definitions();
        foreach (self::SETTINGS as $key => $label) {
            $this->assertArrayHasKey($key, $definitions);
            $this->assertTrue((bool) $definitions[$key]['default'], "⛔ {$key} starts off");
            foreach (['bn', 'en'] as $locale) {
                $this->assertNotSame($label, __($label, [], $locale), "{$key}: no {$locale} label");
            }
        }
    }

    /** @return array<string, mixed> the plan the kind applied */
    private function pick(string $kind): array
    {
        $plan = app(SetsUpABusinessKind::class)->apply($this->company->fresh(), $kind, $this->owner);
        $this->enter();

        return $plan;
    }

    private function enter(): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    private function assertDepotOpen(): void
    {
        $keys = $this->menuKeys();
        foreach (self::DEPOT_ROWS as $row) {
            $this->assertContains($row, $keys, "⛔ the depot's menu lost {$row}");
        }
        foreach (self::DEPOT_DOORS as $door) {
            $this->get(route($door))->assertOk();
        }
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
