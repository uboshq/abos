<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৪৪ — কর্মী অর্ডারে ট্যাগ বসান/মোছেন (চাবি লাগে), ভুল ট্যাগ ফেরত; তালিকা ট্যাগ ধরে ছাঁকা যায়।
 */
final class StaffTagOrdersAndFilterTheListByTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_tags_are_kept_cleaned_and_filter_the_list(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBTG', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBTG', 'name_en' => 'Web Tags', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        foreach (['Tagged Tanvir' => '01719150001', 'Plain Parvin' => '01719150002'] as $name => $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => $name, 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$tagged, $plain] = OnlineOrder::query()->orderBy('id')->get()->all();

        $this->actingAs(User::factory()->create())->put(route('commerce.order.tags', $tagged), ['tags' => 'urgent'])->assertForbidden();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->put(route('commerce.order.tags', $tagged), ['tags' => 'urgent, <script>'])->assertSessionHasErrors('tags');
        $this->assertNull($tagged->fresh()->tags);

        // ⓘ ফাঁকা আর একই ট্যাগ বাদ, প্রথম লেখা রূপ থাকে
        $this->put(route('commerce.order.tags', $tagged), ['tags' => ' urgent ,  big  buyer, Urgent,, '])->assertSessionHasNoErrors();
        $this->assertSame(['urgent', 'big buyer'], $tagged->fresh()->tags);

        $this->get(route('commerce.order.show', $tagged))->assertOk()->assertSee(route('commerce.order.index', ['tag' => 'urgent']), false);

        $this->get(route('commerce.order.index', ['tag' => 'urgent']))->assertOk()->assertSee('data-tag-filter', false)
            ->assertSee('Tagged Tanvir')->assertDontSee('Plain Parvin');

        // ⓘ রিভিউ (abos-64) — এক রূপে (ছোট হাতের) রাখা, ছাঁকনিতে বড়-ছোট মেলে
        $this->put(route('commerce.order.tags', $tagged), ['tags' => 'VIP, Urgent'])->assertSessionHasNoErrors();
        $this->assertSame(['vip', 'urgent'], $tagged->fresh()->tags);
        $this->get(route('commerce.order.index', ['tag' => 'Vip']))->assertOk()->assertSee('Tagged Tanvir')->assertDontSee('Plain Parvin');

        // ⓘ Flow-এর ট্যাগ একই নিয়মে: অচল চিহ্ন বাদ, তালায়; আগের অচল ট্যাগ ফর্মে পরিষ্কার হয়ে আসে, কর্মী সেভ করতে পারেন
        $this->assertTrue(app(\App\Modules\Commerce\Services\OrderTags::class)->add($plain, 'COD!'));
        $this->assertSame(['cod'], $plain->fresh()->tags);
        $this->assertFalse(app(\App\Modules\Commerce\Services\OrderTags::class)->add($plain, 'cod'), 'একই ট্যাগ একবার');
        $plain->forceFill(['tags' => ['Old: Tag!']])->save();
        $this->get(route('commerce.order.show', $plain))->assertOk()->assertSee('value="old tag"', false);
        $this->put(route('commerce.order.tags', $plain), ['tags' => \App\Modules\Commerce\Services\OrderTags::shown($plain->fresh()->tags)])->assertSessionHasNoErrors();
        $this->assertSame(['old tag'], $plain->fresh()->tags);
        $plain->forceFill(['tags' => null])->save();

        // ⓘ খালি = সব মোছে
        $this->put(route('commerce.order.tags', $tagged), ['tags' => ''])->assertSessionHasNoErrors();
        $this->assertNull($tagged->fresh()->tags);
        $this->assertNull($plain->fresh()->tags);
    }
}
