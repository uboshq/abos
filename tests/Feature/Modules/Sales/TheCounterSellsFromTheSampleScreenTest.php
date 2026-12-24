<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ POS কাউন্টারে বিক্রি — মালিকের ok করা নমুনার পর্দা ২ (৮ ডিসেম্বর ২০২৬)।
 *
 * দাবি:
 *   - কাউন্টার মোডে শিফট খোলা না থাকলে বিক্রি নয়, আগে কাউন্টার খোলা (পর্দা ১)।
 *   - শিফট খোলা থাকলে নমুনার পর্দা: তিন কলাম, নিচে চাবির সারি (F9 পরিশোধ, Ctrl+H হাতবদল), কাউন্টারের নাম পট্টিতে।
 *   - অফিসের সাধারণ পর্দা (কাউন্টার মোড ছাড়া) আগের মতোই।
 *   - বিল রাখা/তোলার পরে কাউন্টার মোডেই ফেরে — মেনু-বারসহ অফিসের পর্দায় নয়।
 */
final class TheCounterSellsFromTheSampleScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashTill $till;

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->till = app(CashTillService::class)->create(['name_en' => 'Counter 2', 'name_bn' => 'কাউন্টার 2', 'holder_id' => $this->owner->id]);
        $this->product = Product::query()->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
    }

    public function test_without_an_open_shift_the_counter_opens_first(): void
    {
        $this->get(route('sales.pos.index', ['counter' => 1]))->assertRedirect(route('sales.pos.open', ['counter' => 1]));
    }

    public function test_with_an_open_shift_the_sample_sale_screen_shows(): void
    {
        $shift = app(ShiftService::class)->open($this->till, '0');

        $response = $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->assertViewIs('sales::pos.counter');
        $html = (string) $response->getContent();

        $this->assertStringContainsString('data-pos-sale', $html, '⛔ নমুনার বিক্রির পর্দা আসেনি');
        $this->assertStringContainsString('data-counter-strip', $html, '⛔ কাউন্টার মোডের চিকন পট্টি নেই');
        $this->assertStringContainsString(e(__('sales::counter.sale_strip', ['till' => $this->till->name()])), $html, '⛔ পট্টিতে কাউন্টারের নাম নেই');
        foreach (['k_help', 'k_hold', 'k_held', 'k_return', 'k_close', 'k_pay', 'pay', 'tender_cash', 'tender_credit'] as $key) {
            $this->assertStringContainsString(e(__('sales::counter.'.$key)), $html, "⛔ চাবি/বোতাম {$key} পর্দায় নেই");
        }
        $this->assertStringContainsString('<kbd>F9</kbd>', $html, '⛔ পরিশোধের F9 লেখা নেই');
        $this->assertStringContainsString(route('sales.pos.close', ['shift' => $shift->id, 'counter' => 1]), str_replace(['\/', '&amp;'], ['/', '&'], $html), '⛔ Ctrl+H না-দেখে গুনে বন্ধের পর্দায় যায় না');
        $this->assertStringContainsString(e(route('sales.pos.checkout', ['counter' => 1])), $html, '⛔ বিক্রির পরে কাউন্টার মোড হারাবে');

        // ⓘ ভাগের বোতামের জন্য প্রতিটা পণ্যের সাথে তার ভাগ যায়
        $products = $response->viewData('products');
        if ($products->isNotEmpty()) {
            $this->assertTrue(property_exists($products->first(), 'category'), '⛔ পণ্যের ভাগ পর্দায় যায় না');
        }
    }

    public function test_f10_and_f12_reach_my_last_bill_of_this_shift_only(): void
    {
        app(ShiftService::class)->open($this->till, '0');

        // ⓘ শিফটে এখনো কোনো বিল নেই — F10/F12 থাকে, কিন্তু কোনো বিলে যায় না
        $first = $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk();
        $this->assertNull($first->viewData('lastBill'), '⛔ শিফটে বিল না হতেই "আগের বিল" এল');
        $this->assertStringContainsString('<kbd>F10</kbd>', (string) $first->getContent(), '⛔ F10 ছাপার চাবি নেই');

        // ⓘ কাউন্টারে আসল বিক্রি (হাতে মেলানো: 2 × 100 = ৳200, পুরো নগদ)
        $bill = app(PosService::class)->checkout(
            ['warehouse_id' => $this->warehouse->id, 'paid' => '200', 'idempotency_key' => 'test-f10-f12'],
            [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '100']],
        )['invoice'];

        $response = $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk();
        $this->assertSame((int) $bill->id, (int) $response->viewData('lastBill')?->id, '⛔ আমার শেষ বিল ধরা পড়েনি');
        $html = str_replace(['\/', '&amp;'], ['/', '&'], (string) $response->getContent());
        $this->assertStringContainsString(route('sales.print.invoice', ['invoice' => $bill->id, 'paper' => '80mm']), $html, '⛔ F10 শেষ বিল ছাপে না');
        $this->assertStringContainsString(route('sales.invoice.show', $bill->id), $html, '⛔ F12 শেষ বিল খোলে না');

        // ⓘ শিফটের আগের বিল "আগের বিল" নয়
        SalesInvoice::query()->whereKey($bill->id)->update(['created_at' => now()->subDay()]);
        $this->assertNull($this->get(route('sales.pos.index', ['counter' => 1]))->viewData('lastBill'), '⛔ শিফটের আগের বিল "আগের বিল" হয়ে এল');
    }

    public function test_pressing_pay_twice_makes_one_bill_not_two(): void
    {
        app(ShiftService::class)->open($this->till, '0');

        // ⓘ পর্দা নিজেই প্রতি বিলে একটা চাবি পাঠায় — আগে পাঠাত না, তাই সার্ভারের পাহারা ঘুমিয়ে ছিল
        $html = (string) $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="idempotency_key" value="[0-9a-f-]{36}"/', $html, '⛔ পর্দা দুবার-চাপার চাবি পাঠায় না');
        preg_match('/name="idempotency_key" value="([0-9a-f-]{36})"/', $html, $m);

        // ⓘ হাতে মেলানো: 2 × 150 = ৳300; একই চাবিতে দুবার জমা = একটাই বিল
        $form = [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '300',
            'idempotency_key' => $m[1],
            'lines' => [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '150']],
        ];
        $before = SalesInvoice::query()->count();
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form)->assertSessionHasNoErrors();
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form)->assertSessionHasNoErrors();

        $this->assertSame($before + 1, SalesInvoice::query()->count(), '⛔ দুবার চাপায় দুটো বিল হলো');

        // ⓘ নমুনার "প্রিয়" — কাউন্টারে বিক্রি হওয়া পণ্য প্রিয়-তে আসে, যেটা বিক্রি হয়নি সে আসে না
        $products = $this->get(route('sales.pos.index', ['counter' => 1]))->viewData('products');
        $sold = $products->firstWhere('id', $this->product->id);
        $this->assertNotNull($sold, 'পণ্যটা কাউন্টারের তালিকায় নেই');
        $this->assertTrue($sold->fav, '⛔ কাউন্টারে বিক্রি হওয়া পণ্য "প্রিয়"-তে নেই');
        $this->assertFalse((bool) $products->firstWhere('id', '!=', $this->product->id)?->fav, '⛔ না-বিক্রি হওয়া পণ্য "প্রিয়"-তে');
    }

    public function test_a_voided_line_lands_in_the_bill_audit_with_its_reason_once(): void
    {
        app(ShiftService::class)->open($this->till, '0');

        // ⓘ হাতে মেলানো: বিলে 2 × 150 = ৳300; বাতিল সারি 1 × 150 — বিলে নেই, খাতায় আছে
        $form = [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '300',
            'idempotency_key' => 'test-void-once',
            'lines' => [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '150']],
            'voided' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '150', 'reason' => 'customer_declined', 'at' => '11:39',
                'serials' => ['356938035643809']]],
        ];
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form)->assertSessionHasNoErrors();
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form)->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-void-once')->firstOrFail();
        $logs = \App\Models\AuditTrail::query()->forRecord(SalesInvoice::class, (int) $bill->id)->where('action', 'pos_line_voided')->get();

        $this->assertCount(1, $logs, '⛔ বাতিল সারি খাতায় নেই, বা দুবার জমায় দুবার লেখা হলো');
        $this->assertStringContainsString($this->product->name(), (string) $logs->first()?->reason, '⛔ কোন পণ্য বাতিল, খাতায় নেই');
        $this->assertStringContainsString(__('sales::counter.void_customer_declined'), (string) $logs->first()?->reason, '⛔ বাতিলের কারণ খাতায় নেই');
        $this->assertStringContainsString('11:39', (string) $logs->first()?->reason);
        // ⭐ কোন ফোনটা কার্ট থেকে নামল — IMEI খাতায় (১১ ডিসেম্বর ২০২৬)
        $this->assertStringContainsString(__('sales::counter.void_log_numbers', ['serials' => '356938035643809']), (string) $logs->first()?->reason, '⛔ বাতিল সারির IMEI খাতায় নেই');
        $this->assertSame(0, bccomp((string) $bill->total, '300', 4), '⛔ বাতিল সারি বিলের মোটে ঢুকল');
    }

    public function test_an_unknown_void_reason_is_refused(): void
    {
        app(ShiftService::class)->open($this->till, '0');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '150',
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '150']],
            'voided' => [['product_id' => $this->product->id, 'qty' => '1', 'reason' => 'just_because']],
        ])->assertSessionHasErrors('voided.0.reason');
    }

    public function test_a_scale_label_brings_its_weight_to_the_bill(): void
    {
        // ⓘ হাতে মেলানো লেবেল (চিনি, কোড 30005, 1.250 কেজি): 2030005012508 — [[TheScaleBarcodeReadsWhatTheScalePrintedTest]]
        Product::query()->whereKey($this->product->id)->update(['code' => '30005', 'barcode' => null]);

        $hit = $this->getJson(route('sales.pos.lookup', ['code' => '2030005012508']))->assertOk();
        $this->assertSame((int) $this->product->id, (int) $hit->json('id'), '⛔ ওজনের লেবেল থেকে পণ্য চেনা গেল না');
        $this->assertSame('1.250', $hit->json('qty'), '⛔ লেবেলের ওজন বিলে আসে না');

        // ⓘ যাচাই অঙ্ক ভুল (8 → 7) — পণ্য নয়, "পাওয়া গেল না"
        $this->getJson(route('sales.pos.lookup', ['code' => '2030005012507']))->assertNotFound();

        // ⓘ সাধারণ স্ক্যানে পরিমাণ নেই (এক পিস)
        $this->assertNull($this->getJson(route('sales.pos.lookup', ['code' => '30005']))->json('qty'));
    }

    public function test_the_salesperson_follows_the_company_setting(): void
    {
        app(ShiftService::class)->open($this->till, '0');
        $form = fn (array $extra = []) => [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '150',
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '150']],
            ...$extra,
        ];

        // ⓘ বন্ধ (ডিফল্ট) — ঘরটা নেওয়াই হয় না, দায়িত্বের নিয়ম চলে
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form(['sales_person_id' => $this->owner->id]))
            ->assertSessionHasErrors('sales_person_id');

        // ⓘ বাধ্যতামূলক — না বাছলে বিল নয়
        app(SettingsService::class)->set('sales.pos_salesperson', 'required');
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form())->assertSessionHasErrors('sales_person_id');

        // ⓘ অন্য কোম্পানির মানুষ — না
        $stranger = \App\Models\User::factory()->create();
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form(['sales_person_id' => $stranger->id]))
            ->assertSessionHasErrors('sales_person_id');

        // ⓘ ঐচ্ছিক, বাছা হলো — পোস্ট হওয়া বিলে সেই জনই, দায়িত্বের নিয়ম তার উপরে লেখে না
        app(SettingsService::class)->set('sales.pos_salesperson', 'optional');
        $this->assertStringContainsString('name="sales_person_id"', (string) $this->get(route('sales.pos.index', ['counter' => 1]))->getContent());
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form(['sales_person_id' => $this->owner->id, 'idempotency_key' => 'test-seller']))
            ->assertSessionHasNoErrors();
        $bill = SalesInvoice::query()->where('idempotency_key', 'test-seller')->firstOrFail();
        $this->assertSame((int) $this->owner->id, (int) $bill->getAttribute('sales_person_id'), '⛔ বাছা বিক্রয়কর্মী বিলে বসেনি');
    }

    public function test_home_delivery_needs_an_address_and_prints_it_on_the_receipt(): void
    {
        app(ShiftService::class)->open($this->till, '0');
        $form = fn (array $extra = []) => [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '150',
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '150']],
            ...$extra,
        ];

        // ⓘ পৌঁছাতে হলে ঠিকানা লাগবেই
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form(['fulfilment' => 'delivery']))
            ->assertSessionHasErrors('delivery_address');

        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form([
            'fulfilment' => 'delivery', 'delivery_address' => 'Road 7, House 12, Dhanmondi', 'delivery_phone' => '01711-234567',
            'idempotency_key' => 'test-deliver',
        ]))->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'test-deliver')->firstOrFail();
        $this->assertSame(['delivery', 'Road 7, House 12, Dhanmondi', '01711-234567'], [$bill->getAttribute('fulfilment'), $bill->getAttribute('delivery_address'), $bill->getAttribute('delivery_phone')]);

        // ⓘ রসিদে (৮০mm) ঠিকানা — ডেলিভারির লোক ওখান থেকেই পড়েন
        // ⓘ কাগজ PDF (চাপা লেখা) — তাই ছাপা হয় কি না দেখা, আর লেখাটা নকশার তথ্যে (সব ২৮ রসিদ-নকশা একই `deliver_to` পড়ে)
        $receipt = $this->get(route('sales.print.invoice', ['invoice' => $bill->id, 'paper' => '80mm']))->assertOk();
        $this->assertSame('application/pdf', $receipt->headers->get('Content-Type'), '⛔ রসিদ ছাপা হলো না');
        $facts = (new \ReflectionMethod(\App\Modules\Sales\Http\Controllers\SalesPrintController::class, 'classicFacts'))
            ->invoke(app(\App\Modules\Sales\Http\Controllers\SalesPrintController::class), $bill->fresh());
        $this->assertSame(['address' => 'Road 7, House 12, Dhanmondi', 'phone' => '01711-234567'], $facts['deliver_to'], '⛔ রসিদে পৌঁছানোর ঠিকানা নেই');
        $thermal = (string) file_get_contents(base_path('app/Modules/Sales/Resources/views/print/partials/invoice-thermal.blade.php'));
        $this->assertStringContainsString("data-deliver-to><strong>{{ \$L('deliver_to') }}</strong> {{ \$facts['deliver_to']['address'] }}", $thermal, '⛔ রসিদের নকশা ঠিকানা ছাপে না');

        // ⓘ দোকানে নিলে রসিদে কিছু বাড়তি নেই
        $this->post(route('sales.pos.checkout', ['counter' => 1]), $form(['idempotency_key' => 'test-pickup']))->assertSessionHasNoErrors();
        $pickup = SalesInvoice::query()->where('idempotency_key', 'test-pickup')->firstOrFail();
        $this->assertSame('pickup', $pickup->fresh()?->getAttribute('fulfilment'));
        $pickupFacts = (new \ReflectionMethod(\App\Modules\Sales\Http\Controllers\SalesPrintController::class, 'classicFacts'))
            ->invoke(app(\App\Modules\Sales\Http\Controllers\SalesPrintController::class), $pickup->fresh());
        $this->assertSame(['address' => '', 'phone' => ''], $pickupFacts['deliver_to'], '⛔ দোকানে নেওয়া বিলের রসিদে পৌঁছানোর ঠিকানা');
    }

    /** ⭐ অফিসের সাদা পর্দা আর নেই — কাউন্টার মোড ছাড়া এলেও নতুন কাউন্টারে (মালিক, ২৪ ডিসেম্বর ২০২৬: "ব্যাকএন্ডে ইঞ্জিন একটা") */
    public function test_without_counter_mode_the_counter_still_opens(): void
    {
        app(ShiftService::class)->open($this->till, '0');

        $this->get(route('sales.pos.index'))->assertRedirect(route('sales.pos.index', ['counter' => 1]));
        $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->assertViewIs('sales::pos.counter');
    }

    public function test_hold_and_resume_come_back_in_counter_mode(): void
    {
        app(ShiftService::class)->open($this->till, '0');

        $this->post(route('sales.pos.park', ['counter' => 1]), [
            'customer_id' => Customer::query()->firstOrFail()->id,
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '100']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales.pos.index', ['counter' => 1]));

        $bill = SalesInvoice::query()->whereNotNull('parked_at')->latest('id')->firstOrFail();

        $this->post(route('sales.pos.resume', ['invoice' => $bill->id, 'counter' => 1]))
            ->assertRedirect(route('sales.pos.index', ['resume' => $bill->id, 'counter' => 1]));
    }

    public function test_a_closed_shift_sends_the_cashier_back_to_open_the_counter(): void
    {
        $shift = app(ShiftService::class)->open($this->till, '0');
        CounterShift::query()->whereKey($shift->id)->update(['status' => CounterShift::CLOSED, 'closed_at' => now()]);

        $this->get(route('sales.pos.index', ['counter' => 1]))->assertRedirect(route('sales.pos.open', ['counter' => 1]));
    }
}
