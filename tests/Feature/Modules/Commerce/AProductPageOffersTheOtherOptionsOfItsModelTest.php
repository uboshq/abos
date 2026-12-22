<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৭ — রূপ (Inventory-র মডেল আর তার রঙ/রূপ, প্রতিটা আলাদা পণ্য): পণ্যের পাতায় একই মডেলের অন্য রূপ,
 *    প্রতিটা নিজের দামে আর অবস্থায়, নিজের পাতার লিংকে; মডেলের পাতাতেও রূপগুলো।
 * ⛔ দোকানে লুকানো রূপ আসে না; রূপ নেই এমন পণ্যে "অন্য রূপ" নেই।
 */
final class AProductPageOffersTheOtherOptionsOfItsModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_variant_page_lists_its_published_siblings_with_their_own_prices(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $make = fn (string $code, string $name, ?int $of = null, ?string $label = null) => Product::query()->create([
            'code' => $code, 'name_en' => $name, 'name_bn' => $name, 'unit_id' => $tea->unit_id, 'is_active' => true,
            'variant_of_id' => $of, 'variant_label' => $label,
        ]);
        $model = $make('PH-X1', 'Phone X1');
        $red = $make('PH-X1-RED', 'Phone X1 Red', (int) $model->id, 'Red');
        $blue = $make('PH-X1-BLU', 'Phone X1 Blue', (int) $model->id, 'Blue');
        $green = $make('PH-X1-GRN', 'Phone X1 Green', (int) $model->id, 'Green');

        $list = PriceList::query()->create(['code' => 'TWEBVAR', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBVAR', 'name_en' => 'Web Variants', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);

        foreach ([[$tea, '170', true], [$model, '1', true], [$red, '20000', true], [$blue, '21000', true], [$green, '22000', false]] as [$p, $price, $published]) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => $price, 'valid_from' => now()->subDay()->toDateString()]);
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $p->id, 'published' => $published]);
        }

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        foreach ([[$red, 'phone-x1-red'], [$blue, 'phone-x1-blue'], [$model, 'phone-x1'], [$tea, 'premium-tea']] as [$p, $slug]) {
            $this->put(route('commerce.listing.page.update', $p), ['slug' => $slug, 'title_en' => $p->name_en])->assertSessionHasNoErrors();
        }
        // Gap 78: blue gets its own web photo — its option shows that picture, red (none) shows no picture
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->post(route('commerce.listing.photos.store', $blue), ['photo' => \Illuminate\Http\UploadedFile::fake()->image('blue.png', 40, 40)])->assertSessionHasNoErrors();
        $bluePhoto = (int) app(\App\Modules\Commerce\Services\ListingPhotos::class)->of((int) $blue->id)->firstOrFail()->id;
        auth()->logout();

        $options = __('commerce::checkout.options', [], 'en'); // ⓘ the shop is 'en' and speaks its own language
        $bluePage = route('commerce.storefront.product', [$shop->public_id, 'phone-x1-blue']);

        $this->get(route('commerce.storefront.product', [$shop->public_id, 'phone-x1-red']))->assertOk()
            ->assertSee($options)->assertSee('aria-current="true"', false)
            ->assertSee($bluePage, false)->assertSee('21,000.00')
            ->assertDontSee('Green')->assertDontSee('22,000.00')
            ->assertSee(route('commerce.storefront.photo', [$shop->public_id, $blue->id, $bluePhoto]), false);
        $this->assertSame(1, substr_count((string) $this->get(route('commerce.storefront.product', [$shop->public_id, 'phone-x1-red']))->getContent(), 'data-option-pic'));

        // ... and blue's own page lists that photo for search engines
        $this->get($bluePage)->assertOk()->assertSee('"image":["'.route('commerce.storefront.photo', [$shop->public_id, $blue->id, $bluePhoto]).'"]', false);

        // ⓘ মডেলের নিজের পাতায় রূপগুলো বাছার জন্য
        $this->get(route('commerce.storefront.product', [$shop->public_id, 'phone-x1']))->assertOk()
            ->assertSee($options)->assertSee($bluePage, false)->assertSee('20,000.00');

        // ⛔ রূপ নেই এমন পণ্যে নয়
        $this->get(route('commerce.storefront.product', [$shop->public_id, 'premium-tea']))->assertOk()->assertDontSee($options);
    }
}
