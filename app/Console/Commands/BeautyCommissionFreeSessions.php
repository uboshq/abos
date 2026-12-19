<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\MembershipBenefitUse;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Console\Command;

/**
 * Correction for commission rows written at nothing on a member's free session, before the session's value reached the
 * commission (Abos CO, 19 Dec 2026). It counts each confirmed bill with a free session again through the engine
 * ([[BeautyCommissionFeed::invoice()]] in recount mode): only rows that are still open, not accrued, not paid and at zero
 * are filled; nothing new is added and nothing approved or paid changes. Without --apply it only lists what it would fix.
 */
final class BeautyCommissionFreeSessions extends Command
{
    protected $signature = 'beauty:commission-free-sessions {company : the company code} {--apply : write the corrections (otherwise only list them)}';

    protected $description = 'Count again the commission of a member\'s free sessions that was written at nothing (open rows only)';

    public function handle(BeautyCommissionFeed $feed): int
    {
        $code = strtoupper(trim((string) $this->argument('company')));
        $company = Company::query()->withoutGlobalScopes()->whereRaw('UPPER(code) = ?', [$code])->first();
        if ($company === null) {
            $this->error('No company with code '.$code.'.');

            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');

        $rows = CompanyContext::forCompany((int) $company->id, function () use ($company, $feed, $apply): array {
            CompanyContext::set((int) $company->id, null);
            $out = [];
            $ids = MembershipBenefitUse::query()->where('kind', MembershipBenefitUse::FREE)->whereNotNull('sales_invoice_id')
                ->distinct()->orderBy('sales_invoice_id')->pluck('sales_invoice_id');
            foreach ($ids as $id) {
                $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereKey($id)->first();
                if ($invoice === null || $invoice->status !== DocumentStatus::CONFIRMED) {
                    continue;
                }
                $refs = $invoice->lines()->pluck('id')->map(fn ($l): string => BeautyCommissionFeed::ref((int) $l))->all();
                $zero = CommissionLine::query()->whereIn('source_ref', $refs)->where('state', 'open')->whereNull('accrual_ref')
                    ->whereNull('payroll_ref')->where('base', 0)->where('amount', 0)->count();
                if ($zero === 0) {
                    continue;
                }
                $out[] = [(string) $invoice->document_no, (string) $zero, $apply ? (string) $feed->invoice($invoice, true) : '-'];
            }

            return $out;
        });

        $this->table(['Bill', 'Rows at nothing', 'Corrected'], $rows);
        $this->info($apply ? 'Done.' : 'Nothing written - add --apply to correct.');

        return self::SUCCESS;
    }
}
