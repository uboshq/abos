<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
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
 * ⭐ গ্যাপ ৩৬ — ক্রেতা নিজের তথ্য নামান: কেবল নিজের অর্ডার; ভেতরের ঘর (ঝুঁকি, ট্যাগ, লিংকের গোপন অংশ) নয়; লগইন ছাড়া নয়।
 */
final class ABuyerDownloadsOnlyTheirOwnDataTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    public function test_the_file_has_my_orders_only_and_no_inside_fields(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBMD', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBMD', 'name_en' => 'Web My Data', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $tea->id, 'published' => true]);

        foreach (['01719600001' => 'Mine please', '01719600002' => 'Someone else'] as $phone => $note) {
            $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Data Buyer', 'phone' => $phone, 'fulfilment' => 'pickup',
                'pay_mode' => 'cod', 'note' => $note, 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        $mine = OnlineOrder::query()->orderBy('id')->firstOrFail();
        $mine->update(['tags' => ['vip-watch'], 'risk_score' => 77]);

        // ⓘ লগইন ছাড়া — লগইনের পাতায়/নিষেধ, ফাইল নয়
        $this->get(route('commerce.account.data', $this->shop->public_id))->assertStatus(403);

        $this->logInAs('01719600001');
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('data-my-data', false);

        $response = $this->get(route('commerce.account.data', $this->shop->public_id))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));

        $body = (string) $response->getContent();
        $this->assertStringContainsString('Mine please', $body);
        $this->assertStringNotContainsString('Someone else', $body);
        foreach (['vip-watch', 'risk_score', (string) $mine->pay_token, 'pay_token', 'pickup_code', 'held_by'] as $inside) {
            $this->assertStringNotContainsString($inside, $body);
        }
        $this->assertCount(1, $response->json('orders'));

        // ⛔ রিভিউ — কর্মী বাতিল করলে তাঁর লেখা কারণ নয়; কর্মীর হাতের অর্ডারের নোট নয়
        $mine->update(['status' => \App\Modules\Commerce\Support\OnlineOrderStatus::CANCELLED, 'cancel_reason' => 'Fraud suspected by staff']);
        /*
         * ⓘ কর্মীর হাতের অর্ডার — আসল পথে বসানো, তারপর কর্মীর চ্যানেল আর নোট: প্রতিটা অনলাইন অর্ডারের নিজের বিক্রয় আদেশ থাকে
         *   (sales_order_id NOT NULL, অনন্য); আগে সারিটা হাতে বানানো হত আদেশ ছাড়া, ডেটাবেস ফেরাত (rt22b)
         */
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Data Buyer', 'phone' => '01719600001', 'fulfilment' => 'pickup',
            'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        OnlineOrder::query()->latest('id')->firstOrFail()->forceFill(['channel' => 'manual', 'note' => 'Staff only remark'])->save();
        $body = (string) $this->get(route('commerce.account.data', $this->shop->public_id))->assertOk()->getContent();
        $this->assertStringNotContainsString('Fraud suspected', $body);
        $this->assertStringContainsString(__('commerce::buyer_cancel.by_shop'), $body);
        $this->assertStringNotContainsString('Staff only remark', $body);
        $this->assertStringContainsString('Mine please', $body, 'ক্রেতার নিজের চেকআউটের নোট থাকে');
    }

    private function logInAs(string $phone): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => $phone])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => $phone, 'code' => $m[1]])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id));
    }
}
