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
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ২৮ — তালিকা থেকে অনেক অর্ডার একসাথে তৈরি বা হাতে দেওয়া।
 * ⛔ প্রতিটা ইঞ্জিনের পথে, নিজের লেনদেনে; ভুল ধাপেরটা কারণসহ ফেরে, বাকিগুলো থামে না; অচেনা বা অন্য শাখার গোনা হয়; চাবি ছাড়া নয়।
 */
final class ManyOrdersMoveOnTogetherFromTheListTest extends TestCase
{
    use RefreshDatabase;

    public function test_picked_orders_move_on_and_the_ones_that_cannot_say_why(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBBK', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBBK', 'name_en' => 'Web Bulk', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        foreach (['01719900011', '01719900012', '01719900013'] as $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => 'Bulk Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$a, $b, $c] = OnlineOrder::query()->orderBy('id')->get()->all();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $this->get(route('commerce.order.index'))->assertOk()->assertSee('form="order-bulk"', false);

        $this->post(route('commerce.order.bulk'), ['action' => 'ready', 'ids' => [$a->public_id, $b->public_id]])->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::READY, $a->fresh()->status);
        $this->assertSame(OnlineOrderStatus::READY, $b->fresh()->status);
        $this->assertSame(OnlineOrderStatus::PLACED, $c->fresh()->status);

        // ⓘ c এখনো তৈরি নয় — হাতে দেওয়া যায় না, কিন্তু a থামে না; অচেনা নম্বর "পাওয়া যায়নি"
        $this->post(route('commerce.order.bulk'), ['action' => 'hand_over', 'ids' => [$a->public_id, $c->public_id, (string) Str::uuid()]])
            ->assertSessionHas('bulk_failed', fn ($failed) => count($failed) === 2);
        $this->assertSame(OnlineOrderStatus::HANDED_OVER, $a->fresh()->status);
        $this->assertSame(OnlineOrderStatus::PLACED, $c->fresh()->status);

        // ⛔ কাজ ছাড়া, বা একশোর বেশি, নয়
        $this->post(route('commerce.order.bulk'), ['action' => 'cancel', 'ids' => [$c->public_id]])->assertSessionHasErrors('action');
        $this->post(route('commerce.order.bulk'), ['action' => 'ready', 'ids' => array_map(fn () => (string) Str::uuid(), range(1, 101))])->assertSessionHasErrors('ids');

        // ⛔ চাবি ছাড়া নয়
        $this->actingAs(User::factory()->create())->post(route('commerce.order.bulk'), ['action' => 'ready', 'ids' => [$c->public_id]])->assertForbidden();
        $this->assertSame(OnlineOrderStatus::PLACED, $c->fresh()->status);
    }
}
