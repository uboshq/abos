<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\InvoiceExtra;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ জমা ও ফেরত বিলের সাথে (MRG, ২১ ডিসেম্বর ২০২৬) — ক্রেতা ১,০০০ দিলেন, বিল ৭০০, ফেরত ৩০০: বিল মনে রাখে, রসিদ ও সব বিলের
 *   নকশা ছাপে, পরে বিল খুললেও দেখায় — "মোট ৳৭০০ · নগদ জমা ৳১,০০০ · ফেরত ৳৩০০" ([[InvoiceExtra::tenderLine()]])।
 * ⛔ খাতা বদলায় না: আদায় = বিলের টাকাই। ⓘ ফেরত না থাকলে লাইনই নেই।
 *
 * ভাঙার উপায়: [[PosController::keepTender()]] না ডাকলে প্রথমটা লাল; কোনো বিলের নকশা থেকে লাইন সরালে শেষটা লাল;
 *   ফেরত ছাড়া বিলেও লাইন আঁকলে দ্বিতীয়টা লাল।
 */
final class TheCounterBillKeepsTheMoneyHandedOverAndTheChangeTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();
    }

    public function test_cash_over_the_bill_keeps_what_was_handed_over_and_the_change_and_shows_it(): void
    {
        $this->checkout('700', ['paid' => '1000'])->assertSessionHasNoErrors()->assertRedirect();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $extra = InvoiceExtra::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $change = bcsub('1000', (string) $invoice->total, 4);

        $this->assertSame(0, bccomp((string) $extra->tendered, '1000', 4), '⛔ ক্রেতা কত দিলেন তা বিলে রইল না।');
        $this->assertSame(0, bccomp((string) $extra->change_given, $change, 4), '⛔ ফেরতের অঙ্ক বিলে রইল না।');

        // ⛔ খাতা যেমন ছিল — আদায় বিলের টাকাই, ফেরত খাতায় নেই
        $this->assertSame(0, bccomp($invoice->collectedAmount(), (string) $invoice->total, 4), '⛔ আদায় বিলের টাকার চেয়ে আলাদা — ফেরত খাতায় উঠেছে।');

        $line = (string) $extra->tenderLine((string) $invoice->total, fn (string $a): string => \App\Core\Support\Money::format($a));
        $this->assertStringContainsString(\App\Core\Support\Money::format('1000'), $line);
        $this->assertStringContainsString(\App\Core\Support\Money::format($change), $line);

        // ⭐ পরে বিল খুললেও
        $this->get(route('sales.invoice.show', $invoice))->assertOk()->assertSee('data-tender', false)->assertSee($line);

        // ⭐ রসিদ ও বিলের কাগজ — একই লাইন
        $printed = view('sales::print.partials.invoice-tender', ['tenderInvoice' => $invoice->fresh(['extra'])])->render();
        $this->assertStringContainsString('data-tender', $printed);
    }

    /**
     * ⭐ ৮০মিমির আসল রসিদ — যে নকশা কোম্পানির চলতি, সেটাই আঁকা হয় আর তাতে "নগদ জমা · ফেরত" (mgo হাঁটা, ২১ ডিসেম্বর ২০২৬;
     *   কাউন্টারে হাতে চালানো মালিক নিজে করবেন — PIN অন্য কেউ বসায় না)।
     * ⓘ ছাপার পথ PDF ফেরায়, তাই নকশার ভিউটা ধরে তার উপাত্তে HTML আঁকা হয় ([[TheGadgetCounterFindsAndPrintsThePieceTest]]-এর মতো)।
     */
    public function test_the_thermal_receipt_of_a_counter_bill_prints_the_money_handed_over_and_the_change(): void
    {
        $this->checkout('700', ['paid' => '1000'])->assertSessionHasNoErrors()->assertRedirect();
        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();

        $name = null;
        $data = null;
        \Illuminate\Support\Facades\View::composer('sales::print.invoice-thermal*', function ($v) use (&$name, &$data) {
            $name ??= $v->getName();
            $data ??= $v->getData();
        });

        $this->get(route('sales.print.invoice', ['invoice' => $invoice->id, 'paper' => '80mm']))->assertOk();
        $this->assertNotNull($name, '⛔ ৮০মিমির রসিদের কোনো নকশা আঁকা হয়নি।');

        $html = \Illuminate\Support\Facades\View::make($name, $data)->render();
        $extra = InvoiceExtra::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $line = (string) $extra->tenderLine((string) $invoice->total, fn (string $a): string => \App\Core\Support\Money::format($a));

        $this->assertStringContainsString('data-tender', $html, "⛔ {$name}: রসিদে জমা/ফেরতের লাইন নেই।");
        // ⓘ কাগজ টাকা লেখে নিজের ধাঁচে ($paper->money: "1,000", দশমিক ছাড়া) — তাই লাইনটা ধরে দেখা, Money::format-এর "1,000.00" নয় (Mac রান imp1)
        $this->assertSame(1, preg_match('/<div[^>]*data-tender[^>]*>([^<]*)<\/div>/u', $html, $m), "⛔ {$name}: জমা/ফেরতের লাইন পড়া গেল না।");
        $this->assertMatchesRegularExpression('/1,000(\.00)?\b/u', $m[1], '⛔ রসিদে নগদ জমা নেই।');
        $this->assertMatchesRegularExpression('/\b300(\.00)?\b/u', $m[1], '⛔ রসিদে ফেরত নেই।');
        $this->assertNotSame('', $line);
    }

    public function test_exact_money_leaves_no_line(): void
    {
        $this->checkout('700', ['paid' => '1000'])->assertSessionHasNoErrors()->assertRedirect();
        $this->checkoutPaying(SalesInvoice::query()->latest('id')->firstOrFail());

        $last = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertNull($last->fresh(['extra'])->extra?->tenderLine((string) $last->total, fn (string $a): string => $a));
        $this->get(route('sales.invoice.show', $last))->assertOk()->assertDontSee('data-tender', false);
        $this->assertStringNotContainsString('data-tender', view('sales::print.partials.invoice-tender', ['tenderInvoice' => $last->fresh(['extra'])])->render());
    }

    public function test_several_methods_each_show_their_amount_then_the_change(): void
    {
        $card = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'TNDCASH', 'name_en' => 'Till cash', 'name_bn' => 'ড্রয়ার নগদ',
            'kind' => 'cash', 'account_id' => null, 'is_active' => true,
        ]);

        $this->checkout('700', ['paid' => '1000', 'payments' => [
            ['payment_method_id' => null, 'amount' => '900'],
            ['payment_method_id' => (string) $card->id, 'amount' => '100'],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $extra = $invoice->fresh(['extra'])->extra;
        $this->assertNotNull($extra);
        $this->assertCount(2, (array) $extra->tender_parts);

        app()->setLocale('en');
        $line = (string) $extra->tenderLine((string) $invoice->total, fn (string $a): string => $a);
        $this->assertStringContainsString('Till cash paid', $line);
        $this->assertStringContainsString('Change', $line);
    }

    public function test_every_bill_look_prints_the_line(): void
    {
        $carriers = ['invoice-tender', 'invoice-payments', 'invoice-thermal', 'invoice-world', 'invoice-world-a5', 'invoice-mono-light', 'invoice-mono-light-a5', 'invoice-mono-bold-classic'];
        $dir = base_path('app/Modules/Sales/Resources/views/print');
        $missing = [];

        foreach (glob($dir.'/invoice-*.blade.php') ?: [] as $file) {
            $text = (string) file_get_contents($file);
            $found = false;
            foreach ($carriers as $c) {
                if (str_contains($text, "sales::print.partials.{$c}'")) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $missing[] = basename($file);
            }
        }

        $this->assertSame([], $missing, '⛔ এই বিলের নকশায় জমা ও ফেরতের লাইন নেই।');
        foreach (['invoice-payments', 'invoice-thermal'] as $p) {
            $this->assertStringContainsString("sales::print.partials.invoice-tender'", (string) file_get_contents($dir."/partials/{$p}.blade.php"));
        }
        $this->assertStringContainsString("sales::print.partials.invoice-tender'", (string) file_get_contents(resource_path('views/print/document-body.blade.php')));
    }

    private function checkoutPaying(SalesInvoice $previous): void
    {
        // ⓘ ঠিক বিলের টাকা — ফেরত শূন্য
        $total = (string) $previous->total;
        $this->checkout('700', ['paid' => $total])->assertSessionHasNoErrors()->assertRedirect();
    }

    /** @param  array<string, mixed>  $money */
    private function checkout(string $rate, array $money): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => $rate]],
            ...$money,
        ]);
    }
}
