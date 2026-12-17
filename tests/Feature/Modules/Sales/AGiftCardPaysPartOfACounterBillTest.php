<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারে গিফট কার্ড দিয়ে বিলের একটা অংশ শোধ (মালিক, ১৮ ডিসেম্বর ২০২৬; [[GiftCardService::redeem()]])।
 *
 * হাতে: কার্ড ৳১,০০০; বিলে কার্ড থেকে ৳৩০০ → কার্ডে থাকে ৳৭০০; খাতায় ডেবিট ২১৫১ ৩০০ / ক্রেডিট ক্রেতার পাওনা ৩০০ (তাঁর নামে)।
 *
 * ভাঙার উপায়:
 * - `redeem()`-এ দুই খাত উল্টালে বা party না দিলে — খাতার পরীক্ষা লাল।
 * - ব্যালান্স না কমালে বা REDEEM সারি না বসালে — কার্ডের পরীক্ষা লাল।
 * - [[PosService]]-এ কার্ডের টাকা শোধে না গুনলে — বিলের বাকি থেকে যায়।
 * - `usable()`-এর ব্যালান্স-পাহারা সরালে — বেশি চাওয়ার পরীক্ষা লাল।
 * - বিলের চেয়ে বেশির পাহারা সরালে — বিলের বেশি পরীক্ষা লাল।
 */
final class AGiftCardPaysPartOfACounterBillTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    private Customer $buyer;

    private GiftCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($walkIn)->firstOrFail();

        $cash = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();
        $this->card = app(GiftCardService::class)->sell('1000', (int) $cash->id, null, null, null);
    }

    private function checkout(string $gift, string $paid = '100000', string $rate = '2000', string $key = 'gift-1'): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->buyer->id,
            'paid' => $paid,
            'idempotency_key' => $key,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => $rate]],
            'gift_card' => ['code' => $this->card->code, 'amount' => $gift],
        ]);
    }

    public function test_a_card_pays_part_of_the_bill_and_its_balance_falls(): void
    {
        $this->checkout('300')->assertSessionHasNoErrors()->assertRedirect();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertSame('0.0000', $invoice->fresh()->dueAmount(), '⛔ কার্ড আর নগদের পরেও বিলে বাকি রইল।');

        $card = $this->card->fresh();
        $this->assertSame(0, bccomp('700', (string) $card->balance, 4), '⛔ কার্ডের ব্যালান্স ৳৭০০ নয়।');
        $this->assertSame(GiftCard::ACTIVE, $card->status);

        $move = GiftCardMove::query()->where('gift_card_id', $card->id)->where('kind', GiftCardMove::REDEEM)->sole();
        $this->assertSame([(int) $invoice->id, 0, 0], [(int) $move->invoice_id, bccomp('300', (string) $move->amount, 4), bccomp('700', (string) $move->balance_after, 4)]);

        // ⭐ খাতা — ডেবিট ২১৫১ / ক্রেডিট ক্রেতার পাওনা, তাঁর নামে
        $voucher = Voucher::query()->findOrFail($move->voucher_id);
        $legs = LedgerEntry::query()->where('source_type', Voucher::SOURCE_TYPES[$voucher->type])->where('source_id', $voucher->id)->get();
        $liability = (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id;
        $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;
        $this->assertSame(0, bccomp('300', (string) $legs->where('account_id', $liability)->sum('debit'), 4), '⛔ ২১৫১ দায়ে ডেবিট ৩০০ নয়।');
        $toBuyer = $legs->where('account_id', $receivable)->where('party_type', 'customer')->where('party_id', $this->buyer->id);
        $this->assertSame(0, bccomp('300', (string) $toBuyer->sum('credit'), 4), '⛔ ক্রেতার পাওনায় (তাঁর নামে) ক্রেডিট ৩০০ নয়।');
        $this->assertCount(2, $legs);
    }

    public function test_the_whole_balance_spends_the_card(): void
    {
        $this->checkout('1000')->assertSessionHasNoErrors();

        $card = $this->card->fresh();
        $this->assertSame(0, bccomp('0', (string) $card->balance, 4));
        $this->assertSame(GiftCard::USED, $card->status, '⛔ শূন্য ব্যালান্সের কার্ড এখনো চালু।');
    }

    public function test_more_than_the_balance_is_refused_and_nothing_moves(): void
    {
        $this->from(route('sales.pos.index'))->checkout('1000.01')->assertSessionHasErrors('gift_card.code');

        $this->assertSame(0, bccomp('1000', (string) $this->card->fresh()->balance, 4), '⛔ বেশি চাওয়ায় কার্ড থেকে টাকা কাটা গেল।');
        $this->assertSame(0, GiftCardMove::query()->where('kind', GiftCardMove::REDEEM)->count());
    }

    public function test_more_than_the_bill_is_refused_and_nothing_moves(): void
    {
        $this->from(route('sales.pos.index'))->checkout('900', '0', '100')->assertSessionHasErrors('gift_card.amount');

        $this->assertSame(0, bccomp('1000', (string) $this->card->fresh()->balance, 4), '⛔ বিলের চেয়ে বেশি কার্ড থেকে কাটা গেল।');
        $this->assertSame(0, GiftCardMove::query()->where('kind', GiftCardMove::REDEEM)->count());
    }

    public function test_an_unknown_card_number_is_refused(): void
    {
        $this->from(route('sales.pos.index'))->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->buyer->id,
            'paid' => '100000',
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '2000']],
            'gift_card' => ['code' => '0000-0000-0000-0009', 'amount' => '100'],
        ])->assertSessionHasErrors('gift_card.code');

        $this->assertSame(0, GiftCardMove::query()->where('kind', GiftCardMove::REDEEM)->count());
    }
}
