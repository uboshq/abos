<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Tip;
use App\Core\Engines\Queue\QueueEngine;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি — সেবা শেষে বিল (নমুনা ট্যাব ৫; abos-64-এর ভাগ)।
 *
 * দাবি:
 * - "শেষ ও বিল": সেবা + সার্ভিস চার্জ কাউন্টারে একটা ধরে রাখা বিল; টোকেন শেষ, বিলের নম্বর পাশে।
 * - টিপ বিলের লাইন নয় — আদায়ের ভাউচার, ক্রেডিট ২১৫৮ কর্মীর প্রাপ্য টিপ; কর্মীর নামে সারি।
 * - ⛔ টিপ আছে অথচ টাকার খাত নেই = থামে; ⛔ চেয়ারে না বসা টোকেনের বিল হয় না; ⛔ সেবার ঘরে খুচরা পণ্য নয়।
 */
final class TheSalonBillGoesToTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private Product $facial;

    private int $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        // ⓘ সেলুনের বিল কাউন্টারে শেষ হয় — সেলুনের ধরনে কাউন্টার চালু (PlatformModules), ডিপোর নমুনা কোম্পানিতে হাতে (bq2: POST /sales/pos 404)
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->facial = Product::query()->create([
            'code' => 'BW-FACIAL', 'name_en' => 'Facial', 'name_bn' => 'ফেসিয়াল', 'is_service' => true, 'sale_price' => '2500',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
    }

    private function seated(): QueueTicket
    {
        $desk = app(QueueEngine::class);
        $id = $desk->issue($this->branch, ['name' => 'Sharmin']);
        $desk->serve($id, 'Room 1');

        return QueueTicket::query()->findOrFail($id);
    }

    public function test_the_bill_waits_at_the_counter_with_the_service_charge_and_the_tip_goes_to_staff(): void
    {
        app(SettingsService::class)->set('beauty.service_charge_percent', '10');
        $ticket = $this->seated();
        $cash = (int) app(VoucherService::class)->moneyAccounts()->first()->id;

        $this->get(route('beauty.checkout.create', $ticket->public_id))->assertOk()->assertSee('data-beauty-checkout', false);
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $this->warehouse,
            'services' => [['product_id' => $this->facial->id, 'by' => 'Tania']],
            'tips' => [['name' => 'Tania', 'amount' => '100']],
            'money_account_id' => $cash,
        ])->assertSessionHasNoErrors()->assertRedirect(route('beauty.queue.index'));

        $ticket->refresh();
        $this->assertSame(QueueTicket::DONE, $ticket->state);
        $invoice = SalesInvoice::query()->findOrFail($ticket->sales_invoice_id);
        $this->assertNotNull($invoice->parked_at, 'বিল কাউন্টারে ধরে রাখা');
        $rates = $invoice->lines->map(fn ($l) => bcadd((string) $l->rate, '0', 2))->sort()->values()->all();
        $this->assertSame(['250.00', '2500.00'], $rates, 'সেবা ২৫০০ + সার্ভিস চার্জ ১০% = ২৫০');

        // ⛔ ধরে রাখা বিলে টিপ খাতায় নয় (Tab3-এর review, ১৯ ডিসেম্বর) — সারি আছে, ভাউচার নেই, কমিশন/পুলে গোনা নয়
        $tipsAccount = StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id;
        $tip = Tip::unposted()->firstOrFail();
        $this->assertSame(['Tania', '100.0000'], [$tip->professional_name, (string) $tip->amount]);
        $this->assertNull($tip->voucher_id);
        $this->assertSame(0, Tip::query()->count(), 'না-বসা টিপ গোনার বাইরে');
        $this->assertDatabaseMissing('voucher_lines', ['account_id' => $tipsAccount]);

        // ⓘ কাউন্টারে বিল শেষ (আসল checkout রুট) → নিশ্চিত → টিপের ভাউচার একবারই
        $this->finishAtTheCounter($invoice);
        $tip->refresh();
        $this->assertNotNull($tip->voucher_id);
        $this->assertDatabaseHas('voucher_lines', ['voucher_id' => $tip->voucher_id, 'account_id' => $tipsAccount]);
        $this->assertSame(1, Tip::query()->count());
        $this->assertSame(['prepaid' => 0, 'tips' => 0, 'failed' => 0], app(\App\Modules\Beauty\Services\BeautyCheckout::class)->settle((int) $invoice->id), 'দুবার নয়');
    }

    public function test_a_dropped_held_bill_leaves_nothing_in_the_books(): void
    {
        $ticket = $this->seated();
        $cash = (int) app(VoucherService::class)->moneyAccounts()->first()->id;
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $this->warehouse,
            'services' => [['product_id' => $this->facial->id, 'by' => 'Tania']],
            'tips' => [['name' => 'Tania', 'amount' => '100']],
            'money_account_id' => $cash,
        ])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->findOrFail($ticket->fresh()->sales_invoice_id);
        $invoice->delete(); // ⓘ ক্যাশিয়ার ধরে রাখা বিলটা ফেলে দিলেন

        $this->assertDatabaseMissing('voucher_lines', ['account_id' => StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id]);
        $this->assertSame(0, Tip::query()->count());
        $this->assertSame(['prepaid' => 0, 'tips' => 0, 'failed' => 0], app(\App\Modules\Beauty\Services\BeautyCheckout::class)->settle((int) $invoice->id));
    }

    /**
     * The counter takes a salon bill worth nothing without asking for money or a price (demo walk, 19 Dec 2026: "paid is
     * required" and "rate must be above 0" left the bill held for ever) - but the books take it only when every line was
     * paid before (a package or a member's free session; [[APackageOrWalletPaysForTheServiceAtTheBillTest]]). Here the 0
     * was written by hand, so the bill stays held. A counter sale of its own still needs a price on every line.
     */
    public function test_a_salon_bill_worth_nothing_passes_the_counter_form_but_reaches_the_books_only_when_paid_before(): void
    {
        $ticket = $this->seated();
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $this->warehouse,
            'services' => [['product_id' => $this->facial->id, 'by' => 'Tania']],
        ])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::query()->findOrFail($ticket->refresh()->sales_invoice_id);
        // a 0 put on the line by hand - no package, no member's session behind it
        $invoice->lines()->update(['rate' => 0, 'amount' => 0]);
        $invoice->forceFill(['subtotal' => 0, 'total' => 0])->save();

        $resumed = app(\App\Modules\Sales\Services\PosService::class)->resume($invoice->fresh());
        $lines = $resumed->lines->map(fn ($l): array => ['product_id' => $l->product_id, 'qty' => (string) $l->qty, 'rate' => '0'])->values()->all();
        $this->post(route('sales.pos.checkout'), ['resumed_invoice_id' => $invoice->id, 'warehouse_id' => $this->warehouse, 'lines' => $lines])
            ->assertSessionDoesntHaveErrors(['paid', 'lines.0.rate'])
            ->assertSessionHasErrors(['lines' => __('sales::validation.zero_value_invoice')]);
        $this->assertSame(DocumentStatus::DRAFT, $invoice->fresh()->status, 'not paid before - the books refuse a bill worth nothing');

        // ⛔ the owner's rule for the counter's own sale: no line without a price, and the money field is asked for
        $this->post(route('sales.pos.checkout'), ['warehouse_id' => $this->warehouse, 'lines' => [['product_id' => $this->facial->id, 'qty' => '1', 'rate' => '0']]])
            ->assertSessionHasErrors(['lines.0.rate', 'paid']);
    }

    /** কাউন্টারে ধরে রাখা বিল খুলে শেষ — আসল checkout রুট, যেমন ক্যাশিয়ার করেন */
    private function finishAtTheCounter(SalesInvoice $invoice): void
    {
        $resumed = app(\App\Modules\Sales\Services\PosService::class)->resume($invoice->fresh());
        $lines = [];
        $total = '0';
        foreach ($resumed->lines as $line) {
            $lines[] = ['product_id' => $line->product_id, 'qty' => '1', 'rate' => (string) $line->rate];
            $total = bcadd($total, (string) $line->rate, 4);
        }
        $this->post(route('sales.pos.checkout'), ['resumed_invoice_id' => $invoice->id, 'warehouse_id' => $this->warehouse, 'paid' => $total, 'lines' => $lines])
            ->assertSessionHasNoErrors();
        $this->assertContains($invoice->fresh()->status, DocumentStatus::POSTED, 'বিল নিশ্চিত');
    }

    public function test_a_tip_without_a_money_account_or_a_ticket_not_in_the_chair_is_refused(): void
    {
        $ticket = $this->seated();
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $this->warehouse,
            'services' => [['product_id' => $this->facial->id]],
            'tips' => [['name' => 'Tania', 'amount' => '50']],
        ])->assertSessionHasErrors('money_account_id');

        $waiting = app(QueueEngine::class)->issue($this->branch, ['name' => 'Next']);
        $this->post(route('beauty.checkout.store', QueueTicket::query()->findOrFail($waiting)->public_id), [
            'warehouse_id' => $this->warehouse, 'services' => [['product_id' => $this->facial->id]],
        ])->assertSessionHasErrors('state');

        // ⛔ অন্য শাখার গুদাম নয়; হাতে লেখা দর ০ নয় (Tab3-এর review, ১৯ ডিসেম্বর)
        $elsewhere = (int) Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('branch_id', '!=', $ticket->branch_id)->value('id');
        $this->assertGreaterThan(0, $elsewhere, 'ডেমোতে আরেক শাখার গুদাম');
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $elsewhere, 'services' => [['product_id' => $this->facial->id]],
        ])->assertSessionHasErrors('warehouse_id');
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $this->warehouse, 'services' => [['product_id' => $this->facial->id, 'rate' => '0']],
        ])->assertSessionHasErrors('services.0.rate');

        $retail = Product::query()->where('is_service', false)->where('is_active', true)->firstOrFail();
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $this->warehouse, 'services' => [['product_id' => $retail->id]],
        ])->assertSessionHasErrors('services');
        $this->assertSame(QueueTicket::SERVING, $ticket->fresh()->state);
    }
}
