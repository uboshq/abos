<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ E10 (7 Jan 2028) — পিকআপের পাতা: শাখার ঠিকানা আর ফোন শাখার নিজের ঘর থেকে, দোকানের খোলার সময় আর কথা, স্থানাঙ্ক থাকলে ম্যাপের লিংক
 *    (কেবল লিংক); নিচে একই কোম্পানির অন্য চালু দোকান — খসড়া দোকান নয়; চেকআউটের পিকআপের পাশে লিংক; ফর্মে স্থানাঙ্ক দুটোই বা কোনোটাই নয়।
 */
final class APickupPageShowsWhereToCollectAndTheOtherShopsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_shows_the_branch_hours_map_and_only_live_sister_shops(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $mms = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        $ntk = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'NTK')->firstOrFail();
        CompanyContext::set($company->id, $mms->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        $mms->forceFill(['address_en' => '12 Mymensingh Road', 'phone' => '01719900010'])->save();
        $ntk->forceFill(['address_en' => '7 Netrokona Bazar'])->save();

        $shop = Storefront::query()->create(['code' => 'WEBP', 'name_en' => 'Web Pickup', 'branch_id' => $mms->id, 'status' => StorefrontStatus::LIVE,
            'default_locale' => 'en', 'currency' => 'BDT', 'pickup_hours' => 'Sat-Thu 10:00-20:00', 'pickup_lat' => '24.7471000', 'pickup_lng' => '90.4203000']);
        Storefront::query()->create(['code' => 'WEBPN', 'name_en' => 'Netrokona Shop', 'branch_id' => $ntk->id, 'status' => StorefrontStatus::LIVE,
            'default_locale' => 'en', 'currency' => 'BDT']);
        Storefront::query()->create(['code' => 'WEBPD', 'name_en' => 'Draft Shop', 'branch_id' => $ntk->id, 'status' => StorefrontStatus::DRAFT,
            'default_locale' => 'en', 'currency' => 'BDT']);

        $this->get(route('commerce.storefront.pickups', $shop->public_id))->assertOk()
            ->assertSee('12 Mymensingh Road')->assertSee('tel:01719900010', false)->assertSee('Sat-Thu 10:00-20:00')
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=24.7471%2C90.4203', false)
            ->assertSee('Netrokona Shop')->assertSee('7 Netrokona Bazar')->assertDontSee('Draft Shop')
            ->assertDontSee('<iframe', false);

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee(route('commerce.storefront.pickups', $shop->public_id), false);

        // ⓘ স্থানাঙ্ক দুটোই বা কোনোটাই নয়
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $base = ['code' => 'WEBP', 'name_en' => 'Web Pickup', 'default_locale' => 'en', 'currency' => 'BDT'];
        $this->actingAs($owner)->put(route('commerce.shop.update', $shop), $base + ['pickup_lat' => '24.7'])->assertSessionHasErrors('pickup_lng');
        $this->put(route('commerce.shop.update', $shop), $base + ['pickup_lat' => '124', 'pickup_lng' => '90'])->assertSessionHasErrors('pickup_lat');
        $this->put(route('commerce.shop.update', $shop), $base + ['pickup_hours' => 'Daily 9-9', 'pickup_lat' => '', 'pickup_lng' => ''])->assertSessionHasNoErrors();
        $this->assertNull($shop->fresh()->mapLink());
    }
}
