<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OrderNote;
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
 * ⭐ গ্যাপ ২৬ — অর্ডারে কর্মীর ভেতরের নোট: অর্ডারের পাতায় দেখায়, ক্রেতার পেমেন্ট পাতায় কখনো নয়।
 * ⛔ খালি নয়; চাবি ছাড়া নয়; বদলানো বা মোছার পথ নেই।
 */
final class StaffLeaveNotesTheBuyerNeverSeesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_note_shows_to_staff_and_never_to_the_buyer(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBON', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBON', 'name_en' => 'Web Notes', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Note Buyer', 'phone' => '01719900001', 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->sole();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $this->post(route('commerce.order.notes.store', $order), ['body' => '   '])->assertSessionHasErrors('body');
        $this->post(route('commerce.order.notes.store', $order), ['body' => 'Buyer asked for evening hand-over'])->assertSessionHasNoErrors();
        $this->assertSame(1, OrderNote::query()->count());
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('Buyer asked for evening hand-over');

        // ⛔ চাবি ছাড়া নয়
        $this->actingAs(User::factory()->create())->post(route('commerce.order.notes.store', $order), ['body' => 'x'])->assertForbidden();

        // ⛔ ক্রেতার পাতায় কখনো নয়
        auth()->logout();
        $this->get(route('commerce.pay.show', $order->fresh()->pay_token))->assertOk()->assertDontSee('Buyer asked for evening hand-over');
    }
}
