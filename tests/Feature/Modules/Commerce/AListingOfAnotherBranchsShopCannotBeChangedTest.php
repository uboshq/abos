<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ হেডারে বাছা শাখার বাইরের দোকানের পণ্য — প্রকাশ/অপ্রকাশ বদলানো (404) বা নতুন পণ্য তোলা যায় না
 *    (abos-64-এর চোখে পড়া, E9 মার্জের সময় সারানো)।
 */
final class AListingOfAnotherBranchsShopCannotBeChangedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_listing_of_a_shop_outside_the_picked_branch_is_not_touched(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $mms = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        $ntk = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'NTK')->firstOrFail();
        CompanyContext::set($company->id, $mms->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $ntkShop = Storefront::query()->create(['code' => 'WBNTK9', 'name_en' => 'NTK', 'branch_id' => $ntk->id, 'status' => StorefrontStatus::LIVE,
            'default_locale' => 'en', 'currency' => 'BDT']);
        $listing = StorefrontProduct::query()->create(['storefront_id' => $ntkShop->id, 'product_id' => $tea->id, 'published' => true]);

        $this->actingAs($owner)->post(route('branch.switch'), ['branch_id' => (string) $mms->id])->assertRedirect();
        $owner = $owner->fresh();
        CompanyContext::set($company->id, $owner->current_branch_id);
        app(DataScope::class)->forget();
        $this->app->forgetScopedInstances();
        $this->actingAs($owner);

        $this->put(route('commerce.listing.update', $listing), [])->assertNotFound();
        $this->assertTrue((bool) $listing->fresh()->published, '⛔ অন্য শাখার পণ্য অপ্রকাশিত হয়ে গেল');

        $other = Product::query()->whereKeyNot($tea->id)->orderBy('id')->firstOrFail();
        $this->post(route('commerce.listing.store'), ['storefront_id' => $ntkShop->id, 'product_id' => $other->id])->assertSessionHasErrors('storefront_id');
        $this->assertFalse(StorefrontProduct::query()->where('storefront_id', $ntkShop->id)->where('product_id', $other->id)->exists());
    }
}
