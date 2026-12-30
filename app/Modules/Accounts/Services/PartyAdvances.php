<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Services;

use App\Core\Contracts\SellersOwed;
use App\Core\Support\ViewedBranch;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ এক খাতে পক্ষ ধরে উল্টো দিকের জের — পাওনায় Cr জেরের গ্রাহক, দেনায় Dr জেরের সরবরাহকারী (ধনাত্মক অঙ্কে)।
 *
 * ⓘ স্থিতিপত্রের পাতা ([[BalanceSheetService]]) আর রিপোর্ট ([[\App\Modules\Accounts\Reports\CoreReports]]) দুটোই এখান থেকে নেয় —
 * আগে একই হিসাব দুই জায়গায় লেখা ছিল।
 *
 * ⭐ গ্রাহকের দিকের অঙ্কটা দুই ভাগ (৩০ ডিসেম্বর ২০২৬): `sellers` = পুরনো পণ্য কিনে রাখা টাকা, বাকিটা অগ্রিম। এক মানুষের বেলায়
 * রাখা মোট আর তাঁর এখনকার ক্রেডিট জের, দুটোর ছোটটা — শোধ বা নতুন বিলে জের কমলে এই লাইনও কমে, যোগফল কখনো বাড়ে না।
 * ⛔ খাতায় কিছু লেখা হয় না।
 */
final class PartyAdvances
{
    public function __construct(private readonly SellersOwed $sellers) {}

    /**
     * @param  (Closure(mixed, string): mixed)|null  $branches  না দিলে হেডারে বাছা শাখা ([[ViewedBranch::narrow()]]) — দেয়ালহীন ডাক বলে কিছু নেই
     * @return array{total: string, sellers: string}
     */
    public function of(int $companyId, int $accountId, string $asOf, bool $creditSide, ?Closure $branches = null): array
    {
        $branches ??= fn ($q, string $column) => ViewedBranch::narrow($q, $column);

        $rows = DB::table('ledger_entries')
            ->where('ledger_entries.company_id', $companyId)
            ->where('ledger_entries.account_id', $accountId)
            ->whereNotNull('ledger_entries.party_id')
            ->where('ledger_entries.trx_date', '<=', $asOf)
            ->tap(function ($q) use ($branches): void {
                $branches($q, 'ledger_entries.branch_id');
            })
            ->groupBy('ledger_entries.party_type', 'ledger_entries.party_id')
            ->selectRaw('ledger_entries.party_type, ledger_entries.party_id, SUM(ledger_entries.debit) - SUM(ledger_entries.credit) as net')
            ->get();

        $kept = $creditSide ? $this->sellers->kept($companyId, $asOf, $branches) : [];
        $total = $sellers = '0';

        foreach ($rows as $row) {
            $amount = $creditSide ? bcmul((string) $row->net, '-1', 4) : (string) $row->net;

            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            $total = bcadd($total, $amount, 4);

            $owed = $row->party_type === 'customer' ? ($kept[(int) $row->party_id] ?? '0') : '0';
            $sellers = bcadd($sellers, bccomp($owed, $amount, 4) > 0 ? $amount : $owed, 4);
        }

        return ['total' => $total, 'sellers' => $sellers];
    }
}
