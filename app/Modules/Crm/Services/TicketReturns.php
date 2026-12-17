<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\DocumentStatus;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketReturn;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * অভিযোগ থেকে পণ্য-ফেরত (RMA; CRM ফাঁক-তালিকা) — ফেরত হয় Sales-এর নিজের ফেরতের কাগজে (মাল ফেরা, খরচ, বিলের হিসাব, সই
 * সব সেখানে); CRM কেবল অভিযোগের সাথে বিল আর ফেরত জোড়ে।
 *
 * ⛔ বিল কেবল সেই অভিযোগের গ্রাহকের, নিশ্চিত, একই কোম্পানির আর শাখার (গ্রাহক শাখায় আলাদা — মালিকের নিয়ম)।
 * ⛔ ফেরত কেবল সেই গ্রাহকের, বাতিল নয়; একটা ফেরত একটাই অভিযোগে।
 * ⓘ "সম্ভবত এই অভিযোগের" — অভিযোগ খোলার পরে সেই গ্রাহকের যে ফেরত এখনো কোথাও জোড়া নয়; জোড়া হয় হাতে, নিজে থেকে নয়।
 */
final class TicketReturns
{
    public function setBill(Ticket $ticket, ?int $invoiceId): void
    {
        if ($invoiceId !== null) {
            $this->mustBe($ticket->customer_id !== null, 'The complaint has no customer to match a bill to.');
            $ok = SalesInvoice::query()->whereKey($invoiceId)->where('company_id', $ticket->company_id)
                ->where('customer_id', $ticket->customer_id)->where('branch_id', $ticket->branch_id)
                ->where('status', DocumentStatus::CONFIRMED)->exists();
            $this->mustBe($ok, 'That bill is not this customer\'s.');
        }
        $ticket->invoice_id = $invoiceId;
        $ticket->save();
    }

    public function attach(Ticket $ticket, int $returnId, ?int $by = null): TicketReturn
    {
        $this->mustBe($ticket->customer_id !== null, 'The complaint has no customer to match a return to.');
        $return = SalesReturn::query()->whereKey($returnId)->where('company_id', $ticket->company_id)
            ->where('customer_id', $ticket->customer_id)->where('status', '!=', DocumentStatus::CANCELLED)->first();
        $this->mustBe($return !== null, 'That return is not this customer\'s.');
        $this->mustBe(! TicketReturn::query()->where('sales_return_id', $returnId)->exists(), 'That return already belongs to a complaint.');

        return TicketReturn::query()->create(['company_id' => $ticket->company_id, 'ticket_id' => $ticket->id,
            'sales_return_id' => $returnId, 'linked_by' => $by]);
    }

    /** @return Collection<int, SalesReturn> */
    public function linked(Ticket $ticket): Collection
    {
        $ids = TicketReturn::query()->where('ticket_id', $ticket->id)->pluck('sales_return_id');

        return $ids->isEmpty() ? collect() : SalesReturn::query()->whereKey($ids->all())->orderBy('id')->get();
    }

    /** @return Collection<int, SalesReturn> অভিযোগ খোলার পরে সেই গ্রাহকের, এখনো কোথাও জোড়া নয় */
    public function maybe(Ticket $ticket): Collection
    {
        if ($ticket->customer_id === null) {
            return collect();
        }

        return SalesReturn::query()->where('company_id', $ticket->company_id)->where('customer_id', $ticket->customer_id)
            ->where('status', '!=', DocumentStatus::CANCELLED)
            ->where('created_at', '>=', $ticket->created_at)
            ->whereNotIn('id', TicketReturn::query()->select('sales_return_id'))
            ->orderBy('id')->limit(20)->get();
    }

    /** @return Collection<int, SalesInvoice> বেছে নেওয়ার জন্য — গ্রাহকের শেষ ৫০টা নিশ্চিত বিল, অভিযোগের শাখায় */
    public function bills(Ticket $ticket): Collection
    {
        if ($ticket->customer_id === null) {
            return collect();
        }

        return SalesInvoice::query()->where('company_id', $ticket->company_id)->where('customer_id', $ticket->customer_id)
            ->where('branch_id', $ticket->branch_id)->where('status', DocumentStatus::CONFIRMED)
            ->orderByDesc('trx_date')->orderByDesc('id')->limit(50)->get(['id', 'document_no', 'trx_date']);
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
