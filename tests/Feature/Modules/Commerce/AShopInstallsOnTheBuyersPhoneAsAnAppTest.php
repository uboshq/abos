<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Http\Controllers\ShopAppController;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D1 - the shop as an app on the buyer's phone ([[ShopAppController]], CO 20 Dec 2026): the shop's pages name the manifest and
 * register the worker from a file (no inline script); the manifest carries the shop's name and colour and keeps to the shop's
 * own addresses; the worker answers only the shop's pages, keeps only the offline page and never the account, login or
 * checkout; a shop that is not live has no app.
 */
final class AShopInstallsOnTheBuyersPhoneAsAnAppTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        $list = PriceList::query()->create(['code' => 'TSHOPAPP', 'name_en' => 'Web', 'is_active' => true]);
        $this->shop = Storefront::query()->create(['code' => 'SHOPAPP', 'name_en' => 'Kenakata Online', 'name_bn' => 'কেনাকাটা অনলাইন',
            'branch_id' => $branch->id, 'price_list_id' => $list->id, 'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->forceFill(['theme_accent' => '#1d4ed8'])->save();
    }

    public function test_the_shop_page_names_its_app_and_registers_the_worker_from_a_file(): void
    {
        $id = (string) $this->shop->public_id;
        $page = $this->get(route('commerce.storefront.show', $id))->assertOk();

        $page->assertSee('rel="manifest" href="'.route('commerce.storefront.app.manifest', $id).'"', false);
        $page->assertSee('<meta name="theme-color" content="#1d4ed8">', false);
        $page->assertSee('data-sw="/store/'.$id.'/sw.js" data-scope="/store/'.$id.'"', false);
        $this->assertFileExists(public_path('commerce-pwa.js'));
    }

    public function test_the_manifest_carries_the_shop_and_stays_inside_it(): void
    {
        $id = (string) $this->shop->public_id;
        $base = '/store/'.$id;
        $response = $this->get(route('commerce.storefront.app.manifest', $id))->assertOk();

        $this->assertStringStartsWith('application/manifest+json', (string) $response->headers->get('Content-Type'));
        $manifest = $response->json();
        $this->assertSame('Kenakata Online', $manifest['name']);
        $this->assertSame('#1d4ed8', $manifest['theme_color']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame($base, $manifest['scope']);
        $this->assertStringStartsWith($base, $manifest['start_url']);
        foreach ([...$manifest['icons'], ...$manifest['shortcuts']] as $row) {
            $this->assertStringStartsWith($base.'/', $row['src'] ?? $row['url'], 'every address of the app is the shop\'s own');
        }

        $icon = $this->get(route('commerce.storefront.app.icon', $id))->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $icon->headers->get('Content-Type'));
        $this->assertStringContainsString('fill="#1d4ed8"', (string) $icon->getContent());
        $this->assertStringContainsString('>K</text>', (string) $icon->getContent());
    }

    public function test_the_worker_keeps_only_the_offline_page_and_never_the_buyers_own_pages(): void
    {
        $id = (string) $this->shop->public_id;
        $base = '/store/'.$id;
        $worker = $this->get(route('commerce.storefront.app.worker', $id))->assertOk();

        $this->assertStringStartsWith('application/javascript', (string) $worker->headers->get('Content-Type'));
        $this->assertSame($base, $worker->headers->get('Service-Worker-Allowed'));
        $js = (string) $worker->getContent();
        $this->assertStringNotContainsString('__', $js, 'every placeholder is filled');
        $this->assertStringContainsString("var CACHE = '".ShopAppController::VERSION.'-'.$id."';", $js);
        $this->assertStringContainsString("var OFFLINE = '".$base."/offline';", $js);
        $this->assertStringContainsString('account|login|checkout|logout', $js, 'the buyer\'s own pages are never answered from the phone');
        $this->assertSame(1, substr_count($js, 'cache.add('), 'the offline page is the only thing kept');
        $this->assertStringNotContainsString('cache.put(', $js);

        $this->get(route('commerce.storefront.app.offline', $id))->assertOk()->assertSee('data-offline', false);
    }

    public function test_a_shop_that_is_not_live_has_no_app(): void
    {
        $this->shop->forceFill(['status' => StorefrontStatus::DRAFT])->save();
        $id = (string) $this->shop->public_id;

        foreach (['manifest', 'icon', 'worker', 'offline'] as $part) {
            $this->get(route('commerce.storefront.app.'.$part, $id))->assertNotFound();
        }
    }

    public function test_an_order_page_does_not_register_the_shop_app(): void
    {
        $layout = (string) file_get_contents(base_path('app/Modules/Commerce/Resources/views/storefront/layout.blade.php'));
        $block = substr($layout, (int) strpos($layout, '@unless (isset($order))', (int) strpos($layout, 'D1 —')));

        $this->assertStringContainsString('rel="manifest"', substr($block, 0, (int) strpos($block, '@endunless')),
            'the manifest and the worker sit inside the "not an order page" block - /pay/<token> is outside the shop\'s scope');
    }
}
