<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketReturn;
use App\Core\Contracts\CustomerSalesPapers;
use App\Core\Support\SalesPaperRow;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * অভিযোগ থেকে পণ্য-ফেরত (RMA; CRM ফাঁক-তালিকা) — ফেরত হয় Sales-এর নিজের ফেরতের কাগজে (মাল ফেরা, খরচ, বিলের হিসাব, সই
 * সব সেখানে); CRM কেবল অভিযোগের সাথে বিল আর ফেরত জোড়ে।
 *
 * ⛔ বিল কেবল সেই অভিযোগের গ্রাহকের, নিশ্চিত, একই কোম্পানির আর শাখার (গ্রাহক শাখায় আলাদা — মালিকের নিয়ম)।
 * ⛔ ফেরত কেবল সেই গ্রাহকের, বাতিল নয়; একটা ফেরত একটাই অভিযোগে।
 * ⓘ বিক্রির কাগজ পড়া হয় বিক্রয়ের চুক্তি দিয়ে ([[CustomerSalesPapers]], রিভিউ ৫) — বিক্রয় বন্ধ হলে বিল বা ফেরত নেই।
 * ⓘ "সম্ভবত এই অভিযোগের" — অভিযোগ খোলার পরে সেই গ্রাহকের যে ফেরত এখনো কোথাও জোড়া নয়; জোড়া হয় হাতে, নিজে থেকে নয়।
 */
final class TicketReturns
{
    public function __construct(private readonly CustomerSalesPapers $papers) {}

    public function setBill(Ticket $ticket, ?int $invoiceId): void
    {
        if ($invoiceId !== null) {
            $this->mustBe($ticket->customer_id !== null, 'The complaint has no customer to match a bill to.');
            $ok = $this->papers->isConfirmedBillOf($invoiceId, (int) $ticket->company_id, (int) $ticket->customer_id, (int) $ticket->branch_id);
            $this->mustBe($ok, 'That bill is not this customer\'s.');
        }
        $ticket->invoice_id = $invoiceId;
        $ticket->save();
    }

    public function attach(Ticket $ticket, int $returnId, ?int $by = null): TicketReturn
    {
        $this->mustBe($ticket->customer_id !== null, 'The complaint has no customer to match a return to.');
        $ok = $this->papers->isLiveReturnOf($returnId, (int) $ticket->company_id, (int) $ticket->customer_id);
        $this->mustBe($ok, 'That return is not this customer\'s.');
        $this->mustBe(! TicketReturn::query()->where('sales_return_id', $returnId)->exists(), 'That return already belongs to a complaint.');

        return TicketReturn::query()->create(['company_id' => $ticket->company_id, 'ticket_id' => $ticket->id,
            'sales_return_id' => $returnId, 'linked_by' => $by]);
    }

    /** @return Collection<int, SalesPaperRow> */
    public function linked(Ticket $ticket): Collection
    {
        $ids = TicketReturn::query()->where('ticket_id', $ticket->id)->pluck('sales_return_id')->map(fn ($id) => (int) $id)->values()->all();

        return collect($this->papers->returns($ids));
    }

    /** @return Collection<int, SalesPaperRow> অভিযোগ খোলার পরে সেই গ্রাহকের, এখনো কোথাও জোড়া নয় */
    public function maybe(Ticket $ticket): Collection
    {
        if ($ticket->customer_id === null) {
            return collect();
        }

        return collect($this->papers->returnsSince((int) $ticket->company_id, (int) $ticket->customer_id,
            \Carbon\CarbonImmutable::parse($ticket->created_at), TicketReturn::query()->select('sales_return_id')));
    }

    /** @return Collection<int, SalesPaperRow> বেছে নেওয়ার জন্য — গ্রাহকের শেষ ৫০টা নিশ্চিত বিল, অভিযোগের শাখায় */
    public function bills(Ticket $ticket): Collection
    {
        if ($ticket->customer_id === null) {
            return collect();
        }

        return collect($this->papers->confirmedBills((int) $ticket->company_id, (int) $ticket->customer_id, (int) $ticket->branch_id));
    }

    /** অভিযোগে জোড়া বিলের নম্বর — বিক্রয় বন্ধ হলে null */
    public function billNo(Ticket $ticket): ?string
    {
        return $ticket->invoice_id ? $this->papers->billNo((int) $ticket->invoice_id) : null;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
