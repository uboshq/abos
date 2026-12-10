<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Core\Contracts\SalesOffers;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Services\CounterOffers;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের অফারের দাম ([[CounterOffers::quote()]]) আর বসানো ([[CounterOffers::seat()]]) — ইঞ্জিন ছাড়া, প্রতিটা দরজা আলাদা।
 *
 * হাতে মেলানো: 3 × ৳150 = ৳450 সারি; অফার ৳45 + কুপন ৳20 + পয়েন্টের ভাগ ৳10 = ৳75 ছাড়।
 * ⛔ যা ভাঙলে লাল: চালানের সারিতে কাউন্টারের অফার; প্রচার বন্ধে অফার; না-খাটা বা টাকার-নয় অফার; সারির দামের বেশি ছাড়
 *   (ঠিক সমান চলে); একই আইডি দুইবার গোনা; বসানোর অঙ্ক দামের সাথে না মেলা।
 */
final class TheCounterOfferQuoteHoldsItsLinesTest extends TestCase
{
    /** @param  list<array<string, mixed>>  $eligible */
    private function engine(array $eligible, bool $enabled = true, ?array $coupon = null, string $seated = '45', string $couponSeated = '20'): SalesOffers
    {
        $engine = $this->createStub(SalesOffers::class);
        $engine->method('enabled')->willReturn($enabled);
        $engine->method('suggest')->willReturnCallback(fn (array $line) => ['eligible' => isset($line['coupon_promotion_ids'])
            ? [['id' => 9, 'name' => 'Coupon', 'worth' => '20', 'billable' => true]]
            : $eligible]);
        $engine->method('couponOffer')->willReturn($coupon);
        $engine->method('apply')->willReturn($seated);
        $engine->method('redeemCoupon')->willReturn($couponSeated);

        return $engine;
    }

    private function product(): Product
    {
        $product = new Product(['name_en' => 'Biscuit', 'name_bn' => 'বিস্কুট']);
        $product->id = 7;

        return $product;
    }

    /** @return array<string, mixed> */
    private function quote(SalesOffers $engine, array $line, bool $fromChallan = false, string $qty = '3', string $rate = '150'): array
    {
        return (new CounterOffers($engine))->quote(new SalesInvoice, $this->product(), $qty, $rate, $line, $fromChallan);
    }

    private function assertRefused(string $key, callable $call): void
    {
        try {
            $call();
            $this->fail("⛔ থামার কথা ছিল ({$key})");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_a_line_without_offers_asks_nothing(): void
    {
        $engine = $this->createMock(SalesOffers::class);
        $engine->expects($this->never())->method('suggest');
        $engine->expects($this->never())->method('enabled');

        $out = (new CounterOffers($engine))->quote(new SalesInvoice, $this->product(), '3', '150', ['offers' => [], 'coupon' => '  ', 'points_share' => '0'], false);

        $this->assertSame(['worth' => '0', 'offers' => [], 'coupon' => null, 'context' => []], $out);
    }

    public function test_offer_coupon_and_points_add_up_on_the_line(): void
    {
        $engine = $this->engine([['id' => 5, 'name' => 'Ten', 'worth' => '45', 'billable' => true]], coupon: ['id' => 9, 'name' => 'Coupon']);

        $out = $this->quote($engine, ['offers' => ['5', 5, 0, 'x'], 'coupon' => ' SAVE ', 'points_share' => '10']);

        $this->assertSame(0, bccomp($out['worth'], '75', 4), '⛔ 45 + 20 + 10 = 75 নয় (একই আইডি দুইবার গোনা?)');
        $this->assertSame([['id' => 5, 'worth' => '45']], $out['offers']);
        $this->assertSame(['code' => 'SAVE', 'worth' => '20'], $out['coupon']);
        $this->assertSame(0, bccomp((string) $out['context']['value'], '450', 4));
        $this->assertSame(7, $out['context']['product_id']);
    }

    public function test_points_alone_are_quoted_and_negative_points_are_not(): void
    {
        $engine = $this->engine([]);

        $this->assertSame(0, bccomp($this->quote($engine, ['points_share' => '12.5'])['worth'], '12.5', 4));
        $this->assertSame('0', $this->quote($engine, ['points_share' => '-5'])['worth']);
        $this->assertSame('0', $this->quote($engine, ['points_share' => 'abc'])['worth']);
    }

    public function test_the_doors_that_refuse(): void
    {
        $fits = [['id' => 5, 'name' => 'Ten', 'worth' => '45', 'billable' => true]];

        $this->assertRefused('lines', fn () => $this->quote($this->engine($fits), ['offers' => [5]], fromChallan: true));
        $this->assertRefused('lines', fn () => $this->quote($this->engine($fits, enabled: false), ['offers' => [5]]));
        $this->assertRefused('lines', fn () => $this->quote($this->engine($fits), ['offers' => [6]]));
        $this->assertRefused('lines', fn () => $this->quote($this->engine([['id' => 5, 'name' => 'Gift', 'worth' => '0', 'billable' => false]]), ['offers' => [5]]));
        $this->assertRefused('coupon', fn () => $this->quote($this->engine($fits, coupon: null), ['coupon' => 'NOPE']));
        $this->assertRefused('lines', fn () => $this->quote($this->engine([], enabled: false), ['coupon' => 'SAVE']));
    }

    public function test_the_discount_may_reach_the_line_value_but_not_pass_it(): void
    {
        $engine = $this->engine([['id' => 5, 'name' => 'All', 'worth' => '450', 'billable' => true]]);
        $this->assertSame(0, bccomp($this->quote($engine, ['offers' => [5]])['worth'], '450', 4), '⛔ ঠিক সারির দামের ছাড় থামল');

        $this->assertRefused('lines', fn () => $this->quote($engine, ['offers' => [5], 'points_share' => '0.0001']));
    }

    /**
     * ⛔ থামার লেখায় সারির পণ্যের নাম — ":product" ফাঁকা থাকলে ক্যাশিয়ার জানেন না কোন সারিটা (Infection, CounterOffers.php:95
     *   আর :73 — ArrayItem/ArrayItemRemoval: `['product' => …]` বদলালে বা বাদ দিলে লেখাটা ":product"-ই থেকে যেত, আর
     *   `'lines'` চাবি বদলালে ভুলটা ফর্মের সারির পাশে বসত না)।
     */
    public function test_a_refused_line_names_its_product_in_the_message(): void
    {
        $product = $this->product();
        $all = $this->engine([['id' => 5, 'name' => 'All', 'worth' => '450', 'billable' => true]]);

        $over = $this->refusal(fn () => $this->quote($all, ['offers' => [5], 'points_share' => '0.0001']));
        $this->assertSame(['lines'], array_keys($over), '⛔ সারির দামের বেশি ছাড়ের ভুল "lines"-এ নয়');
        $this->assertSame([__('sales::offers.more_than_the_line', ['product' => $product->name()])], $over['lines']);
        $this->assertStringContainsString($product->name(), $over['lines'][0], '⛔ লেখায় পণ্যের নাম নেই');
        $this->assertStringNotContainsString(':product', $over['lines'][0]);

        $unfit = $this->refusal(fn () => $this->quote($this->engine([]), ['offers' => [6]]));
        $this->assertSame(['lines'], array_keys($unfit));
        $this->assertSame([__('sales::offers.not_on_this_line', ['product' => $product->name()])], $unfit['lines']);
        $this->assertStringNotContainsString(':product', $unfit['lines'][0]);
    }

    /** @return array<string, list<string>> */
    private function refusal(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('⛔ থামার কথা ছিল');
    }

    public function test_seat_stops_when_the_engine_books_a_different_amount(): void
    {
        $fits = [['id' => 5, 'name' => 'Ten', 'worth' => '45', 'billable' => true]];
        $invoice = new SalesInvoice;
        $invoice->id = 1;
        $line = new SalesInvoiceLine;
        $line->id = 2;

        $quote = $this->quote($this->engine($fits, coupon: ['id' => 9, 'name' => 'Coupon']), ['offers' => [5], 'coupon' => 'SAVE']);

        (new CounterOffers($this->engine($fits)))->seat($invoice, $line, $quote);
        $this->addToAssertionCount(1);

        $this->assertRefused('lines', fn () => (new CounterOffers($this->engine($fits, seated: '44.9999')))->seat($invoice, $line, $quote));
        $this->assertRefused('coupon', fn () => (new CounterOffers($this->engine($fits, couponSeated: '19')))->seat($invoice, $line, $quote));
    }
}
