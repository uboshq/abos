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
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Services\OrderGiftCards;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D5ঘ (23 Dec 2026) — অনলাইন অর্ডারে গিফট কার্ড / স্টোর ক্রেডিট, কাউন্টারের কার্ডের ইঞ্জিনে:
 *    বাকির বেশি নয়, ব্যালান্সের বেশি নয়, অন্যের স্টোর ক্রেডিট নয়; খাতায় ২১৫১ থেকে ক্রেতার অগ্রিমে;
 *    বাতিল হলে কর্মী কার্ডে ফেরত দেন — একবারই, খোলা অর্ডারে নয়; খুচরা বিক্রি বন্ধ থাকলে কার্ড চলে না।
 */
final class AGiftCardPaysAnOnlineOrderThroughTheCounterBooksTest extends TestCase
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

    public function test_a_card_pays_part_of_the_order_and_the_books_move_from_the_liability(): void
    {
        $order = $this->order(2);
        $card = app(GiftCardService::class)->sell('100', $this->cashId, null, null, null, 'GCWEB8701');
        $dueBefore = app(OnlinePayments::class)->due($order);

        $this->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code]])->assertSessionHasNoErrors();

        $row = OrderGiftCard::query()->sole();
        $this->assertSame(0, bccomp('100', (string) $row->amount, 4));
        $this->assertSame(0, bccomp(bcsub($dueBefore, '100', 4), app(OnlinePayments::class)->due($order->fresh()), 4));
        $card->refresh();
        $this->assertSame(GiftCard::USED, $card->status);
        $this->assertNotNull(GiftCardMove::query()->findOrFail($row->spend_move_id)->voucher_id, 'খাতায় ২১৫১ থেকে ক্রেতার অগ্রিমে');
        $this->assertSame('unpaid', $order->fresh()->payment_state);
    }

    public function test_a_bigger_card_takes_only_what_is_due_and_more_than_due_is_refused(): void
    {
        $order = $this->order(1);
        $due = app(OnlinePayments::class)->due($order);
        $card = app(GiftCardService::class)->sell('5000', $this->cashId, null, null, null, 'GCWEB8702');

        $this->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code, 'amount' => '4999']])
            ->assertSessionHasErrors('gift_card.amount');

        $this->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code]])->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp($due, (string) OrderGiftCard::query()->sole()->amount, 2));
        $this->assertSame('paid', $order->fresh()->payment_state);
        $this->assertSame(0, bccomp(bcsub('5000', $due, 2), (string) $card->fresh()->balance, 2), 'বাকিটা কার্ডেই');

        // ⛔ আর বাকি নেই
        $this->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code]])->assertSessionHasErrors('gift_card.code');
    }

    public function test_someone_elses_store_credit_and_a_switched_off_counter_are_refused(): void
    {
        $order = $this->order(1);
        // ⓘ শাখার ক্রেতা — ডেমো বীজের গ্রাহক কোম্পানি-জোড়া (branch_id null), তাই শাখায় খুঁজলে কেউ নেই; [[HasBranchCustomers]] (rt21v2/rt22b)
        $other = $this->branchCustomers((int) $this->buyer->branch_id, 2)[1];
        $credit = GiftCard::query()->create(['branch_id' => $this->buyer->branch_id, 'kind' => GiftCard::CREDIT, 'code' => '9999-0000-1111-2222',
            'customer_id' => $other->id, 'amount' => '50', 'balance' => '50', 'status' => GiftCard::ACTIVE]);

        $this->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $credit->code]])->assertSessionHasErrors('gift_card.code');
        $this->assertSame(0, OrderGiftCard::query()->count());

        app(SettingsService::class)->set('pos.enabled', false);
        $card = app(GiftCardService::class)->sell('50', $this->cashId, null, null, null, 'GCWEB8703');
        $this->assertFalse(app(OrderGiftCards::class)->isOn());
        $this->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code]])->assertSessionHasErrors('gift_card.code');
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertDontSee(__('commerce::payment.gift_use'));
    }

    public function test_a_cancelled_order_puts_the_money_back_on_the_card_once(): void
    {
        $order = $this->order(1);
        $card = app(GiftCardService::class)->sell('100', $this->cashId, null, null, null, 'GCWEB8704');
        $this->post(route('commerce.pay.gift', $order->pay_token), ['gift_card' => ['code' => $card->code]])->assertSessionHasNoErrors();
        $row = OrderGiftCard::query()->sole();

        // ⛔ খোলা অর্ডারে নয়
        $this->post(route('commerce.order.gift_restore', $row))->assertSessionHasErrors('gift_card.code');

        app(OnlineOrders::class)->cancel($order->fresh(), 'buyer changed mind');
        $this->post(route('commerce.order.gift_restore', $row))->assertSessionHasNoErrors();

        $this->assertNotNull($row->fresh()->restore_move_id);
        $this->assertSame(0, bccomp('100', (string) $card->fresh()->balance, 4));
        $this->assertSame(GiftCard::ACTIVE, $card->fresh()->status);

        // ⛔ দ্বিতীয়বার নয়
        $this->post(route('commerce.order.gift_restore', $row))->assertSessionHasErrors('gift_card.code');
        $this->assertSame(0, bccomp('100', (string) $card->fresh()->balance, 4));
    }

    private function order(int $qty): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => $this->buyer->id, 'fulfilment' => 'pickup', 'pickup_branch_id' => $this->shop->branch_id, 'pay_mode' => OnlineOrder::COD,
        ], [['product_id' => $this->tea->id, 'qty' => (string) $qty]]);
    }
}
