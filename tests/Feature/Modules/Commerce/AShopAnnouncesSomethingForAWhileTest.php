<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\ShopNotice;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ২৩ — দোকানের ঘোষণার পট্টি: সময় হলে দেখায়, নামালে যায়।
 * ⛔ শেষ শুরুর আগে নয়; লিংক কেবল https; ভবিষ্যতের ঘোষণা এখন নয়; চাবি ছাড়া নয়।
 */
final class AShopAnnouncesSomethingForAWhileTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_announcement_shows_in_its_window_and_goes_when_taken_down(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $list = PriceList::query()->create(['code' => 'TWEBSN', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBSN', 'name_en' => 'Web Notice', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $this->actingAs($owner);
        $this->get(route('commerce.shop_notice.index'))->assertOk();
        $this->post(route('commerce.shop_notice.store'), ['storefront_id' => $shop->id, 'text_en' => 'Bad', 'tone' => 'info',
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'), 'ends_at' => now()->format('Y-m-d\TH:i')])->assertSessionHasErrors('ends_at');
        $this->post(route('commerce.shop_notice.store'), ['storefront_id' => $shop->id, 'text_en' => 'Bad link', 'tone' => 'info',
            'link_url' => 'http://example.com/x'])->assertSessionHasErrors('link_url');
        $this->post(route('commerce.shop_notice.store'), ['storefront_id' => $shop->id, 'text_en' => 'Later sale', 'tone' => 'success',
            'starts_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->post(route('commerce.shop_notice.store'), ['storefront_id' => $shop->id, 'text_en' => 'Free delivery tonight', 'tone' => 'success',
            'link_url' => 'https://example.com/offer', 'ends_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()
            ->assertSee('Free delivery tonight')->assertSee('https://example.com/offer', false)->assertSee('noopener nofollow', false)
            ->assertDontSee('Later sale');

        // ⛔ চাবি ছাড়া নামানো নয়
        $notice = ShopNotice::query()->where('text_en', 'Free delivery tonight')->sole();
        $this->actingAs(User::factory()->create())->delete(route('commerce.shop_notice.destroy', $notice))->assertForbidden();

        $this->actingAs($owner)->delete(route('commerce.shop_notice.destroy', $notice))->assertRedirect();
        auth()->logout();
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertDontSee('Free delivery tonight');
    }
}
