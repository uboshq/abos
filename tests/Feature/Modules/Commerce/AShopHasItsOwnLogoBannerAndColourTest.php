<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\ShopTheme;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৭৪ — দোকানের চেহারা: কর্মী রং, লোগো, ব্যানার বসান; ক্রেতার পাতায় রং nonce-ওয়ালা style-এ, লোগো মাথায়, ব্যানার প্রথম পাতায়।
 * ⛔ ভুল লেখা বা হালকা রং (সাদা লেখা পড়া যায় না) ফেরে; ছবি নয় এমন ফাইল ফেরে; অন্য দোকানের ঠিকানায় এই দোকানের ছবি নয়;
 *    সরানো ছবি 404; চাবি ছাড়া বদল নয়।
 */
final class AShopHasItsOwnLogoBannerAndColourTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_set_the_shop_look_and_buyers_see_it(): void
    {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $list = PriceList::query()->create(['code' => 'TWEBTH', 'name_en' => 'Web', 'is_active' => true]);
        $make = function (string $code) use ($branch, $list, $company): Storefront {
            $shop = Storefront::query()->create(['code' => $code, 'name_en' => 'Shop '.$code, 'branch_id' => $branch->id, 'price_list_id' => $list->id,
                'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
            $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);

            return $shop;
        };
        $shop = $make('WEBTH');
        $other = $make('WEBTH2');

        // ⛔ চাবি ছাড়া নয়
        $this->post(route('commerce.shop.theme', $shop), ['theme_accent' => '#1565c0'])->assertRedirect();
        $this->assertNull($shop->fresh()->theme_accent);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.shop.edit', $shop))->assertOk()->assertSee('data-shop-theme-form', false);

        // ⛔ ভুল লেখা আর হালকা রং
        $this->post(route('commerce.shop.theme', $shop), ['theme_accent' => 'blue'])->assertSessionHasErrors('theme_accent');
        $this->post(route('commerce.shop.theme', $shop), ['theme_accent' => '#ffeb3b'])->assertSessionHasErrors('theme_accent');
        $this->assertLessThan(ShopTheme::MIN_CONTRAST, ShopTheme::contrastWithWhite('#ffeb3b'));
        $this->assertNull($shop->fresh()->theme_accent);

        // ⛔ ছবি নয় এমন ফাইল
        $this->post(route('commerce.shop.theme', $shop), ['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])->assertSessionHasErrors('logo');
        $this->assertNull($shop->fresh()->theme_logo_id);

        // ⓘ ঠিক রং, লোগো আর ব্যানার
        $this->post(route('commerce.shop.theme', $shop), ['theme_accent' => '#1565C0',
            'logo' => UploadedFile::fake()->image('logo.png', 80, 40), 'banner' => UploadedFile::fake()->image('banner.png', 300, 100)])->assertSessionHasNoErrors();
        $shop->refresh();
        $this->assertSame('#1565c0', $shop->theme_accent);
        $this->assertNotNull($shop->theme_logo_id);
        $this->assertNotNull($shop->theme_banner_id);

        $page = $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk();
        $page->assertSee('--accent-500:21 101 192', false)->assertSee('data-shop-logo', false)->assertSee('data-shop-banner', false);
        $this->assertMatchesRegularExpression('/<style data-shop-theme nonce="[^"]+">/', (string) $page->getContent());
        $this->get(route('commerce.storefront.brand', [$shop->public_id, 'logo']))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('commerce.storefront.brand', [$shop->public_id, 'banner']))->assertOk();

        // ⛔ অন্য দোকানের ঠিকানায় এই দোকানের ছবি নয়, রংও নয়
        $this->get(route('commerce.storefront.brand', [$other->public_id, 'logo']))->assertNotFound();
        $this->get(route('commerce.storefront.show', $other->public_id))->assertOk()->assertDontSee('data-shop-theme', false)->assertDontSee('data-shop-logo', false);

        // ⓘ নতুন লোগোয় পুরনোটা মুছে যায়
        $oldLogo = $shop->theme_logo_id;
        $this->post(route('commerce.shop.theme', $shop), ['theme_accent' => '#1565c0', 'logo' => UploadedFile::fake()->image('logo2.png', 80, 40)])->assertSessionHasNoErrors();
        $this->assertNotSame($oldLogo, $shop->fresh()->theme_logo_id);
        $this->assertFalse(Attachment::query()->whereKey($oldLogo)->current()->exists());

        // ⓘ সরানো — ছবি 404, পাতায় নেই; রং ফাঁকা দিলে ডিফল্টে ফেরে
        $this->delete(route('commerce.shop.theme.destroy', [$shop, 'logo']))->assertRedirect();
        $this->get(route('commerce.storefront.brand', [$shop->public_id, 'logo']))->assertNotFound();
        $this->post(route('commerce.shop.theme', $shop), ['theme_accent' => ''])->assertSessionHasNoErrors();
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertDontSee('data-shop-logo', false)
            ->assertDontSee('data-shop-theme ', false)->assertSee('data-shop-banner', false);
    }
}
