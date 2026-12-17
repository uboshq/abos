<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Bundle;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ E3 (1 Jan 2028) — কিট: দাম উপাদানের যোগফল (নিজের ছাড় নেই); কেনার সময় উপাদানের লাইন হয়ে অর্ডারে (একই পণ্য এক লাইনে);
 *    অন্য দোকানের বা বন্ধ কিট কেনা যায় না; ফর্মে কেবল এই দোকানে প্রকাশিত পণ্য, 2–10টা।
 */
final class AKitSellsItsPartsAtTheirOwnPricesTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Product $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBK3', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBK3', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        $this->other = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->other->id, 'price' => '30', 'valid_from' => now()->subDay()->toDateString()]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->other->id, 'published' => true]);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_form_takes_only_this_shops_products_and_the_page_shows_the_sum(): void
    {
        $this->actingAs($this->owner);
        $form = ['storefront_id' => $this->shop->id, 'name_en' => 'Tea Pack', 'is_active' => '1'];
        $this->post(route('commerce.bundle.save'), $form + ['items' => $this->tea->code.' 1'])->assertSessionHasErrors('items');
        $this->post(route('commerce.bundle.save'), $form + ['items' => $this->tea->code." 1\nNO-SUCH 2"])->assertSessionHasErrors('items');
        $this->assertSame(0, Bundle::query()->count());

        $this->post(route('commerce.bundle.save'), $form + ['items' => $this->tea->code." 1\n".$this->other->code.' 2'])->assertRedirect(route('commerce.bundle.index'));
        $this->get(route('commerce.bundle.index'))->assertOk()->assertSee('Tea Pack');
        auth()->logout();

        // ⓘ 170 + 2 × 30 = 230
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('Tea Pack')->assertSee('BDT 230.00', false);
    }

    public function test_buying_a_kit_puts_its_parts_on_the_order_merged_with_single_lines(): void
    {
        $kit = $this->kit(true);
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900051', 'fulfilment' => 'pickup',
            'qty' => [$this->tea->id => '1'], 'kit' => [$kit->id => '2'],
        ])->assertSessionHasNoErrors();

        $lines = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail()->salesOrder->lines->keyBy('product_id');
        $this->assertCount(2, $lines);
        $this->assertSame(0, bccomp('3', (string) $lines[$this->tea->id]->qty, 4), 'চা: 1 একা + 2 কিটে');
        $this->assertSame(0, bccomp('4', (string) $lines[$this->other->id]->qty, 4));
        $this->assertSame(0, bccomp('170', (string) $lines[$this->tea->id]->rate, 2), 'কিটে দাম বদলাল');
    }

    public function test_an_inactive_kit_cannot_be_bought(): void
    {
        $kit = $this->kit(false);
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee('Tea Pack');
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit Buyer', 'phone' => '01719900052', 'fulfilment' => 'pickup', 'kit' => [$kit->id => '1'],
        ])->assertSessionHasErrors('kit');
    }

    private function kit(bool $active): Bundle
    {
        $kit = Bundle::query()->create(['storefront_id' => $this->shop->id, 'name_en' => 'Tea Pack', 'is_active' => $active]);
        $kit->items()->create(['product_id' => $this->tea->id, 'qty' => '1']);
        $kit->items()->create(['product_id' => $this->other->id, 'qty' => '2']);

        return $kit;
    }
}
