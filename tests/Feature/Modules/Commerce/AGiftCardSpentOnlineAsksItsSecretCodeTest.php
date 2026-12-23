<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⛔ অনলাইনে কার্ডে পরিশোধ গোপন কোড চায় — নিরাপত্তা নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ ([[GiftCardService::assertPin()]])।
 *
 * কাউন্টারে গোপন কোড-ওয়ালা কার্ড কোড ছাড়া চলে না, অথচ পরিশোধের পাতায় কেবল নম্বরেই খরচ হত: যে নম্বরটা দেখেছে (ছাপা কার্ড, ছবি)
 * সে-ই কার্ডের টাকা খরচ করতে পারত। দাবি: কোড ছাড়া আর ভুল কোডে থামে, কিছু খরচ হয় না; পাঁচ ভুলে তালা — তখন ঠিক কোডও চলে না;
 * ঠিক কোডে চলে; ⓘ গোপন কোড ছাড়া কার্ড আগের মতোই।
 */
final class AGiftCardSpentOnlineAsksItsSecretCodeTest extends TestCase
{
    use HasABankLeaf;
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

    private int $cashId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('pos.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBG', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBG', 'name_en' => 'Web Gift', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->cashId = (int) $this->aBankLeaf()->id; // ⓘ a bank account — each sale below gives its transaction number (bank reference rule)
        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        // ⓘ সীমা ক্রেতা বানানোর পরে — নতুন ক্রেতা সীমা নিয়ে জন্মান না (শূন্য মানে শূন্য), আগে বসালে তাঁর সীমা ০ থাকত (ch1, 20 Dec 2026)
        Customer::query()->update(['credit_limit' => '1000000000']);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_a_card_with_a_secret_code_is_not_spent_online_without_it_and_five_wrong_codes_lock_it(): void
    {
        $order = $this->order(2);
        $cards = app(GiftCardService::class);
        $card = $cards->sell('100', $this->cashId, null, null, null, 'GCPIN8801');
        $pin = $cards->issuePin($card);

        $this->fromIp()->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code]])
            ->assertSessionHasErrors('gift_card.pin');
        $this->assertSame(0, OrderGiftCard::query()->count(), '⛔ গোপন কোড ছাড়াই অনলাইনে কার্ডের টাকা খরচ হলো।');
        $this->assertSame(0, bccomp('100', (string) $card->fresh()->balance, 4));

        $wrong = $pin === '000000' ? '111111' : '000000';
        foreach (range(1, GiftCardService::PIN_TRIES) as $i) {
            $this->fromIp()->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code, 'pin' => $wrong]])
                ->assertSessionHasErrors('gift_card.pin');
        }
        $this->fromIp()->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code, 'pin' => $pin]])
            ->assertSessionHasErrors(['gift_card.pin' => __('pos::gift.pin_locked')]);
        $this->assertSame(0, OrderGiftCard::query()->count(), '⛔ পাঁচ ভুলের পরেও তালা পড়ল না।');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail()); // ⓘ কার্ড বেচে দোকান, অতিথি নয়
        $other = $cards->sell('50', $this->cashId, null, null, null, 'GCPIN8802');
        $otherPin = $cards->issuePin($other);
        $this->fromIp()->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $other->code, 'pin' => $otherPin]])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp('50', (string) OrderGiftCard::query()->sole()->amount, 4), 'ঠিক কোডে কার্ড চলে না — দাবির ভিত্তি নেই।');
    }

    public function test_a_card_without_a_secret_code_still_pays_by_its_number(): void
    {
        $order = $this->order(2);
        $card = app(GiftCardService::class)->sell('40', $this->cashId, null, null, null, 'GCPIN8803');

        $this->fromIp()->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code]])->assertSessionHasNoErrors();
        $this->assertSame(1, OrderGiftCard::query()->count());
    }

    /**
     * ⓘ পরিশোধের দরজার নিজের সীমা আছে (IP প্রতি মিনিটে ৫, `commerce.pay.gift`) — প্রতিটা চেষ্টা আলাদা IP থেকে, যাতে দাবিটা
     *   কার্ডের নিজের গোনা দেখে (অনেক IP থেকে অনুমান করা ঠিক এটাই)।
     * ⚠️ অতিথি হিসেবে — লগইন থাকলে সীমা IP নয়, মানুষ ধরে গোনে (Laravel throttle), আর পাতাটা ক্রেতা খোলেন অতিথি হয়েই
     *   (sc7: মালিক লগইন থাকায় ছয় নম্বর চেষ্টা ৪২৯)।
     */
    private function fromIp(): self
    {
        $this->app['auth']->forgetGuards();
        $this->ip = ($this->ip ?? 0) + 1;

        return $this->withServerVariables(['REMOTE_ADDR' => '10.9.0.'.$this->ip]);
    }

    private ?int $ip = null;

    private function order(int $qty): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => $this->buyer->id, 'fulfilment' => 'pickup', 'pickup_branch_id' => $this->shop->branch_id, 'pay_mode' => OnlineOrder::COD,
        ], [['product_id' => $this->tea->id, 'qty' => (string) $qty]]);
    }
}
