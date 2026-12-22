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
use App\Modules\Commerce\Support\ProductVideo;
use App\Modules\Commerce\Support\ShopRobots;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ২৫ — দোকানপ্রতি robots.txt (খোলা নয় = Disallow: /, খালি = নিরাপদ ডিফল্ট, চেনা নির্দেশ ছাড়া সব বাদ);
 * ⭐ গ্যাপ ২৭ — পণ্যের পাতার ভিডিও: কেবল YouTube/Vimeo-র লিংক, বসে কুকি-ছাড়া ঠিকানায়, CSP-র frame-src-এ কেবল সেই দুটো।
 */
final class AShopTalksToCrawlersAndShowsAVideoTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBP', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBP', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            // ⓘ চালু দোকান সার্চে খোলা — আসল পথে চালু করলে noindex নামে ([[Storefronts::goLive()]]); ঘরের ডিফল্ট true (খসড়া গুগলে নয়), হাতে বানানো দোকান তা পেত (rt22b)
            'status' => StorefrontStatus::LIVE, 'noindex' => false, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_a_live_shop_gives_the_safe_default_and_its_own_lines_when_written(): void
    {
        $url = route('commerce.storefront.robots', $this->shop->public_id);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Disallow: /store/'.$this->shop->public_id.'/account', false)
            ->assertSee('Disallow: /pay/', false)
            ->assertSee('Sitemap: '.route('commerce.storefront.sitemap', $this->shop->public_id), false);

        $this->shop->forceFill(['robots_txt' => ShopRobots::clean("User-agent: *\nDisallow: /secret\n<script>alert(1)</script>\nHost: evil")])->save();
        $text = $this->get($url)->assertOk()->getContent();
        $this->assertSame("User-agent: *\nDisallow: /secret\n", $text, '⛔ চেনা নির্দেশের বাইরের লাইন রয়ে গেল');
    }

    public function test_a_shop_that_is_not_live_or_hides_from_search_says_disallow_everything(): void
    {
        $url = route('commerce.storefront.robots', $this->shop->public_id);
        $this->shop->forceFill(['robots_txt' => "User-agent: *\nAllow: /"])->save();

        $this->shop->forceFill(['noindex' => true])->save();
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get($url)->assertOk()->getContent());

        $this->shop->forceFill(['noindex' => false, 'status' => StorefrontStatus::DRAFT])->save();
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get($url)->assertOk()->getContent());

        $this->get(route('commerce.storefront.robots', '00000000-0000-0000-0000-000000000000'))->assertNotFound();
    }

    public function test_only_youtube_and_vimeo_links_are_taken_and_they_play_without_cookies(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', ProductVideo::embed('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', ProductVideo::embed('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://player.vimeo.com/video/76979871?dnt=1', ProductVideo::embed('https://vimeo.com/76979871'));
        foreach (['http://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://evil.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=bad"><x',
            'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ', 'javascript:alert(1)', 'https://vimeo.com/abc'] as $bad) {
            $this->assertNull(ProductVideo::embed($bad), $bad);
        }

        $page = ['slug' => 'premium-tea', 'title_en' => 'Premium Tea'];
        $this->actingAs($this->owner)->put(route('commerce.listing.page.update', $this->tea), $page + ['video_url' => 'https://evil.com/v.mp4'])
            ->assertSessionHasErrors('video_url');
        $this->put(route('commerce.listing.page.update', $this->tea), $page + ['video_url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertSessionHasNoErrors();
        auth()->logout();

        $shown = $this->get(route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']))->assertOk()
            ->assertSee('data-product-video', false)
            ->assertSee('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', false);
        $csp = (string) $shown->headers->get('Content-Security-Policy');
        if ($csp !== '') {
            // ⓘ `blob:` — কাউন্টারের ছাপার আড়াল-ফ্রেম ([[print-frame.js]]); বাইরের ঠিকানা কেবল এই দুটো প্লেয়ার
            $this->assertStringContainsString("frame-src 'self' blob: https://www.youtube-nocookie.com https://player.vimeo.com", $csp);
        }
    }
}
