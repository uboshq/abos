<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase\Direct;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\OpeningStockService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Buying goods also names their wholesale price (owner, 20 Dec 2026): the purchase line carries it, the confirmed paper puts
 *   it on the product through the same door as the sale price ([[SalesPriceSetter::applyWholesale()]]), with an audit row - and
 *   a blank wholesale price never clears the product's own.
 */
final class APurchaseAlsoSetsTheWholesalePriceTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('purchase.receipt_needs_order', false);

        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('track_serial', false)->orderBy('id')->firstOrFail();
        $this->product->forceFill(['tax_id' => null, 'wholesale_price' => null])->save();
    }

    public function test_a_direct_purchase_sets_the_wholesale_price_and_a_blank_one_leaves_it(): void
    {
        $bill = $this->buy(['product_id' => $this->product->id, 'qty' => '5', 'rate' => '100', 'sales_price' => '150', 'wholesale_price' => '120']);

        $this->assertSame('120.0000', (string) $bill->lines->first()->wholesale_price, 'The line keeps the wholesale price it was given.');
        $this->assertSame('120.0000', (string) $this->product->fresh()->wholesale_price, 'The confirmed purchase puts it on the product.');
        $this->assertDatabaseHas('audit_trails', ['auditable_id' => $this->product->id, 'action' => 'price_changed',
            'reason' => __('inventory::message.wholesale_price_changed', ['old' => '-', 'new' => '120', 'paper' => $bill->document_no])]);

        $this->buy(['product_id' => $this->product->id, 'qty' => '2', 'rate' => '100', 'sales_price' => '150', 'wholesale_price' => '']);

        $this->assertSame('120.0000', (string) $this->product->fresh()->wholesale_price, '⛔ a blank wholesale price must not clear the product\'s');
    }

    public function test_opening_stock_names_the_wholesale_price_too(): void
    {
        $method = new \ReflectionMethod(OpeningStockService::class, 'priceTheProduct');
        $method->invoke(app(OpeningStockService::class), $this->product, '80', ['sales_price' => '110', 'wholesale_price' => '95']);
        $this->assertSame('95.0000', (string) $this->product->fresh()->wholesale_price);

        $method->invoke(app(OpeningStockService::class), $this->product->fresh(), '80', ['sales_price' => '110', 'wholesale_price' => '']);
        $this->assertSame('95.0000', (string) $this->product->fresh()->wholesale_price, '⛔ blank leaves it');
    }

    /** @param  array<string, string|int>  $line */
    private function buy(array $line): PurchaseBill
    {
        $this->post(route('purchase.direct.store'), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'WS-'.fake()->unique()->numberBetween(10000, 99999),
            'lines' => [$line],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $bill = PurchaseBill::query()->latest('id')->firstOrFail()->load('lines');
        $this->assertSame(DocumentStatus::CONFIRMED, $bill->status);

        return $bill;
    }
}
