<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Models\VoucherAllocation;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Collection;

/**
 * Restaurant > Payments - what each billed order brought in, by way (cash / card / MFS) and by waiter ([[PaymentController]]).
 *
 * Each receipt counts only the share that sat on THIS bill (CO, 19 Dec 2026 - the page summed a receipt's whole amount):
 *   - a receipt written against the bill alone counts its amount;
 *   - a receipt that pays several bills counts only its allocation row for this bill ([[VoucherAllocation]]);
 *   - a receipt bigger than the bill counts no more than the bill - the rest is the guest's advance, not this bill's takings.
 * So "by way" adds up to "paid", and "paid" never passes "billed".
 * All receipts of the day's bills come in two queries, not two per order.
 */
final class RestaurantTakings
{
    /**
     * @param  Collection<int, RestOrder>  $orders  with 'invoice' loaded
     * @return array{rows: list<array{order: RestOrder, total: string, paid: string, due: string, receipts: Collection<int, Voucher>}>,
     *               sum: array{billed: string, paid: string, waiting: int, by_way: array<string, string>, by_waiter: array<string, string>}}
     */
    public function of(Collection $orders): array
    {
        $shares = $this->shares($orders->filter(fn (RestOrder $o) => $o->status === RestOrder::PAID && $o->invoice !== null)
            ->map(fn (RestOrder $o) => $o->invoice)->values());

        $rows = [];
        $sum = ['billed' => '0', 'paid' => '0', 'waiting' => 0, 'by_way' => [], 'by_waiter' => []];

        foreach ($orders as $o) {
            $invoice = $o->invoice;
            $total = bcadd((string) ($invoice?->total ?? '0'), '0', 4);
            /** @var Collection<int, Voucher> $receipts */
            $receipts = $invoice !== null ? ($shares[(int) $invoice->id] ?? collect()) : collect();
            $paid = '0';
            foreach ($receipts as $r) {
                $paid = bcadd($paid, (string) $r->amount, 4);
            }

            $sum['billed'] = bcadd($sum['billed'], $total, 4);
            $sum['paid'] = bcadd($sum['paid'], $paid, 4);
            $sum['waiting'] += $o->status === RestOrder::BILLED ? 1 : 0;
            foreach ($receipts as $r) {
                $way = (string) ($r->instrument ?: 'cash');
                $sum['by_way'][$way] = bcadd($sum['by_way'][$way] ?? '0', (string) $r->amount, 4);
            }
            $waiter = (string) ($o->waiter?->name ?? '—');
            $sum['by_waiter'][$waiter] = bcadd($sum['by_waiter'][$waiter] ?? '0', $total, 4);

            $rows[] = ['order' => $o, 'total' => $total, 'paid' => $paid, 'due' => bcsub($total, $paid, 4), 'receipts' => $receipts];
        }

        return ['rows' => $rows, 'sum' => $sum];
    }

    /**
     * Posted receipts per bill, each carrying only its share on that bill as `amount` (a copy - nothing is saved), capped at the bill.
     *
     * @param  Collection<int, SalesInvoice>  $invoices
     * @return array<int, Collection<int, Voucher>>
     */
    private function shares(Collection $invoices): array
    {
        if ($invoices->isEmpty()) {
            return [];
        }

        $type = SalesInvoice::drillSourceType();
        $ids = $invoices->map(fn (SalesInvoice $i) => (int) $i->id)->all();
        $columns = ['id', 'public_id', 'document_no', 'amount', 'instrument', 'against_id'];

        /** @var array<int, list<array{voucher: Voucher, share: string}>> $found */
        $found = [];

        // a receipt against one bill only
        Voucher::query()->where('type', Voucher::RECEIPT)->where('against_type', $type)->whereIn('against_id', $ids)->posted()
            ->orderBy('id')->get($columns)
            ->each(function (Voucher $v) use (&$found): void {
                $found[(int) $v->against_id][] = ['voucher' => $v, 'share' => (string) $v->amount];
            });

        // a receipt that pays several bills - only its row for this bill
        VoucherAllocation::query()->where('against_type', $type)->whereIn('against_id', $ids)
            ->whereHas('voucher', fn ($v) => $v->where('type', Voucher::RECEIPT)->posted())
            ->with(['voucher' => fn ($v) => $v->select($columns)])
            ->orderBy('voucher_id')->get(['id', 'voucher_id', 'against_id', 'amount'])
            ->each(function (VoucherAllocation $a) use (&$found): void {
                if ($a->voucher !== null) {
                    $found[(int) $a->against_id][] = ['voucher' => $a->voucher, 'share' => (string) $a->amount];
                }
            });

        $out = [];
        foreach ($invoices as $invoice) {
            $left = bcadd((string) $invoice->total, '0', 4);
            $list = collect();
            foreach ($found[(int) $invoice->id] ?? [] as $hit) {
                $share = bccomp($hit['share'], $left, 4) > 0 ? $left : bcadd($hit['share'], '0', 4);
                if (bccomp($share, '0', 4) <= 0) {
                    continue;
                }
                $left = bcsub($left, $share, 4);
                $copy = clone $hit['voucher'];
                $copy->setAttribute('amount', $share);
                $list->push($copy);
            }
            $out[(int) $invoice->id] = $list;
        }

        return $out;
    }
}
