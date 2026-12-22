<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\BuyerAddress;
use App\Modules\Commerce\Models\BuyerCode;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\BuyerLogins;
use App\Modules\Commerce\Support\ShopPriceLists;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D5খ (22 Dec 2026) — ক্রেতার লগইন ফোনের কোডে:
 *    চেনা ফোনেই SMS, অচেনায় উত্তর একই কিন্তু SMS নেই; ভুল কোড / 5 ভুল / মেয়াদ শেষ / দ্বিতীয়বার — সব না;
 *    লগইনে নিজের পাতা, অন্যের ঠিকানা 404, লগআউটে বাইরে।
 */
final class AWebBuyerLogsInWithACodeAndSeesOnlyTheirOwnTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Customer $buyer;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $list = ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEBL', 'name_en' => 'Web', 'is_active' => true]));
        $this->shop = Storefront::query()->create(['code' => 'WEBL', 'name_en' => 'Web Login', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        // ⓘ the checkout part (name, phone, address) shows only when something is on the shelf — one tea, so the prefill has a form to sit in
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '50', 'valid_from' => now()->subDay()->toDateString()]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $tea->id, 'published' => true]);

        [$this->buyer, $this->other] = $this->branchCustomers((int) $branch->id, 2);
        $this->buyer->forceFill(['phone' => '01719000001'])->save();
        $this->other->forceFill(['phone' => '01719000002'])->save();
    }

    public function test_a_known_phone_gets_the_code_by_sms_and_an_unknown_one_the_same_answer_without_sms(): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719000001'])
            ->assertRedirect(route('commerce.account.login', $this->shop->public_id))->assertSessionHas('saved');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_login')->count());

        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01799999999'])
            ->assertRedirect(route('commerce.account.login', $this->shop->public_id))->assertSessionHas('saved');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_login')->count(), 'অচেনা ফোনে SMS যায় না');
        $this->assertSame(2, BuyerCode::query()->count(), 'উত্তর একই — সারি দুটোতেই');

        // ⓘ কোড সারিতে কেবল HMAC — SMS-এর কোড সারিতে খোলা নেই
        $code = $this->codeFromSms();
        $this->assertFalse(BuyerCode::query()->where('code_hash', $code)->exists());
    }

    public function test_the_right_code_logs_in_once_and_the_account_shows_only_own_addresses(): void
    {
        BuyerAddress::query()->create(['company_id' => CompanyContext::id(), 'customer_id' => $this->other->id, 'label' => 'OtherHome',
            'name' => 'Other', 'phone' => '01719000002', 'address' => 'Somewhere else', 'is_default' => true]);

        $code = $this->askCode();
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719000001', 'code' => $code])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id));

        $this->post(route('commerce.account.address.store', $this->shop->public_id), ['label' => 'MyHome', 'name' => 'Me', 'phone' => '01719000001',
            'address' => 'Road 1', 'area' => 'Mirpur'])->assertSessionHasNoErrors();
        $mine = BuyerAddress::query()->where('customer_id', $this->buyer->id)->firstOrFail();
        $this->assertTrue((bool) $mine->is_default, 'প্রথম ঠিকানা নিজেই মূল');

        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('MyHome')->assertDontSee('OtherHome');

        // ⛔ অন্যের ঠিকানা মোছা যায় না
        $theirs = BuyerAddress::query()->where('customer_id', $this->other->id)->firstOrFail();
        $this->delete(route('commerce.account.address.destroy', [$this->shop->public_id, $theirs->id]))->assertNotFound();
        $this->assertModelExists($theirs);

        // ⓘ চেকআউটে নিজের মূল ঠিকানা আগে থেকে বসানো
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('Road 1');

        $this->delete(route('commerce.account.address.destroy', [$this->shop->public_id, $mine->id]))->assertRedirect();
        $this->assertModelMissing($mine);

        // ⛔ লগআউটের পর বাইরে
        $this->post(route('commerce.account.logout', $this->shop->public_id))->assertRedirect(route('commerce.storefront.show', $this->shop->public_id));
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertRedirect(route('commerce.account.login', $this->shop->public_id));
        $this->post(route('commerce.account.address.store', $this->shop->public_id), ['label' => 'X', 'name' => 'X', 'phone' => '1', 'address' => 'X'])->assertForbidden();

        // ⛔ একই কোড দ্বিতীয়বার চলে না
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719000001', 'code' => $code])->assertSessionHasErrors('code');
    }

    public function test_a_wrong_code_five_tries_and_an_old_code_do_not_log_in(): void
    {
        $code = $this->askCode();
        $wrong = $code === '123456' ? '654321' : '123456';

        for ($i = 0; $i < BuyerLogins::TRIES; $i++) {
            $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719000001', 'code' => $wrong])->assertSessionHasErrors('code');
        }

        // ⛔ 5 ভুলের পর ঠিক কোডও না
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719000001', 'code' => $code])->assertSessionHasErrors('code');
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertRedirect(route('commerce.account.login', $this->shop->public_id));

        // ⛔ মেয়াদ শেষের কোড না
        $fresh = $this->askCode();
        $this->travel(BuyerLogins::MINUTES + 1)->minutes();
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719000001', 'code' => $fresh])->assertSessionHasErrors('code');
    }

    public function test_no_more_than_three_codes_in_fifteen_minutes(): void
    {
        for ($i = 0; $i < BuyerLogins::CODES_PER_WINDOW; $i++) {
            $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719000001'])->assertSessionHasNoErrors();
        }

        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719000001'])->assertSessionHasErrors('phone');
        $this->assertSame(BuyerLogins::CODES_PER_WINDOW, SmsOutbox::query()->where('source', 'commerce_login')->count());
    }

    public function test_a_buyer_of_this_shop_is_not_logged_in_at_another_shop(): void
    {
        $code = $this->askCode();
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719000001', 'code' => $code]);

        $second = Storefront::query()->create(['code' => 'WEBL2', 'name_en' => 'Second', 'branch_id' => $this->shop->branch_id,
            'price_list_id' => $this->shop->price_list_id, 'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);

        $this->get(route('commerce.account.show', $second->public_id))->assertRedirect(route('commerce.account.login', $second->public_id));
    }

    private function askCode(): string
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719000001'])->assertSessionHasNoErrors();

        return $this->codeFromSms();
    }

    private function codeFromSms(): string
    {
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m), 'SMS-এ 6 অঙ্কের কোড');

        return $m[1];
    }
}
