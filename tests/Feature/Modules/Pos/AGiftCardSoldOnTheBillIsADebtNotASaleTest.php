<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Contracts\CounterGiftCards;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\BillGiftCards;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesReturnService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের বিলে গিফট কার্ড (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[BillGiftCards]]) — বিল নিশ্চিত হলে কার্ড খোলে, টাকাটা বিক্রি থেকে দায়ে
 *   (২১৫১) যায়; বাতিলে কার্ড বন্ধ আর জাবেদা উল্টো; গোপন কোড কেবল প্রথম রসিদে।
 *
 * ভাঙার উপায়:
 * - `issueFor()`-এর একবারের চাবি (বিল + সারি) সরালে — আবার চালানোর পরীক্ষা লাল (দ্বিতীয় কার্ড/জাবেদা)।
 * - পুনঃশ্রেণীতে খাত উল্টালে — খাতার পরীক্ষা লাল।
 * - `assertLines()`-এ ছাড়ের পাহারা সরালে — ছাড়ের পরীক্ষা লাল।
 * - `takeBack()` বাতিলে না ডাকলে, বা খরচ হওয়া কার্ডও ফেরালে — বাতিলের দুই পরীক্ষা লাল।
 * - `receiptCards()` কোড বারবার দিলে — রসিদের পরীক্ষা লাল।
 */
final class AGiftCardSoldOnTheBillIsADebtNotASaleTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Customer $buyer;

    private int $cardProduct;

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
        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
        $this->cardProduct = (int) app(CounterGiftCards::class)->cardProductId();
    }

    /** @param list<array<string, mixed>> $lines */
    private function checkout(array $lines, string $key): TestResponse
    {
        return $this->from(route('sales.pos.index'))->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->buyer->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => $lines,
        ]);
    }

    /** @return Collection<int, LedgerEntry> */
    private function legs(int $voucherId): Collection
    {
        $voucher = Voucher::query()->findOrFail($voucherId);

        return LedgerEntry::query()->where('source_type', Voucher::SOURCE_TYPES[$voucher->type])->where('source_id', $voucher->id)->get();
    }

    private function sum(Collection $legs, string $code, string $side): string
    {
        return bcadd((string) $legs->where('account_id', (int) StandardChart::accountFor($code)->id)->sum($side), '0', 4);
    }

    public function test_the_card_product_is_a_service_with_no_stock(): void
    {
        $product = Product::query()->findOrFail($this->cardProduct);
        $this->assertTrue($product->isService(), '⛔ গিফট কার্ডের পণ্যে মজুদ/খরচ বসবে।');
        $this->assertSame($this->cardProduct, (int) app(CounterGiftCards::class)->cardProductId(), '⛔ দ্বিতীয়বার আরেকটা পণ্য খুলল।');
    }

    public function test_two_cards_on_the_bill_open_two_cards_and_move_the_money_to_the_debt(): void
    {
        $this->checkout([['product_id' => $this->cardProduct, 'qty' => '2', 'rate' => '1500']], 'card-two')->assertSessionHasNoErrors();

        $cards = GiftCard::query()->orderBy('id')->get();
        $this->assertCount(2, $cards);
        $this->assertSame(['1500.0000', '1500.0000'], $cards->map(fn ($c) => (string) $c->balance)->all());
        $this->assertSame([GiftCard::ACTIVE], $cards->pluck('status')->unique()->values()->all());

        $legs = $this->legs((int) GiftCardMove::query()->where('kind', GiftCardMove::ISSUE)->firstOrFail()->voucher_id);
        $this->assertSame('3000.0000', $this->sum($legs, StandardChart::SALES, 'debit'), '⛔ টাকাটা বিক্রিতেই থেকে গেল।');
        $this->assertSame('3000.0000', $this->sum($legs, StandardChart::GIFT_CARD_LIABILITY, 'credit'), '⛔ দায়ে উঠল না।');
    }

    public function test_running_the_issue_again_makes_nothing_twice(): void
    {
        $this->checkout([['product_id' => $this->cardProduct, 'qty' => '1', 'rate' => '700']], 'card-again')->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();

        $this->assertSame(0, app(BillGiftCards::class)->issueFor($invoice));
        $this->assertSame(1, GiftCard::query()->count());
        $this->assertSame(1, GiftCardMove::query()->where('kind', GiftCardMove::ISSUE)->distinct('voucher_id')->count('voucher_id'));
    }

    public function test_a_discount_on_the_card_line_is_refused(): void
    {
        $this->checkout([['product_id' => $this->cardProduct, 'qty' => '1', 'rate' => '1000', 'discount' => '100']], 'card-disc')
            ->assertSessionHasErrors('lines.0.discount');
        $this->assertSame(0, GiftCard::query()->count());
    }

    public function test_the_pin_shows_on_the_first_receipt_only(): void
    {
        $this->checkout([['product_id' => $this->cardProduct, 'qty' => '1', 'rate' => '500']], 'card-pin')->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();

        $first = app(CounterGiftCards::class)->receiptCards((int) $invoice->id);
        $again = app(CounterGiftCards::class)->receiptCards((int) $invoice->id);

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $first[0]['pin']);
        $this->assertNull($again[0]['pin'], '⛔ আবার ছাপায় গোপন কোড এল।');
    }

    /** ⭐ ডেমোতে ধরা (২০ ডিসেম্বর): রসিদের যে নকশায় কার্ডের অংশ নেই সেখানে কোড হারাত — কাউন্টারে স্লিপের লিংক, কোড একবারই */
    public function test_the_counter_offers_a_card_slip_that_shows_the_pin_once(): void
    {
        $this->checkout([['product_id' => $this->cardProduct, 'qty' => '1', 'rate' => '700']], 'card-slip')
            ->assertSessionHasNoErrors()->assertSessionHas('gift_slip_url');
        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();

        $first = (string) $this->get(route('pos.gift_cards.bill_slip', $invoice->public_id))->assertOk()->getContent();
        $this->assertStringContainsString('data-gift-slip-pin', $first, '⛔ প্রথম স্লিপে গোপন কোড নেই।');
        $this->get(route('pos.gift_cards.bill_slip', $invoice->public_id))->assertOk()
            ->assertSee(GiftCard::query()->sole()->code)->assertDontSee('data-gift-slip-pin', false);
    }

    /** ⓘ নিশ্চিত বিল বাতিল হয় না (মালিক, ২ অক্টোবর ২০২৬; [[SalesInvoiceService::assertNotPosted()]]) — কার্ড ফেরে বিক্রয় ফেরতে */
    public function test_returning_the_card_line_closes_the_card_and_turns_the_journal_back(): void
    {
        $this->checkout([['product_id' => $this->cardProduct, 'qty' => '1', 'rate' => '900']], 'card-cancel')->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();

        app(SalesReturnService::class)->confirm($this->returnOf($invoice));

        $card = GiftCard::query()->sole();
        $this->assertSame([GiftCard::CLOSED, '0.0000'], [$card->status, (string) $card->balance]);
        $back = $this->legs((int) GiftCardMove::query()->where('gift_card_id', $card->id)->where('kind', GiftCardMove::REFUND)->sole()->voucher_id);
        $this->assertSame('900.0000', $this->sum($back, StandardChart::GIFT_CARD_LIABILITY, 'debit'));
        $this->assertSame('900.0000', $this->sum($back, StandardChart::SALES, 'credit'));
    }

    public function test_a_card_already_spent_from_stops_the_return(): void
    {
        $this->checkout([['product_id' => $this->cardProduct, 'qty' => '1', 'rate' => '900']], 'card-spent')->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $card = GiftCard::query()->sole();
        $card->forceFill(['balance' => '400'])->save();

        try {
            app(SalesReturnService::class)->confirm($this->returnOf($invoice));
            $this->fail('⛔ খরচ হওয়া কার্ড ফেরত হয়ে গেল।');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(GiftCard::ACTIVE, $card->fresh()->status);
    }

    private function returnOf(SalesInvoice $invoice): SalesReturn
    {
        $line = $invoice->lines()->firstOrFail();

        return app(SalesReturnService::class)->create(
            ['customer_id' => $invoice->customer_id, 'warehouse_id' => $invoice->warehouse_id, 'sales_invoice_id' => $invoice->id,
                'trx_date' => now()->toDateString(),
                'reason_code_id' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->where('code', 'DAMAGE')->firstOrFail()->id],
            [['product_id' => $line->product_id, 'sales_invoice_line_id' => $line->id, 'qty' => '1', 'rate' => (string) $line->rate]],
        );
    }
}
