<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\ContentPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৭৩ — দোকানের নীতির পাতা (ফেরত, গোপনীয়তা) পাদটীকায় আর দোকানের JSON-LD-তে; কেবল প্রকাশিত আর পাদটীকায় রাখা, কেবল এই দোকানের।
 */
final class AShopsPolicyPagesShowInTheFooterAndForSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_pages_reach_the_footer_and_the_store_json_ld(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $list = PriceList::query()->create(['code' => 'TWEBPL', 'name_en' => 'Web', 'is_active' => true]);
        $make = fn (string $code) => Storefront::query()->create(['code' => $code, 'name_en' => 'Shop '.$code, 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop = $make('WEBPL');
        $other = $make('WEBPL2');
        $page = fn (Storefront $s, string $slug, string $title, bool $published, bool $footer) => ContentPage::query()->create(['storefront_id' => $s->id,
            'slug' => $slug, 'title_en' => $title, 'body_en' => 'Text', 'is_published' => $published, 'in_footer' => $footer, 'sort' => 0]);
        $page($shop, 'returns', 'Return Policy', true, true);
        $page($shop, 'privacy', 'Privacy Draft', false, true);
        $page($shop, 'about', 'About Not Footer', true, false);
        $page($other, 'terms', 'Other Shop Terms', true, true);

        $html = (string) $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()
            ->assertSee(route('commerce.storefront.page', [$shop->public_id, 'returns']), false)->getContent();
        $this->assertSame(1, preg_match('#<script type="application/ld\+json" data-shop-ld[^>]*>(.*?)</script>#s', $html, $m));
        $ld = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('OnlineStore', $ld['@type']);
        $this->assertSame('Shop WEBPL', $ld['name']);
        $this->assertSame('BDT', $ld['currenciesAccepted']);
        $this->assertSame(['Return Policy'], array_column($ld['subjectOf'], 'name'));
        $this->assertSame(route('commerce.storefront.page', [$shop->public_id, 'returns']), $ld['subjectOf'][0]['url']);
        $this->assertStringNotContainsString('Privacy Draft', $html);
        $this->assertStringNotContainsString('Other Shop Terms', $html);

        // ⓘ অন্য দোকানে কেবল তার নিজের পাতা
        $html2 = (string) $this->get(route('commerce.storefront.show', $other->public_id))->assertOk()->getContent();
        preg_match('#data-shop-ld[^>]*>(.*?)</script>#s', $html2, $m2);
        $this->assertSame(['Other Shop Terms'], array_column(json_decode($m2[1], true)['subjectOf'], 'name'));
    }
}
