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

        $tip = Tip::query()->firstOrFail();
        $this->assertSame(['Tania', '100.0000'], [$tip->professional_name, (string) $tip->amount]);
        $this->assertNotNull($tip->voucher_id);
        $this->assertDatabaseHas('voucher_lines', [
            'voucher_id' => $tip->voucher_id,
            'account_id' => StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id,
        ]);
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

        $retail = Product::query()->where('is_service', false)->where('is_active', true)->firstOrFail();
        $this->post(route('beauty.checkout.store', $ticket->public_id), [
            'warehouse_id' => $this->warehouse, 'services' => [['product_id' => $retail->id]],
        ])->assertSessionHasErrors('services');
        $this->assertSame(QueueTicket::SERVING, $ticket->fresh()->state);
    }
}
