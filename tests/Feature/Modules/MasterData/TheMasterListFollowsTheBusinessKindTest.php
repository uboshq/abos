<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\MasterData;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\MasterData\Support\MasterLists;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Master data by business kind (owner, 20 Dec 2026) - [[MasterLists]].
 *
 * ⛔ Guards: ABOS/Adi unchanged (the full list starts on); Managio starts without it; without it a shop keeps product lists,
 *   payment methods, banks, staff, persons and reason codes, and the rest leave the menu - the own screens answer 404, not only
 *   hidden; pharmacy lists show for a pharmacy and not for a mobile shop, product attributes the other way round; a company
 *   that names no kind sees both; switching the full list on brings everything back.
 */
final class TheMasterListFollowsTheBusinessKindTest extends TestCase
{
    use RefreshDatabase;

    private const KEPT = ['master_data::menu.units', 'master_data::menu.taxes', 'master_data::menu.payment_methods', 'master_data::menu.brands',
        'master_data::menu.product_categories', 'master_data::menu.sub_categories', 'master_data::menu.reason_codes', 'master_data::menu.people',
        'master_data::menu.banks'];

    private const GONE = ['master_data::menu.locations', 'master_data::menu.countries', 'master_data::menu.incoterms', 'master_data::menu.transfer_modes',
        'master_data::menu.importers', 'master_data::menu.hs_codes', 'master_data::menu.payment_terms', 'master_data::menu.price_lists',
        'master_data::menu.party_types', 'master_data::menu.cost_centers', 'master_data::menu.money_categories', 'master_data::menu.departments',
        'master_data::menu.designations', 'master_data::menu.employment_types', 'master_data::menu.products_link', 'master_data::menu.warehouses_link',
        'master_data::menu.customers_link', 'master_data::menu.suppliers_link', 'master_data::menu.coa_link', 'master_data::menu.tills_link',
        'master_data::sales_channel.title', 'sales::crm.opportunity_stages'];

    private const PHARMACY = ['master_data::menu.generics', 'master_data::menu.strengths', 'master_data::menu.dosage_forms',
        'master_data::menu.drug_classes', 'master_data::menu.manufacturers'];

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

    /** ⓘ ২২ ডিসেম্বর ২০২৬ (মালিক): এক সফটওয়্যার, সবখানে সব চালু — কেবল কোম্পানির নিজের সুইচ বন্ধ করে */
    public function test_the_full_list_starts_on_everywhere(): void
    {
        foreach (['abos' => true, 'managio' => true] as $edition => $on) {
            config(['abos.edition' => $edition]);
            $settings = collect((require base_path('app/Modules/MasterData/module.php'))['settings'])->keyBy('key');
            $this->assertSame($on, $settings[MasterLists::SETTING]['default'], "full list in {$edition}");
        }
        config(['abos.edition' => 'abos']);

        $labels = $this->labels();
        foreach ([...self::KEPT, ...self::GONE, ...self::PHARMACY, 'master_data::menu.product_attributes'] as $row) {
            $this->assertContains($row, $labels, "⛔ ABOS lost {$row}");
        }
    }

    public function test_without_the_full_list_a_shop_keeps_its_lists_and_the_rest_close(): void
    {
        app(SetsUpABusinessKind::class)->apply($this->company, 'mobile', $this->owner);
        $this->enter();
        $this->full(false);

        $labels = $this->labels();
        foreach (self::KEPT as $row) {
            $this->assertContains($row, $labels, "⛔ a shop lost {$row}");
        }
        foreach (self::GONE as $row) {
            $this->assertNotContains($row, $labels, "⛔ a shop still sees {$row}");
        }
        // ⛔ not only hidden: the own screens answer 404
        foreach (['master_data.location.index', 'master_data.term.index', 'master_data.cost_center.index', 'master_data.department.index'] as $door) {
            $this->get(route($door))->assertNotFound();
        }
        $this->get(route('master_data.unit.index'))->assertOk();

        // a mobile shop: attributes yes, pharmacy lists no
        $this->assertContains('master_data::menu.product_attributes', $labels);
        foreach (self::PHARMACY as $row) {
            $this->assertNotContains($row, $labels, "⛔ a mobile shop sees {$row}");
        }

        $this->full(true);
        $labels = $this->labels();
        foreach ([...self::GONE, ...self::PHARMACY] as $row) {
            $this->assertContains($row, $labels, "⛔ the full list did not bring back {$row}");
        }
        $this->get(route('master_data.location.index'))->assertOk();
    }

    public function test_a_pharmacy_sees_its_lists_and_no_attributes_and_a_mobile_plus_pharmacy_sees_both(): void
    {
        app(SetsUpABusinessKind::class)->apply($this->company, 'pharmacy', $this->owner);
        $this->enter();
        $this->full(false);

        $labels = $this->labels();
        foreach (self::PHARMACY as $row) {
            $this->assertContains($row, $labels, "⛔ a pharmacy lost {$row}");
        }
        $this->assertNotContains('master_data::menu.product_attributes', $labels);

        app(SetsUpABusinessKind::class)->apply($this->company->fresh(), ['pharmacy', 'mobile'], $this->owner);
        $this->enter();
        $labels = $this->labels();
        $this->assertContains('master_data::menu.generics', $labels);
        $this->assertContains('master_data::menu.product_attributes', $labels);
    }

    private function full(bool $on): void
    {
        app(SettingsService::class)->set(MasterLists::SETTING, $on);
        app(SettingsService::class)->flush();
    }

    private function enter(): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    /** @return list<string> */
    private function labels(): array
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
