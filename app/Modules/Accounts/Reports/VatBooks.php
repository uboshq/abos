<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Reports;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\YearEndService;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ খাতার ভ্যাটের সারি, তিন ভাগে — বিক্রির (output), ক্রয় ও খরচের রেয়াত (input), জমা ও সমন্বয় (settled)।
 *
 * ⛔ কেন লাগল (৩০ ডিসেম্বর ২০২৬): ক্রয়-বিল আর ক্রয়-ফেরত রেয়াতের ভ্যাট বসায় ২১২০ "প্রদেয় ভ্যাট"-এর ডেবিটে, খরচের ভাউচার ১১৩৯-এ।
 *   মাস বন্ধের প্যাকেজ রেয়াত খুঁজত কেবল ১১৩৯-এ, তাই ক্রয়ের রেয়াত বাদ পড়ত আর "দিতে হবে" বেশি দেখাত। এখন ভ্যাট সারাংশের
 *   রিপোর্ট আর মাস বন্ধ দুইটাই এখান থেকে পড়ে — এক সংজ্ঞা। ⓘ কোনো দাখিলা বদলায় না, কেবল পড়া।
 *
 * ── ভাগটা কীভাবে ঠিক হয় ──
 *   · কাগজটা ক্রয়ের, বা তাতে সরবরাহকারী আছেন → রেয়াত (সরবরাহকারীর নোটও)
 *   · ১১৩৯-এর সারি → রেয়াত; তবে একই কাগজে ২১২০-ও থাকলে সেটা দুই খাতের সমন্বয়
 *   · ২১২০-এর বাকি সারি: গ্রাহক বা আয় ছাড়া ভাউচার আর শুরুর জের → জমা ও সমন্বয়; নইলে বিক্রির
 * ⓘ শাখার দেয়াল ডাকার জায়গা দেয় (`$wall`, বাধ্যতামূলক) — রিপোর্টে [[ReportEngine::branchWall()]], মাস বন্ধে [[ViewedBranch::narrow()]]।
 * ⓘ তিন ভাগের যোগ সবসময় খাতার দুই খাতের জেরের সমান: জের = বিক্রির − রেয়াত − জমা।
 */
final class VatBooks
{
    private const CODES = [StandardChart::VAT_PAYABLE, StandardChart::INPUT_VAT_RECOVERABLE];

    /**
     * প্রতিটা ভ্যাটের সারি — `trx_date`, `output`, `input`, `settled`
     *
     * @param  Closure(Builder): mixed  $wall  শাখার দেয়াল, `le.branch_id` ধরে
     */
    public static function lines(int $company, Closure $wall): Builder
    {
        $claim = "(a.code = '".StandardChart::INPUT_VAT_RECOVERABLE."' OR pa.code = '".StandardChart::INPUT_VAT_RECOVERABLE."')";
        $beside = fn (string $what): string => 'EXISTS (SELECT 1 FROM ledger_entries AS o JOIN accounts AS oa ON oa.id = o.account_id'
            ." LEFT JOIN accounts AS op ON op.id = oa.parent_id WHERE o.company_id = le.company_id AND o.source_type = le.source_type AND o.source_id = le.source_id AND {$what})";

        $supplier = "(le.source_type LIKE 'purchase%' OR ".$beside("o.party_type = 'supplier'").')';
        $payable = $beside("(oa.code = '".StandardChart::VAT_PAYABLE."' OR op.code = '".StandardChart::VAT_PAYABLE."')");
        $sale = $beside("(o.party_type = 'customer' OR oa.type = '".Account::INCOME."')");

        $kind = "CASE WHEN {$supplier} THEN 'input'"
            ." WHEN {$claim} THEN CASE WHEN {$payable} THEN 'settled' ELSE 'input' END"
            ." WHEN (le.source_type LIKE '%voucher%' OR le.source_type LIKE '%opening%' OR le.source_type LIKE 'account%') AND NOT {$sale} THEN 'settled'"
            ." ELSE 'output' END";

        $rows = DB::table('ledger_entries as le')
            ->join('accounts as a', 'a.id', '=', 'le.account_id')
            ->leftJoin('accounts as pa', 'pa.id', '=', 'a.parent_id')
            ->where('le.company_id', $company)
            // ⓘ বছর বন্ধের দাখিলা আয়ের খাত ছোঁয়, কিন্তু সেটা বিক্রি নয় — ভ্যাটের কোনো ভাগেই তার জায়গা নেই
            ->whereNotIn('le.source_type', YearEndService::closingSources())
            ->where(fn ($q) => $q->whereIn('a.code', self::CODES)->orWhereIn('pa.code', self::CODES))
            ->tap($wall)
            ->selectRaw("le.trx_date as trx_date, le.credit - le.debit as owed, {$kind} as kind");

        return DB::query()->fromSub($rows, 'v')
            ->selectRaw("v.trx_date as trx_date, CASE WHEN v.kind = 'output' THEN v.owed ELSE 0 END as output, "
                ."CASE WHEN v.kind = 'input' THEN 0 - v.owed ELSE 0 END as input, CASE WHEN v.kind = 'settled' THEN 0 - v.owed ELSE 0 END as settled");
    }

    /**
     * দুই তারিখের মধ্যে তিন ভাগের মোট
     *
     * @param  Closure(Builder): mixed  $wall
     * @return array{output: string, input: string, settled: string}
     */
    public static function between(int $company, Closure $wall, string $from, string $to): array
    {
        $row = DB::query()->fromSub(self::lines($company, $wall), 't')
            ->whereBetween('t.trx_date', [$from, $to])
            ->selectRaw('COALESCE(SUM(t.output), 0) as output, COALESCE(SUM(t.input), 0) as input, COALESCE(SUM(t.settled), 0) as settled')
            ->first();

        return [
            'output' => bcadd((string) ($row->output ?? '0'), '0', 4),
            'input' => bcadd((string) ($row->input ?? '0'), '0', 4),
            'settled' => bcadd((string) ($row->settled ?? '0'), '0', 4),
        ];
    }
}
