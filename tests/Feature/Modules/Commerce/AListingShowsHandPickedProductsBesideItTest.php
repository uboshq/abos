<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\ProductPage;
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
 * ⭐ গ্যাপ ৩৯ — কর্মী পণ্যের কোড লিখে "এগুলোও দেখুন" বাছেন; কেবল এই দোকানের তালিকার পণ্য, নিজেকে নয়, বড়জোর আটটা;
 *    পণ্যের পাতায় লেখার ক্রমে দেখায়; চাবি ছাড়া কেউ বদলাতে পারেন না।
 */
final class AListingShowsHandPickedProductsBesideItTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_pick_related_products_by_code_and_the_product_page_shows_them(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        // ⓘ চা-এর মজুদ ডেমোতে আছে — পাতায় দেখানোর জন্য; বাকি দুটো যেকোনো কোডওয়ালা পণ্য
        $a = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        [$main, $b] = Product::query()->whereNotNull('code')->whereKeyNot($a->id)->orderBy('id')->limit(2)->get()->all();
        $products = collect([$main, $a, $b]);
        $other = Product::query()->whereNotNull('code')->whereNotIn('id', $products->pluck('id'))->orderBy('id')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBRP', 'name_en' => 'Web', 'is_active' => true]);
        foreach ($products as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '100', 'valid_from' => now()->subDay()->toDateString()]);
        }
        $shop = Storefront::query()->create(['code' => 'WEBRP', 'name_en' => 'Web Related', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        $listing = null;
        foreach ($products as $p) {
            $row = StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $p->id, 'published' => true]);
            $listing ??= $row;
        }

        $this->actingAs(User::factory()->create())->put(route('commerce.listing.related', $listing), ['related' => $a->code])->assertForbidden();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        // ⓘ এই দোকানে নেই এমন কোড — ফেরত, কিছু বদলায় না
        $this->put(route('commerce.listing.related', $listing), ['related' => $a->code.', '.$other->code])->assertSessionHasErrors('related');
        $this->assertNull($listing->fresh()->related);

        // ⓘ নিজের কোড বাদ পড়ে; ক্রম লেখার মতো
        $this->put(route('commerce.listing.related', $listing), ['related' => strtolower($b->code).', '.$a->code.', '.$main->code])->assertSessionHasNoErrors();
        $this->assertSame([(int) $b->id, (int) $a->id], $listing->fresh()->related);

        $this->put(route('commerce.listing.related', $listing), ['related' => implode(',', range(1, 9))])->assertSessionHasErrors('related');

        ProductPage::query()->create(['company_id' => $company->id, 'product_id' => $main->id, 'slug' => 'related-main', 'title_en' => 'Related Main']);
        $html = (string) $this->get(route('commerce.storefront.product', [$shop->public_id, 'related-main']))->assertOk()->getContent();
        $this->assertStringContainsString('data-related', $html);
        $this->assertStringContainsString('Premium Tea 250gm', $html);

        // ⓘ খালি লিখলে সব মোছে
        $this->put(route('commerce.listing.related', $listing), ['related' => ''])->assertSessionHasNoErrors();
        $this->assertNull($listing->fresh()->related);
    }
}
