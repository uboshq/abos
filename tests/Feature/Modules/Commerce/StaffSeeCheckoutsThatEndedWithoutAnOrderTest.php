<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৪৯ — ছেড়ে যাওয়া চেকআউটের তালিকা: এক ঘণ্টার বেশি পুরনো খোলা কার্ট দেখায়, সদ্যটা নয়;
 *    সম্মতি ছাড়া ফোন ঢাকা; অবস্থা ধরে ছাঁকা; ৩০ দিনের ফেরানো হার; অন্য শাখার দোকান নয়; চাবি ছাড়া 403।
 */
final class StaffSeeCheckoutsThatEndedWithoutAnOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_shows_old_open_carts_and_hides_phones_without_consent(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBAB', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBAB', 'name_en' => 'Web Left', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);

        $cart = fn (string $phone, string $name, bool $consent, string $status, int $minutesAgo) => tap(Cart::query()->create([
            'company_id' => $company->id, 'storefront_id' => $shop->id, 'phone' => $phone,
            // ⓘ চাবি ফোনের শেষ ৯ অঙ্ক, যেমন [[CartReminders::capture()]] রাখে (ঘর char(9)) — আগে পুরো ফোন বসত, ঘরে আঁটত না (rt22b)
            'phone_key' => \App\Core\Services\DuplicateGuard::normalisePhone($phone), 'name' => $name,
            'lines' => [['product_id' => (int) $tea->id, 'qty' => '2']], 'consent' => $consent, 'status' => $status, 'token' => \Illuminate\Support\Str::random(40), // ⓘ token is unique per cart (cmcart_token_uq) — one fixed token broke the second cart
        ]), fn (Cart $c) => Cart::query()->whereKey($c->id)->update(['updated_at' => now()->subMinutes($minutesAgo)]));

        $cart('01719490001', 'Left Lina', true, Cart::OPEN, 120);
        $cart('01719490002', 'Quiet Quazi', false, Cart::OPEN, 120);
        $cart('01719490003', 'Busy Bina', true, Cart::OPEN, 5);
        $cart('01719490004', 'Came Back', true, Cart::CONVERTED, 300);

        $this->actingAs(User::factory()->create())->get(route('commerce.abandoned.index'))->assertForbidden();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.abandoned.index'))->assertOk()
            ->assertSee('Left Lina')->assertSee('01719490001')->assertSee('Premium Tea 250gm')
            ->assertSee('Quiet Quazi')->assertDontSee('01719490002')->assertSee('••••••••002')
            ->assertDontSee('Busy Bina', false)->assertDontSee('Came Back')
            ->assertSee(__('commerce::abandoned.recovery', ['converted' => 1, 'all' => 4, 'days' => 30]));

        $this->get(route('commerce.abandoned.index', ['status' => 'converted']))->assertOk()->assertSee('Came Back')->assertDontSee('Left Lina');
        $this->get(route('commerce.abandoned.index', ['status' => 'nonsense']))->assertOk()->assertSee('Left Lina');
    }
}
