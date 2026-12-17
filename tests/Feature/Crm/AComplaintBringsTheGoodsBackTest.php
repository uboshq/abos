<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketReturn;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ অভিযোগ থেকে পণ্য-ফেরত (RMA; CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬) — ফেরত Sales-এর কাগজেই, CRM কেবল জোড়ে।
 *
 * - বিল কেবল সেই গ্রাহকের, নিশ্চিত, অভিযোগের শাখার; অন্যের বিলে না।
 * - অভিযোগের পাতায় "ফেরত শুরু" লিংক Sales-এর ফেরতের ফর্মে, বিল বসানো।
 * - অভিযোগের পরে সেই গ্রাহকের ফেরত জোড়া যায়; অন্যের ফেরত না; একটা ফেরত একটাই অভিযোগে।
 */
final class AComplaintBringsTheGoodsBackTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    private Customer $customer;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        [$this->customer, $this->other] = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->take(2)->get()->all();
        foreach ([$this->customer, $this->other] as $c) {
            $c->forceFill(['branch_id' => $this->branch])->saveQuietly();
        }
    }

    private function bill(Customer $c, string $no): SalesInvoice
    {
        return SalesInvoice::query()->create(['document_no' => $no, 'customer_id' => $c->id, 'branch_id' => $this->branch,
            'trx_date' => now()->subDays(3)->toDateString(), 'due_on' => now()->addDays(10)->toDateString(),
            'subtotal' => '500', 'discount' => '0', 'tax' => '0', 'total' => '500', 'status' => DocumentStatus::CONFIRMED]);
    }

    private function returned(Customer $c, string $no): SalesReturn
    {
        return SalesReturn::query()->create(['document_no' => $no, 'customer_id' => $c->id, 'branch_id' => $this->branch,
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'trx_date' => today()->toDateString(), 'subtotal' => '0', 'tax' => '0', 'total' => '0', 'status' => DocumentStatus::DRAFT]);
    }

    private function ticket(): Ticket
    {
        return app(TicketDesk::class)->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => 'Broken carton']);
    }

    public function test_only_this_customers_bill_is_set_and_the_page_offers_the_sales_return_form_with_it(): void
    {
        $ticket = $this->ticket();
        $mine = $this->bill($this->customer, 'INV-RMA-1');
        $theirs = $this->bill($this->other, 'INV-RMA-2');

        $this->post(route('crm.ticket.bill', $ticket->id), ['invoice_id' => $theirs->id])->assertSessionHasErrors('invoice_id');
        $this->assertNull($ticket->fresh()->invoice_id);

        $this->post(route('crm.ticket.bill', $ticket->id), ['invoice_id' => $mine->id])->assertSessionHasNoErrors();
        $this->assertSame($mine->id, (int) $ticket->fresh()->invoice_id);

        $this->get(route('crm.ticket.show', $ticket->id))->assertOk()
            ->assertSee('INV-RMA-1')
            ->assertSee(route('sales.return.create', ['sales_invoice_id' => $mine->id]), false);
    }

    public function test_a_return_of_this_customer_after_the_complaint_is_attached_once_and_shown(): void
    {
        $ticket = $this->ticket();
        $ret = $this->returned($this->customer, 'SR-RMA-1');
        $foreign = $this->returned($this->other, 'SR-RMA-2');

        $this->get(route('crm.ticket.show', $ticket->id))->assertOk()->assertSee('SR-RMA-1')->assertDontSee('SR-RMA-2');

        $this->post(route('crm.ticket.return.attach', $ticket->id), ['sales_return_id' => $foreign->id])->assertSessionHasErrors('sales_return_id');
        $this->post(route('crm.ticket.return.attach', $ticket->id), ['sales_return_id' => $ret->id])->assertSessionHasNoErrors();
        $this->assertSame(1, TicketReturn::query()->where('ticket_id', $ticket->id)->count());

        $second = $this->ticket();
        $this->post(route('crm.ticket.return.attach', $second->id), ['sales_return_id' => $ret->id])->assertSessionHasErrors('sales_return_id');

        $this->get(route('crm.ticket.show', $ticket->id))->assertOk()->assertSee(route('sales.return.show', $ret->id), false);
    }
}
