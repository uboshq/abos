<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\CustomerSalesPapers;
use App\Core\Support\DocumentStatus;
use App\Core\Support\SalesPaperRow;
use App\Modules\Sales\Models\Collection as SalesCollection;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * গ্রাহকের বিক্রির কাগজ, বিক্রয়ের দিক থেকে — CRM-এর টাইমলাইন, সেগমেন্ট, জরিপ, স্তর আর অভিযোগের ফেরত ([[CustomerSalesPapers]])।
 *
 * ⓘ প্রশ্নগুলো CRM-এ যেমন ছিল হুবহু তেমন — কেবল জায়গা বদল (CRM রিভিউ ৫)।
 */
final class SalesCustomerPapers implements CustomerSalesPapers
{
    public function buyersSince(int $companyId, string $since): ?Builder
    {
        return SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', DocumentStatus::POSTED)->where('trx_date', '>=', $since)
            ->whereNotNull('customer_id')->select('customer_id');
    }

    public function buyerBranchesSince(int $companyId, string $since): array
    {
        return SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', DocumentStatus::POSTED)->where('trx_date', '>=', $since)
            ->select('customer_id', DB::raw('max(branch_id) as branch_id'))->groupBy('customer_id')->get()
            ->mapWithKeys(fn ($row) => [(int) $row->customer_id => (int) $row->branch_id])->all();
    }

    public function billFigures(string $since, string $until, ?int $customerId = null): array
    {
        $rows = SalesInvoice::query()
            ->whereIn('status', DocumentStatus::POSTED)
            ->whereNotNull('customer_id')
            ->whereBetween('trx_date', [$since, $until])
            ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
            ->groupBy('customer_id')
            ->reorder()
            ->get([DB::raw('customer_id'), DB::raw('SUM(total) as sales'), DB::raw('COUNT(*) as bills')]);

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->customer_id] = [(string) $row->sales, (int) $row->bills];
        }

        return $out;
    }

    public function timeline(int $customerId, array $statuses, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): array
    {
        $out = [];
        foreach ([['bill', SalesInvoice::class, 'total'], ['collection', SalesCollection::class, 'amount'], ['return', SalesReturn::class, 'total']] as [$kind, $model, $money]) {
            $query = $model::query()->where('customer_id', $customerId)->whereIn('status', $statuses);
            if ($from !== null) {
                $query->where('trx_date', '>=', $from->toDateString());
            }
            if ($to !== null) {
                $query->where('trx_date', '<=', $to->toDateString());
            }
            $rows = $query->orderByDesc('trx_date')->orderByDesc('id')->limit($limit)
                ->get(['id', 'document_no', 'trx_date', $money, 'status']);
            foreach ($rows as $row) {
                $out[] = $this->row($kind, $row, $money, $model);
            }
        }

        return $out;
    }

    public function isConfirmedBillOf(int $invoiceId, int $companyId, int $customerId, int $branchId): bool
    {
        return SalesInvoice::query()->whereKey($invoiceId)->where('company_id', $companyId)
            ->where('customer_id', $customerId)->where('branch_id', $branchId)
            ->where('status', DocumentStatus::CONFIRMED)->exists();
    }

    public function confirmedBills(int $companyId, int $customerId, int $branchId, int $limit = 50): array
    {
        return SalesInvoice::query()->where('company_id', $companyId)->where('customer_id', $customerId)
            ->where('branch_id', $branchId)->where('status', DocumentStatus::CONFIRMED)
            ->orderByDesc('trx_date')->orderByDesc('id')->limit($limit)->get(['id', 'document_no', 'trx_date', 'total', 'status'])
            ->map(fn ($row) => $this->row('bill', $row, 'total', SalesInvoice::class))->values()->all();
    }

    public function billNo(int $invoiceId): ?string
    {
        $no = SalesInvoice::query()->whereKey($invoiceId)->value('document_no');

        return $no === null ? null : (string) $no;
    }

    public function isLiveReturnOf(int $returnId, int $companyId, int $customerId): bool
    {
        return SalesReturn::query()->whereKey($returnId)->where('company_id', $companyId)
            ->where('customer_id', $customerId)->where('status', '!=', DocumentStatus::CANCELLED)->exists();
    }

    public function returns(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return SalesReturn::query()->whereKey($ids)->orderBy('id')->get()
            ->map(fn ($row) => $this->row('return', $row, 'total', SalesReturn::class))->values()->all();
    }

    public function returnsSince(int $companyId, int $customerId, CarbonImmutable $since, Builder $taken, int $limit = 20): array
    {
        return SalesReturn::query()->where('company_id', $companyId)->where('customer_id', $customerId)
            ->where('status', '!=', DocumentStatus::CANCELLED)
            ->where('created_at', '>=', $since)
            ->whereNotIn('id', $taken)
            ->orderBy('id')->limit($limit)->get()
            ->map(fn ($row) => $this->row('return', $row, 'total', SalesReturn::class))->values()->all();
    }

    /** @param  class-string<Model>  $model */
    private function row(string $kind, Model $row, string $money, string $model): SalesPaperRow
    {
        $status = $row->getAttribute('status');

        return new SalesPaperRow(
            $kind,
            (int) $row->getKey(),
            $row->getAttribute('document_no') === null ? null : (string) $row->getAttribute('document_no'),
            $row->getAttribute('trx_date') === null ? null : CarbonImmutable::parse($row->getAttribute('trx_date')),
            (string) $row->getAttribute($money),
            $status instanceof \BackedEnum ? (string) $status->value : (string) $status,
            $model,
        );
    }
}
