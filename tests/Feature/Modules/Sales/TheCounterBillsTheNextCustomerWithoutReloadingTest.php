<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\FormIsNotSubmittedTwice;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের দ্রুত পথ — বিল হলে পাতা আবার আসে না, উত্তরেই পরের বিলের যা লাগে (লাইভ মাপ, ২২ ডিসেম্বর ২০২৬: পরিশোধ ২.৮ সে =
 *   alive ০.৩৮ + POST ১.০৬ + কাউন্টারের GET ০.৮৮ + ব্রাউজার ০.৩; [[PosController::checkout()]], [[pos.js]] sendBill)।
 * ⛔ পুরনো পথ থাকে: হেডার না থাকলে (JS বন্ধ, পুরনো ট্যাব) বা কাউন্টার মোডের বাইরে আগের মতো ফেরত-পাঠানো; ফেরানো বিলও ফেরত-পাঠানো,
 *   কার্টসহ — JSON-এর ৪২২ নয়। ⛔ একই `_once` আবার এলে (অফলাইন সারি থেকে) দ্বিতীয় বিল নয়, কাউন্টারে ফেরা।
 */
final class TheCounterBillsTheNextCustomerWithoutReloadingTest extends TestCase
{
    use RefreshDatabase;

    private Customer $walkIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        $settings = app(SettingsService::class);
        $settings->set('sales.screen_pos', true);

        // ⓘ খুচরা গ্রাহক — বাকির সীমা শূন্য, তাই টাকা ছাড়া বিল ফেরে
        $this->walkIn = Customer::query()->orderBy('id')->firstOrFail();
        $this->walkIn->forceFill(['credit_limit' => 0])->save();
        $settings->set('sales.walkin_customer_id', $this->walkIn->id);
    }

    /** @param array<string, string> $headers */
    private function sell(string $paid, string $key, string $once, array $headers = ['X-Counter-Fast' => '1'], bool $counter = true): TestResponse
    {
        return $this->withHeaders($headers)->post(route('sales.pos.checkout'), array_filter([
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'customer_id' => $this->walkIn->id,
            'paid' => $paid,
            'idempotency_key' => $key,
            FormIsNotSubmittedTwice::FIELD => $once,
            'counter' => $counter ? '1' : null,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
        ], fn ($v) => $v !== null));
    }

    private function freshOnce(): string
    {
        return app(FormIsNotSubmittedTwice::class)->newToken();
    }

    public function test_a_sale_answers_with_the_next_bill_not_a_new_page(): void
    {
        $sent = $this->freshOnce();
        $answer = $this->sell('1000', 'fast-1', $sent)->assertOk();
        $invoice = SalesInvoice::query()->where('idempotency_key', 'fast-1')->firstOrFail();

        $this->assertTrue($answer->json('ok'), '⛔ দ্রুত পথের উত্তরে ok নেই।');
        $this->assertStringContainsString((string) $invoice->document_no, (string) $answer->json('saved'), '⛔ "বিল হলো"-র লেখায় বিল নম্বর নেই।');
        $this->assertSame((string) $invoice->document_no, $answer->json('last.no'), '⛔ F10/F12 এই বিলে যায় না।');
        $this->assertStringContainsString('/print/', (string) $answer->json('print_url'), '⛔ ছাপার ঠিকানা নেই।');
        $this->assertSame($answer->json('print_url'), $answer->json('last.print'));
        $this->assertIsArray($answer->json('display_paid'), '⛔ ক্রেতার ডিসপ্লের "পরিশোধ" নেই।');
        $this->assertSame($this->walkIn->id, $answer->json('customer.id'), '⛔ বিলের গ্রাহকের নতুন বাকি/পয়েন্ট নেই।');
        $this->assertArrayHasKey('due', (array) $answer->json('customer'));

        $next = (string) $answer->json('once');
        $this->assertNotSame('', $next, '⛔ পরের বিলের এককালীন চিহ্ন নেই — পাতা আবার আসে না, তাই দ্বিতীয় বিল "আগেই জমা" হত।');
        $this->assertNotSame($sent, $next);
        $this->assertSame(route('sales.pos.index', ['counter' => 1]), $answer->headers->get('X-Form-Result'));

        // ⭐ পরের বিল নতুন চিহ্নে — দ্বিতীয় বিক্রিও উত্তরে, দ্বিতীয় বিল হয়
        $this->sell('1000', 'fast-2', $next)->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(2, SalesInvoice::query()->whereIn('idempotency_key', ['fast-1', 'fast-2'])->count());
    }

    /** ⭐ রসিদ নিজে থেকে ছাপা বন্ধ — ছাপার জানালা খোলে না, কিন্তু "আবার ছাপা" যায় */
    public function test_the_shop_can_stop_the_receipt_from_printing_by_itself(): void
    {
        app(SettingsService::class)->set('pos.receipt.auto', false);

        $answer = $this->sell('1000', 'quiet-1', $this->freshOnce())->assertOk()->assertJsonPath('ok', true);
        $this->assertNull($answer->json('print_url'), '⛔ বন্ধ থাকলেও রসিদ ছাপতে যায়।');
        $this->assertStringContainsString('/print/', (string) $answer->json('last.print'), '⛔ শেষ বিল আবার ছাপা যায় না।');

        // ⓘ আগের পথ (হেডার ছাড়া) — `withHeaders()` হেডার জমিয়ে রাখে, তাই আগে মোছা
        $this->flushHeaders()->sell('1000', 'quiet-2', $this->freshOnce(), [])->assertRedirect();
        $this->assertNull(session('print_url'));
    }

    public function test_the_same_once_again_lands_on_the_counter_and_makes_no_second_bill(): void
    {
        $once = $this->freshOnce();
        $this->sell('1000', 'again-1', $once)->assertOk();

        // ⓘ অফলাইন সারি থেকে আবার — উত্তর হারিয়েছিল, বিলটা আসলে হয়ে গেছে
        $this->sell('1000', 'again-1', $once, ['X-ABOS-Offline-Bill' => '1'])
            ->assertRedirect(route('sales.pos.index', ['counter' => 1]));
        $this->assertSame(1, SalesInvoice::query()->where('idempotency_key', 'again-1')->count(), '⛔ একই বিল দুবার।');
    }

    public function test_a_refused_bill_still_goes_back_with_its_errors_not_a_json_422(): void
    {
        $this->sell('0', 'refused-1', $this->freshOnce())->assertRedirect()->assertSessionHasErrors();
        $this->assertSame(0, SalesInvoice::query()->where('idempotency_key', 'refused-1')->where('status', '!=', 'draft')->count());
    }

    public function test_without_the_header_or_outside_the_counter_the_old_redirect_stays(): void
    {
        $this->sell('1000', 'old-1', $this->freshOnce(), [])
            ->assertRedirect(route('sales.pos.index', ['counter' => 1]))
            ->assertSessionHas('print_url')
            ->assertSessionHas('display_paid');

        $this->sell('1000', 'old-2', $this->freshOnce(), ['X-Counter-Fast' => '1'], false)
            ->assertRedirect(route('sales.pos.index', ['counter' => 1]))
            ->assertSessionHas('print_url');
    }
}
