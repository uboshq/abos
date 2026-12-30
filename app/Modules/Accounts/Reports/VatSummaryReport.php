<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Support\VatBooks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ ভ্যাট সারাংশ — মাস ধরে (রিপোর্ট সেন্টার, "VAT সারাংশ"; মালিকের তালিকা, ১ অক্টোবর ২০২৬)।
 *
 * *"কোন মাসে বিক্রির ভ্যাট কত, ক্রয়ের রেয়াত কত, দিতে হবে কত, কত জমা দেওয়া হয়েছে, আর এখন বাকি কত"*। সংখ্যা খাতার
 * ([[VatBooks]]), তাই শেষ ঘরের জের আর হিসাবের দুই ভ্যাট-খাতের জের একই; মাস বন্ধের প্যাকেজও একই জায়গা থেকে পড়ে।
 *
 * ⓘ "দিতে হবে" ঋণাত্মক মানে রেয়াত বেশি — পরের মাসে যায়। ⓘ যে মাসে ভ্যাটের কিছু নেই তার সারি আসে না, জের পরের মাস বহন করে।
 * ⓘ উৎসে কাটা ভ্যাট (VDS) এখানে নয় — তার নিজের খাত আর নিজের পাতা (করণীয়)।
 */
final class VatSummaryReport
{
    public const KEY = 'accounts.vat_summary';

    public static function definition(): ReportDefinition
    {
        $asked = ['slug' => '=ledger', 'account_id' => 'vat_account', 'from' => 'month_from', 'to' => 'month_to', 'branch_id' => '@branch_id'];
        $money = fn (string $key, array $more = []): array => ['key' => $key, 'label' => 'accounts::vat_summary.'.$key, 'type' => ReportColumn::MONEY,
            // ⓘ অঙ্কে চাপলে প্রদেয় ভ্যাটের খতিয়ান, ঐ মাসের
            'drill' => ['route' => 'accounts.report.show', 'params' => $asked, 'label' => 'accounts::vat_summary.open'], ...$more];

        return new ReportDefinition(
            key: self::KEY,
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            permission: 'accounts.report',
            title: 'accounts::vat_summary.title',
            filters: ['date_range', 'branch'],
            query: fn (array $f): Builder => self::query($f),
            columns: [
                ['key' => 'month_name', 'label' => 'accounts::field.month', 'type' => ReportColumn::TEXT, 'width' => '9rem'],
                $money('output'),
                $money('input'),
                $money('due'),
                $money('settled'),
                $money('balance', ['total' => false]),
            ],
        );
    }

    /** @param  array<string, mixed>  $f */
    private static function query(array $f): Builder
    {
        $company = (int) $f['company_id'];
        $lines = VatBooks::lines($company, ReportEngine::branchWall($f, 'le.branch_id'));
        $quote = fn (string $text): string => DB::getPdo()->quote($text);
        $account = StandardChart::find(StandardChart::VAT_PAYABLE)?->id;

        // ⓘ শুরুর জেরও একই সারি থেকে — শুরুর তারিখের আগের সব মাস একটা যোগে
        $months = DB::query()->fromSub($lines, 't')
            ->where('t.trx_date', '<=', $f['to'])
            ->groupBy('m')
            ->selectRaw("CASE WHEN t.trx_date < {$quote((string) $f['from'])} THEN '' ELSE DATE_FORMAT(t.trx_date, '%Y-%m') END as m, "
                .'SUM(t.output) as output, SUM(t.input) as input, SUM(t.settled) as settled');

        $running = DB::query()->fromSub($months, 'n')
            ->selectRaw('n.*, SUM(n.output - n.input - n.settled) OVER (ORDER BY n.m) as balance');

        return DB::query()->fromSub($running, 'r')
            ->where('r.m', '<>', '')
            ->orderBy('r.m')
            ->selectRaw("r.m as month_key, DATE_FORMAT(CONCAT(r.m, '-01'), '%m/%Y') as month_name, "
                ."GREATEST(CONCAT(r.m, '-01'), {$quote((string) $f['from'])}) as month_from, "
                ."LEAST(LAST_DAY(CONCAT(r.m, '-01')), {$quote((string) $f['to'])}) as month_to, "
                .($account === null ? 'NULL' : (string) (int) $account).' as vat_account, '
                .'r.output, r.input, r.output - r.input as due, r.settled, r.balance');
    }
}
