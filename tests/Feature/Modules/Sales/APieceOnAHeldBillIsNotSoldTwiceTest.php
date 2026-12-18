<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ রাখা বিলের পিস — নমুনা v2 s2, অমিল ৩৬ (১৯ ডিসেম্বর ২০২৬)।
 *
 * দাবি:
 * - F5-এ রাখা বিল তার বাছা IMEI/সিরিয়াল মনে রাখে; পিস বাছার তালিকায় সেটা "অন্য বিলে রাখা (#বিল)", বেচা যায় না।
 * - একই পিস দুই রাখা বিলে নয় — দ্বিতীয়টা থামে।
 * - রাখা বিল কাউন্টারে তুললে পিস ছাড়া পায়।
 * - সার্ভারও আটকায়: রাখা বিলের পিস আরেক বিক্রিতে পাকা হয় না; তুলে নিজে বেচলে হয়।
 */
final class APieceOnAHeldBillIsNotSoldTwiceTest extends TestCase
{
    use RefreshDatabase;

    private const A1 = '356938035643809';

    private const A2 = '356938035643817';

    private const B1 = '860123456789014';

    private const B2 = '860123456789022';

    private Product $phone;

    private Warehouse $here;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->customer = Customer::query()->firstOrFail();

        app(SerialNumberService::class)->receive($this->phone, [['no' => self::A1, 'no2' => self::A2], ['no' => self::B1, 'no2' => self::B2]],
            ['kind' => 'imei', 'warehouse_id' => $this->here->id, 'received_on' => now()->subDays(5)->toDateString()]);
    }

    public function test_a_held_bills_piece_shows_yellow_with_the_bill_and_cannot_be_picked(): void
    {
        $this->park([self::A1])->assertSessionHasNoErrors();
        $bill = SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail();
        $this->assertSame([self::A1], $bill->parked_serials, '⛔ রাখা বিল তার পিস মনে রাখেনি।');

        $list = collect($this->pieces())->keyBy('imei1');

        $this->assertSame($bill->document_no, $list[self::A1]['held_on'] ?? null, '⛔ পিসটা কোন রাখা বিলে, তালিকা জানে না।');
        $this->assertFalse($list[self::A1]['sellable'], '⛔ রাখা বিলের পিস আবার বেচা যায়।');
        $this->assertSame(__('sales::counter.piece_held_on', ['no' => $bill->document_no]), $list[self::A1]['label']);

        $this->assertNull($list[self::B1]['held_on'] ?? null);
        $this->assertTrue($list[self::B1]['sellable'], '⛔ রাখা বিলে নেই এমন পিসও আটকে গেছে।');
    }

    public function test_the_same_piece_never_goes_on_two_held_bills(): void
    {
        $this->park([self::A1])->assertSessionHasNoErrors();
        $first = SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail();
        $before = SalesInvoice::query()->count();

        $this->park([self::A1])->assertSessionHasErrors([
            'lines' => __('sales::validation.piece_held_elsewhere', ['no' => self::A1, 'bill' => $first->document_no]),
        ]);
        $this->assertSame($before, SalesInvoice::query()->count(), '⛔ থেমেও দ্বিতীয় খসড়া বসে গেছে।');
    }

    /**
     * ⭐ দুই কাউন্টার একই মুহূর্তে (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬) — রাখার লেনদেনে আগে পিসের সারিতে তালা, তারপর
     * রাখা বিলের খোঁজ, তারপর নতুন বিল। ⓘ SQLite তালা নেয় না, তাই এখানে ক্রমটাই দেখা হয়; MySQL-এ এটাই দ্বিতীয়টাকে দাঁড় করায়।
     */
    public function test_parking_locks_the_piece_before_it_looks_for_other_held_bills(): void
    {
        $seen = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$seen): void {
            $seen[] = strtolower($q->sql);
        });

        $this->park([self::A1])->assertSessionHasNoErrors();

        // ⓘ পরীক্ষা নিজেই একটা লেনদেনে চলে — তাই ক্রম দেখা হয় নতুন বিলের insert ধরে: তার আগে তালা, তালার পরে খোঁজ
        $insert = array_key_first(array_filter($seen, fn (string $sql) => str_starts_with($sql, 'insert into') && str_contains($sql, 'sal_invoices')));
        $this->assertNotNull($insert);
        $before = array_slice($seen, 0, $insert, true);
        $piece = array_key_last(array_filter($before, fn (string $sql) => str_contains($sql, 'inv_serial_numbers') && str_starts_with($sql, 'select')));
        $this->assertNotNull($piece, '⛔ নতুন বিলের আগে পিসের সারি পড়া (তালা) নেই');
        $held = array_filter(array_slice($before, $piece, null, true), fn (string $sql) => str_contains($sql, 'parked_serials') && str_starts_with($sql, 'select'));
        $this->assertNotSame([], $held, '⛔ তালার পরে, নতুন বিলের আগে রাখা বিলের খোঁজ নেই');
    }

    public function test_resuming_the_held_bill_lets_the_piece_go(): void
    {
        $this->park([self::A1])->assertSessionHasNoErrors();
        $bill = SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail();

        $this->post(route('sales.pos.resume', $bill))->assertRedirect();

        $list = collect($this->pieces())->keyBy('imei1');
        $this->assertNull($list[self::A1]['held_on'] ?? null, '⛔ তোলা বিলের পিস এখনো "অন্য বিলে রাখা"।');
        $this->assertTrue($list[self::A1]['sellable']);
    }

    public function test_a_bill_without_pieces_parks_as_before(): void
    {
        $this->park([])->assertSessionHasNoErrors();

        $this->assertNull(SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail()->parked_serials);
    }

    public function test_the_server_refuses_to_sell_a_held_bills_piece_on_another_bill(): void
    {
        $this->park([self::A1])->assertSessionHasNoErrors();
        $bill = SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail();

        // ⛔ পিস বাছার তালিকা এড়িয়ে নম্বর সরাসরি পাঠালেও — সার্ভার থামায়
        $this->checkout([self::A1])->assertSessionHasErrors([
            'serials' => __('sales::validation.piece_held_elsewhere', ['no' => self::A1, 'bill' => $bill->document_no]),
        ]);
        $this->assertSame(SerialNumber::IN_STOCK, SerialNumber::query()->numbered(self::A1)->value('status'), '⛔ রাখা বিলের পিস আরেক বিলে বেরিয়ে গেছে।');

        // ⓘ অন্য পিস আগের মতোই বেচা যায়
        $this->checkout([self::B1])->assertSessionHasNoErrors();
        $this->assertSame(SerialNumber::SOLD, SerialNumber::query()->numbered(self::B1)->value('status'));

        // ⓘ রাখা বিলটা তুলে নিজেই বেচলে — বাধা নেই
        $this->post(route('sales.pos.resume', $bill))->assertRedirect();
        $this->checkout([self::A1])->assertSessionHasNoErrors();
        $this->assertSame(SerialNumber::SOLD, SerialNumber::query()->numbered(self::A1)->value('status'));
    }

    // ── সাহায্যকারী ─────────────────────────────────────────────────────

    /** @param list<string> $serials */
    private function checkout(array $serials): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->here->id,
            'paid' => '100',
            'lines' => [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'serials' => $serials, 'warranty_months' => '12']],
        ]);
    }

    /** @param list<string> $serials */
    private function park(array $serials): TestResponse
    {
        return $this->post(route('sales.pos.park'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->here->id,
            'lines' => [array_filter([
                'product_id' => $this->phone->id,
                'qty' => (string) max(1, count($serials)),
                'rate' => '100',
                'serials' => $serials,
            ], fn ($v) => $v !== [])],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function pieces(): array
    {
        return $this->getJson(route('sales.pos.pieces', ['product_id' => $this->phone->id, 'warehouse_id' => $this->here->id]))
            ->assertOk()->json();
    }
}
