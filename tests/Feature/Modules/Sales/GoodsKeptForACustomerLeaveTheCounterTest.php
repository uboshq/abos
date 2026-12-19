<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Sales\Models\CustomerHold;
use App\Modules\Sales\Services\CustomerHolds;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ মজুদ ধরে রাখা (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[CustomerHolds]]) — যা পাহারা দেয়:
 *   ১. ধরা মাল বিক্রয়যোগ্য থেকে বাদ, আর "মুক্ত করুন" ঠিক ততটাই ফেরায় (দ্বিতীয়বার কিছুই না)
 *   ২. যা বিক্রয়যোগ্য তার বেশি ধরা যায় না
 *   ৩. মজুদের সাধারণ "ছাড়ো" পর্দা গ্রাহকের ধরা ছুঁতে পারে না
 *   ৪. দিন পেরোলে রাতের কমান্ড ছাড়ে, "মেয়াদ শেষ" লিখে
 *   ৫. মজুদের তালিকার মেনুর দুই পপআপ খোলে, আর ধরা পপআপ থেকেই বসে
 */
final class GoodsKeptForACustomerLeaveTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Warehouse $warehouse;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        $this->product = Product::query()->create([
            'code' => 'KC-'.mb_substr(md5(microtime()), 0, 8),
            'name_en' => 'Kept for someone',
            'name_bn' => 'কারও জন্য রাখা',
            'unit_id' => Unit::query()->orderBy('id')->firstOrFail()->id,
            'is_active' => true,
        ]);
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse,
            sourceType: 'test_opening', sourceId: $this->product->id, floor: '10');
    }

    public function test_kept_goods_leave_the_stock_for_sale_and_come_back_once(): void
    {
        $hold = app(CustomerHolds::class)->keep($this->customer, $this->product, $this->warehouse, '3', today()->addDays(2)->toDateString(), 'paid an advance');

        $this->assertSame(0, bccomp($this->available(), '7', 4), 'ধরা ৩ বিক্রয়যোগ্য থেকে বাদ যায়নি — কাউন্টার সেটা বেচতে পারত।');
        $this->assertSame(CustomerHold::HELD, $hold->status);
        $this->assertSame(ReasonCode::HOLD, ReasonCode::query()->whereKey($hold->reason_code_id)->value('context'));

        app(CustomerHolds::class)->release($hold);
        app(CustomerHolds::class)->release($hold->fresh());

        $this->assertSame(0, bccomp($this->available(), '10', 4), 'মুক্ত করার পরে ঠিক ১০ ফেরেনি (দুবার চাপলে দুবার ফিরেছে?)');
        $this->assertSame(CustomerHold::RELEASED, $hold->fresh()->status);
    }

    public function test_no_more_is_kept_than_is_for_sale(): void
    {
        $this->expectException(ValidationException::class);

        try {
            app(CustomerHolds::class)->keep($this->customer, $this->product, $this->warehouse, '11', today()->toDateString(), 'too many');
        } finally {
            $this->assertSame(0, CustomerHold::query()->where('product_id', $this->product->id)->count(),
                'বিক্রয়যোগ্যের বেশি ধরা ফিরলেও সারিটা থেকে গেছে।');
        }
    }

    public function test_the_stock_release_screen_cannot_free_a_customers_goods(): void
    {
        app(CustomerHolds::class)->keep($this->customer, $this->product, $this->warehouse, '4', today()->addDay()->toDateString(), 'collects tomorrow');

        $this->post(route('inventory.stock.release'), [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'reason_code_id' => ReasonCode::query()->where('code', CustomerHold::REASON)->value('id'),
            'qty' => '4',
        ])->assertSessionHasErrors();

        $this->assertSame(0, bccomp($this->available(), '6', 4), 'সাধারণ "ছাড়ো" পর্দা গ্রাহকের ধরা মাল ছেড়ে দিয়েছে।');
    }

    public function test_a_hold_past_its_day_is_released_overnight(): void
    {
        $hold = app(CustomerHolds::class)->keep($this->customer, $this->product, $this->warehouse, '2', today()->toDateString(), 'today only');
        $hold->forceFill(['keep_until' => today()->subDay()->toDateString()])->save();

        Artisan::call('sales:customer-holds-expire');

        $this->assertSame(CustomerHold::EXPIRED, $hold->fresh()->status);
        $this->assertSame(0, bccomp($this->available(), '10', 4), 'মেয়াদ পেরোনো ধরা মাল রাতের কমান্ডে ফেরেনি।');
    }

    public function test_the_row_menu_popups_open_and_keep_from_the_popup(): void
    {
        $this->get(route('inventory.stock.price', $this->product))->assertOk();
        $this->get(route('sales.customer_hold.create', $this->product))->assertOk();
        $this->get(route('inventory.stock.index'))->assertOk()->assertSee(route('inventory.stock.price', $this->product), false);

        $this->post(route('sales.customer_hold.store', $this->product), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'qty' => '1',
            'keep_until' => today()->addDays(3)->toDateString(),
            'note' => 'Friday',
        ])->assertRedirect(route('inventory.stock.index'));

        $this->assertSame(0, bccomp($this->available(), '9', 4));
        $this->get(route('inventory.stock.index'))->assertOk()->assertSee(__('inventory::stock_price.kept_n', ['n' => '1']));
    }

    public function test_the_price_popup_changes_sale_price_but_not_stock_cost(): void
    {
        $this->post(route('inventory.stock.price.update', $this->product), [
            'sale_price' => '150', 'wholesale_price' => '130', 'purchase_price' => '100',
        ])->assertRedirect(route('inventory.stock.index'));

        $fresh = $this->product->fresh();
        $this->assertSame(0, bccomp((string) $fresh->sale_price, '150', 4));
        $this->assertSame(0, bccomp((string) $fresh->wholesale_price, '130', 4));
        $this->assertSame(0, bccomp((string) $fresh->purchase_price, '100', 4));
        $this->assertSame(0, bccomp($this->available(), '10', 4), 'দাম বদলে মজুদ নড়েছে।');
    }

    private function available(): string
    {
        return app(StockService::class)->availableQty($this->product, $this->warehouse);
    }
}
