<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\CodBlock;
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
 * ⭐ গ্যাপ ২১ — এক ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ: চেকআউট ফেরে, তুলে দিলে আবার চলে।
 * ⛔ কারণ ছাড়া নয়; অন্য শাখার/অচেনা কোড নয়; চাবি ছাড়া নয়; এক গ্রাহকে একটাই চালু বন্ধ।
 */
final class ABuyerWithACodBlockMustPayFirstTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_blocked_buyer_cannot_order_cash_on_delivery_until_lifted(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBCB', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBCB', 'name_en' => 'Web COD', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $checkout = fn () => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Risky Buyer', 'phone' => '01719800001', 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']]);

        // ⓘ প্রথম অর্ডার চলে — গ্রাহক তৈরি হয়
        $checkout()->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineOrder::query()->count());
        $customer = OnlineOrder::query()->sole()->customer;
        $this->assertNotNull($customer);

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $this->get(route('commerce.cod_block.index'))->assertOk();
        // ⛔ কারণ ছাড়া নয়, অচেনা কোড নয়
        $this->post(route('commerce.cod_block.store'), ['customer_code' => $customer->code, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('commerce.cod_block.store'), ['customer_code' => 'NO-SUCH-CODE', 'reason' => 'x'])->assertSessionHasErrors('customer_code');
        // ⛔ চাবি ছাড়া নয়
        $this->actingAs(User::factory()->create())->post(route('commerce.cod_block.store'), ['customer_code' => $customer->code, 'reason' => 'x'])->assertForbidden();

        $this->actingAs($owner)->post(route('commerce.cod_block.store'), ['customer_code' => $customer->code, 'reason' => 'Refused three parcels'])->assertSessionHasNoErrors();
        // ⓘ আবার বসালেও একটাই চালু
        $this->post(route('commerce.cod_block.store'), ['customer_code' => $customer->code, 'reason' => 'Again'])->assertSessionHasNoErrors();
        $this->assertSame(1, CodBlock::query()->where('is_active', true)->count());
        // ⓘ নতুন কারণটাই থাকে
        $this->assertSame('Again', CodBlock::query()->where('is_active', true)->value('reason'));
        $this->get(route('commerce.cod_block.index'))->assertOk()->assertSee('Again');
        auth()->logout();

        $checkout()->assertSessionHasErrors('pay_mode');
        $this->assertSame(1, OnlineOrder::query()->count());

        $block = CodBlock::query()->where('is_active', true)->sole();
        $this->actingAs($owner)->delete(route('commerce.cod_block.destroy', $block))->assertRedirect();
        auth()->logout();
        $checkout()->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());
    }
}
