<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ListingPhotos;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১১ — পণ্যের পাতায় একাধিক ছবি: কর্মী তোলেন (নথি-ইঞ্জিনে), ক্রেতা পাতায় দেখেন।
 * ⛔ ছবি নয় এমন ফাইল ফেরে; সীমার বেশি ফেরে; চাবি ছাড়া তোলা যায় না; লুকানো পণ্যের ছবি দোকানে 404;
 *    অন্য পণ্যের নম্বরে ছবি চাওয়া 404; সরানো ছবি আর দেখায় না।
 */
final class AProductPageShowsSeveralPhotosTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_add_photos_and_the_buyer_sees_them_on_the_product_page(): void
    {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBPH', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBPH', 'name_en' => 'Web Photos', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);

        $item = Product::query()->create(['code' => 'PH-1', 'name_en' => 'Photo Item', 'name_bn' => 'Photo Item', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        $other = Product::query()->create(['code' => 'PH-2', 'name_en' => 'Other Item', 'name_bn' => 'Other Item', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        foreach ([$item, $other] as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '100', 'valid_from' => now()->subDay()->toDateString()]);
        }
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $item->id, 'published' => true]);
        $hidden = StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $other->id, 'published' => false]);
        ProductPage::query()->create(['product_id' => $item->id, 'slug' => 'photo-item', 'title_en' => 'Photo Item']);

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        $this->get(route('commerce.listing.photos', $item))->assertOk()->assertSee(__('commerce::listing_photos.empty'));

        // ⛔ ছবি নয় এমন ফাইল
        $this->from(route('commerce.listing.photos', $item))
            ->post(route('commerce.listing.photos.store', $item), ['photo' => UploadedFile::fake()->create('note.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');

        foreach (range(1, ListingPhotos::MAX) as $i) {
            $this->post(route('commerce.listing.photos.store', $item), ['photo' => UploadedFile::fake()->image('p'.$i.'.png', 40, 40)])
                ->assertSessionHasNoErrors();
        }
        // ⛔ সীমার বেশি নয়
        $this->post(route('commerce.listing.photos.store', $item), ['photo' => UploadedFile::fake()->image('extra.png', 40, 40)])
            ->assertSessionHasErrors('photo');

        $photos = app(ListingPhotos::class)->of((int) $item->id);
        $this->assertCount(ListingPhotos::MAX, $photos);
        $first = $photos->first();
        // ⓘ তোলা ছবি WebP হয়ে থাকে (GD-তে WebP না থাকলে JPEG) — স্টোরেজের নিয়ম, ২০ ডিসেম্বর ২০২৬ (e9184793d); দেখায় যা রাখা আছে (rt22b)
        $this->assertContains((string) $first->mime_type, ['image/webp', 'image/jpeg']);
        $this->get(route('commerce.listing.photos.show', [$item, $first->id]))->assertOk()->assertHeader('Content-Type', (string) $first->mime_type);

        // ⓘ একটা অন্য পণ্যের ছবি — এই পণ্যের নম্বরে চাইলে পাওয়া যায় না
        $this->post(route('commerce.listing.photos.store', $other), ['photo' => UploadedFile::fake()->image('o.png', 40, 40)])->assertSessionHasNoErrors();
        $otherPhoto = Attachment::query()->for(ListingPhotos::MODULE, ListingPhotos::ENTITY, (int) $other->id)->firstOrFail();

        auth()->logout();

        $this->get(route('commerce.storefront.product', [$shop->public_id, 'photo-item']))->assertOk()
            ->assertSee(route('commerce.storefront.photo', [$shop->public_id, $item->id, $first->id]), false)
            ->assertSee(__('commerce::listing_photos.gallery'));
        $this->get(route('commerce.storefront.photo', [$shop->public_id, $item->id, $first->id]))->assertOk()->assertHeader('Content-Type', (string) $first->mime_type);

        // ⛔ অন্য পণ্যের ছবি এই পণ্যের নম্বরে নয়; লুকানো পণ্যের ছবি নয়
        $this->get(route('commerce.storefront.photo', [$shop->public_id, $item->id, $otherPhoto->id]))->assertNotFound();
        $this->assertFalse((bool) $hidden->published);
        $this->get(route('commerce.storefront.photo', [$shop->public_id, $other->id, $otherPhoto->id]))->assertNotFound();

        // ⛔ চাবি ছাড়া কেউ তুলতে বা সরাতে পারেন না
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post(route('commerce.listing.photos.store', $item), ['photo' => UploadedFile::fake()->image('x.png', 40, 40)])->assertForbidden();
        $this->actingAs($stranger)->delete(route('commerce.listing.photos.destroy', [$item, $first->id]))->assertForbidden();

        // ⓘ সরানো — নরম মোছা, দোকানেও আর দেখায় না
        $this->actingAs($owner)->delete(route('commerce.listing.photos.destroy', [$item, $first->id]))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('attachments', ['id' => $first->id]);
        $this->assertCount(ListingPhotos::MAX - 1, app(ListingPhotos::class)->of((int) $item->id));
        auth()->logout();
        $this->get(route('commerce.storefront.photo', [$shop->public_id, $item->id, $first->id]))->assertNotFound();

        // ⛔ অন্য পণ্যের নম্বরে সরানো যায় না
        $this->actingAs($owner)->delete(route('commerce.listing.photos.destroy', [$other, $photos->last()->id]))->assertNotFound();
    }
}
