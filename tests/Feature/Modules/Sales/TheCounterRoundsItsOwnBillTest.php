<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Tax;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের বিল পূর্ণ টাকায়, রাউন্ডিং খাতা নিজে কষে (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬; [[SalesInvoiceService::wholeTaka()]])।
 *
 * হাতে: ৳৪৫০.৭৫-এর বিল → রাউন্ডিং +০.২৫, মোট ৳৪৫১। পর্দার অঙ্ক খাতার ±০.০১-এর বাইরে → বিল ফেরে।
 * সীমা না বসালে ৫০ পয়সা। দামের বাইরের ভ্যাটও মোটে — ৯৯.৯৯ + ১৫% = ১১৪.৯৯ → রাউন্ডিং ০.০১, মোট ১১৫।
 * সঙ্গে পয়েন্টের কোড: অন্য শাখার গ্রাহকে নয়, মেইল সারিতে, SMS-ফোনের পাতায় কোড ঢাকা।
 *
 * ভাঙার উপায়: PosService-এ wholeTaka() না ডাকলে বা ব্রাউজারের অঙ্ক বসালে, মিলের পাহারা সরালে, rounding_max=0-কে
 * সীমাহীন ধরলে, ক্যাটালগে 'vat' না পাঠালে — এই পরীক্ষা লাল।
 */
final class TheCounterRoundsItsOwnBillTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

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
        app(SettingsService::class)->set('sales.pos_rounding', true);

        $till = app(CashTillService::class)->create(['name_en' => 'Counter 9', 'name_bn' => 'কাউন্টার 9', 'holder_id' => $this->owner->id]);
        $this->product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        app(ShiftService::class)->open($till, '0');
    }

    private function bill(string $rate, string $rounding, string $key, string $qty = '3'): TestResponse
    {
        return $this->from(route('sales.pos.index'))->post(route('sales.pos.checkout', ['counter' => 1]), [
            'warehouse_id' => $this->warehouse->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => $this->product->id, 'qty' => $qty, 'rate' => $rate]],
            'rounding_amount' => $rounding,
            'approver_email' => $this->owner->email,
            'approver_password' => 'password',
        ]);
    }

    public function test_the_books_round_the_bill_to_whole_taka_themselves(): void
    {
        $this->bill('150.25', '0.25', 'r-ok')->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'r-ok')->firstOrFail();
        $this->assertSame(0, bccomp('0.25', (string) $bill->rounding_amount, 4), '⛔ খাতার রাউন্ডিং +০.২৫ নয়');
        $this->assertSame(0, bccomp('451', (string) $bill->total, 4), '⛔ বিল পূর্ণ টাকা নয়');
    }

    public function test_a_screen_figure_off_by_more_than_a_paisa_is_refused_and_nothing_is_billed(): void
    {
        $this->bill('150.25', '-0.75', 'r-bad')->assertSessionHasErrors('rounding_amount');
        $this->bill('150.25', '0.20', 'r-bad2')->assertSessionHasErrors('rounding_amount');

        $this->assertSame(0, SalesInvoice::query()->whereIn('idempotency_key', ['r-bad', 'r-bad2'])->count(), '⛔ না-মেলা রাউন্ডিংয়ে বিল বসল');
    }

    public function test_within_a_paisa_the_books_keep_their_own_figure(): void
    {
        $this->bill('150.25', '0.26', 'r-near')->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'r-near')->firstOrFail();
        $this->assertSame(0, bccomp('0.25', (string) $bill->rounding_amount, 4), '⛔ পর্দার ০.২৬ খাতায় বসল');
        $this->assertSame(0, bccomp('451', (string) $bill->total, 4));
    }

    public function test_no_cap_set_means_fifty_paisa_not_no_cap(): void
    {
        app(SettingsService::class)->set('sales.rounding_max', '0');

        $this->bill('150.25', '-500', 'r-big')->assertSessionHasErrors('rounding_amount');
        $this->assertNull(SalesInvoice::query()->where('idempotency_key', 'r-big')->first());
    }

    public function test_vat_outside_the_price_is_in_the_total_and_the_bill_is_whole_taka(): void
    {
        app(SettingsService::class)->set('sales.vat_enabled', true);
        $vat = Tax::query()->create(['company_id' => CompanyContext::id(), 'code' => 'RND-VAT15', 'name_en' => 'VAT 15%',
            'name_bn' => 'ভ্যাট ১৫%', 'rate' => '15', 'kind' => 'vat', 'is_inclusive' => false, 'is_active' => true]);
        $this->product->forceFill(['tax_id' => $vat->id])->save();

        // ⓘ কাউন্টার যা পায় — দামের বাইরের ভ্যাটের হার
        $this->getJson(route('sales.pos.lookup', ['code' => $this->product->code]))->assertOk()
            ->assertJson(fn ($json) => $json->where('vat', fn ($v) => bccomp((string) $v, '15', 4) === 0)->etc());

        // ৯৯.৯৯ + ১৫.০০ = ১১৪.৯৯ → +০.০১ = ১১৫ (পর্দার vitest-এর একই অঙ্ক: pos-bill-box.test.js)
        $this->bill('99.99', '0.01', 'r-vat', '1')->assertSessionHasNoErrors();

        $bill = SalesInvoice::query()->where('idempotency_key', 'r-vat')->firstOrFail();
        $this->assertSame(0, bccomp('15', (string) $bill->tax, 4), '⛔ ভ্যাট ১৫.০০ নয়');
        $this->assertSame(0, bccomp('0.01', (string) $bill->rounding_amount, 4));
        $this->assertSame(0, bccomp('115', (string) $bill->total, 4), '⛔ ভ্যাটসহ বিল পূর্ণ টাকা নয়');
    }

    public function test_rounding_for_is_half_up_in_paisa(): void
    {
        foreach (['100.5000' => '0.5', '100.4900' => '-0.49', '99.6000' => '0.4', '1234.0049' => '-0.0049', '1234.4950' => '0.505', '100' => '0'] as $total => $want) {
            $this->assertSame(0, bccomp($want, SalesInvoiceService::roundingFor((string) $total), 4), "⛔ {$total}-এর রাউন্ডিং {$want} নয়");
        }
    }

    public function test_the_points_code_goes_only_to_this_branchs_customer_and_mails_through_the_queue(): void
    {
        Queue::fake();
        Mail::fake();
        $mine = Customer::query()->inViewedBranch()->whereNotNull('phone')->where('phone', '!=', '')->firstOrFail();
        $mine->forceFill(['email' => 'buyer@example.test'])->save();

        $this->postJson(route('sales.pos.points_otp'), ['customer_id' => $mine->id, 'phone' => (string) $mine->phone])->assertOk();
        Queue::assertPushed(\Illuminate\Queue\CallQueuedClosure::class);
        Mail::assertNothingOutgoing();

        $other = Customer::query()->whereNotIn('id', Customer::query()->inViewedBranch()->select('id'))->first();
        if ($other !== null) {
            $this->postJson(route('sales.pos.points_otp'), ['customer_id' => $other->id, 'phone' => (string) $other->phone])->assertNotFound();
            $this->postJson(route('sales.pos.points_verify'), ['customer_id' => $other->id, 'code' => '123456'])->assertNotFound();
        }
    }

    public function test_the_sms_phones_page_hides_the_points_code(): void
    {
        $row = new SmsOutbox(['body' => 'আপনার পয়েন্টের কোড 482913। কাউকে বলবেন না।', 'source' => 'points_otp']);
        $this->assertStringNotContainsString('482913', $row->shownBody(), '⛔ SMS-ফোনের পাতায় কোড খোলা');
        $this->assertStringContainsString('••••••', $row->shownBody());

        $party = new SmsOutbox(['body' => 'বিল 482913 পরিশোধ হয়েছে', 'source' => 'party']);
        $this->assertSame('বিল 482913 পরিশোধ হয়েছে', $party->shownBody(), 'ⓘ সাধারণ বার্তা আগের মতোই');
    }
}
