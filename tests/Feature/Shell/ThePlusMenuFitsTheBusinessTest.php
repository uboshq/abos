<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Platform\BusinessKinds;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\CreateMenu;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ The top bar "+" offers what this business needs (owner's order, MRG live, 20 Dec 2026): a shop - the counter, the purchase
 *   counter, returns, stock, the day's costs; a depot - order, challan, bill, collection, goods in, payment and the books. The list
 *   is one file ([[config/create_menu.php]]); the kind comes from the business type, else the edition. Hiding a row never closes
 *   its page.
 */
final class ThePlusMenuFitsTheBusinessTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_every_listed_row_is_defined_with_a_route_and_a_label_in_both_languages(): void
    {
        $rows = config('create_menu.rows');
        $listed = [...array_merge(...array_values(config('create_menu.lists'))),
            ...array_merge(...array_map(fn (string $k) => BusinessKinds::get($k)['plus'], BusinessKinds::keys()))];
        foreach (array_unique($listed) as $id) {
            $this->assertArrayHasKey($id, $rows, "⛔ the list names a row that is not defined: {$id}");
        }
        foreach ($rows as $id => $row) {
            $this->assertTrue(Route::has($row['route']), "⛔ {$id}: no route {$row['route']}");
            $this->assertContains($row['group'], CreateMenu::GROUPS, "⛔ {$id}: unknown group");
            foreach (['bn', 'en'] as $locale) {
                $this->assertNotSame($row['label'], __($row['label'], [], $locale), "⛔ {$id}: no {$locale} label {$row['label']}");
            }
        }
        // ⓘ every family a business kind names has its own list (config/business_kinds.php → create_menu 'lists')
        $families = collect(BusinessKinds::keys())->map(fn (string $k) => BusinessKinds::family($k))->filter()->unique()->sort()->values()->all();
        $this->assertSame(['depot', 'shop'], $families);
        $this->assertSame(['depot', 'shop'], collect(array_keys(config('create_menu.lists')))->sort()->values()->all());
    }

    public function test_a_depot_gets_the_depot_rows_and_no_counter(): void
    {
        config(['abos.edition' => 'abos']);
        $html = $this->menu();

        $this->assertSame('depot', app(CreateMenu::class)->kind());
        foreach (['sales.direct.create', 'sales.order.create', 'purchase.order.create',
            'purchase.receipt.create', 'customer.create', 'supplier.create', 'inventory.product.create'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $html, "⛔ the depot's + has no {$route}");
        }
        // ⓘ no blank challan, blank bill or old collection form (70e75d0f6): challans and bills are born from orders and direct
        //   sales, money comes in on the receipt voucher
        foreach (['sales.challan.create', 'sales.invoice.create', 'sales.collection.create'] as $route) {
            $this->assertStringNotContainsString('href="'.route($route).'"', $html, "⛔ the depot's + reopened {$route}");
        }
        $this->assertStringNotContainsString('href="'.route('pos.purchase').'"', $html, '⛔ the purchase counter is a shop\'s');
        // ⓘ the + reopens no blank purchase bill or purchase payment page (19 Sep decision; config/create_menu.php, 8ce6bd650)
        $this->assertStringNotContainsString('href="'.route('purchase.payment.create').'"', $html, '⛔ the + reopened the purchase payment page');
    }

    public function test_a_shop_gets_only_the_shop_rows_and_the_hidden_pages_stay_open(): void
    {
        config(['abos.edition' => 'managio']);
        app(SettingsService::class)->set('sales.screen_pos', true);
        $html = $this->menu();

        $this->assertSame('shop', app(CreateMenu::class)->kind());
        // ⭐ one counter (owner, 24 Dec 2026): the + POS row opens the new counter itself, not the gone office screen
        $this->assertStringContainsString('href="'.e(route('sales.pos.index', ['counter' => 1])).'"', $html, "⛔ the shop's + has no counter");
        foreach (['pos.purchase', 'sales.return.create', 'customer.create', 'supplier.create', 'inventory.product.create', 'inventory.stock.adjust'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $html, "⛔ the shop's + has no {$route}");
        }
        $this->assertStringContainsString('href="'.route('accounts.voucher.create', ['type' => 'expense']).'"', $html, '⛔ the shop\'s + has no expense');
        foreach (['sales.order.create', 'sales.challan.create', 'purchase.order.create', 'purchase.receipt.create'] as $route) {
            $this->assertStringNotContainsString('href="'.route($route).'"', $html, "⛔ a depot row in the shop's +: {$route}");
        }
        $this->assertStringNotContainsString('href="'.route('accounts.voucher.create', ['type' => 'journal']).'"', $html);

        // ⛔ only off the menu - the page still opens
        $this->get(route('sales.order.create'))->assertOk();
    }

    public function test_the_business_type_wins_over_the_edition(): void
    {
        config(['abos.edition' => 'managio']);
        DB::table('companies')->where('id', $this->company->id)->update(['business_type' => 'distributor']);
        $this->assertSame('depot', app(CreateMenu::class)->kind());

        config(['abos.edition' => 'abos']);
        DB::table('companies')->where('id', $this->company->id)->update(['business_type' => 'service_centre']);
        $this->assertSame('shop', app(CreateMenu::class)->kind());
        $this->assertContains('repair_job', app(CreateMenu::class)->ids(), '⛔ a service centre takes in repair jobs from +');
    }

    public function test_a_user_without_the_permissions_sees_none_of_the_rows(): void
    {
        $nobody = User::factory()->create();

        $this->assertTrue(app(CreateMenu::class)->groups($nobody)->isEmpty());
        $this->assertTrue(app(CreateMenu::class)->groups(null)->isEmpty());
    }

    private function menu(): string
    {
        return (string) $this->blade('<x-shell.create-menu />');
    }
}
