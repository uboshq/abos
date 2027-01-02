<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\SourceName;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ কোন কাগজ কোন খাতে বসে — হিসাবরক্ষক আর নিরীক্ষকের প্রথম প্রশ্ন (২ জানুয়ারি ২০২৭)।
 *
 * ⓘ নিয়মের তালিকা নয়, খাতায় যা সত্যিই বসেছে: প্রতি ধরনের কাগজ আর খাত এক সারি — কয়টা কাগজ, কত ডেবিট, কত ক্রেডিট। হাতে লেখা
 *   তালিকা কোড বদলালে মিথ্যা হয়ে যেত; এটা পারে না। এক ধরনের কাগজ অচেনা খাতে বসলে সেটাও এখানেই চোখে পড়ে।
 */
final class PostingMapReport
{
    public const KEY = 'accounts.posting_map';

    public static function definition(): ReportDefinition
    {
        // ⓘ অঙ্কে চাপলে ঐ খাতের ঐ সময়ের খতিয়ান — একই চাবি (`accounts.report`)
        $ledger = [
            'route' => 'accounts.report.show',
            'params' => ['slug' => '=ledger', 'account_id' => 'account_id', 'from' => '@from', 'to' => '@to', 'branch_id' => '@branch_id'],
            'label' => 'accounts::statement.tb.drill',
        ];

        return new ReportDefinition(
            key: self::KEY,
            permission: 'accounts.report',
            title: 'accounts::posting_map.title',
            filters: ['date_range'],
            splitByBranch: false,
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            query: fn (array $f) => self::query($f),
            columns: [
                ['key' => 'paper', 'label' => 'accounts::posting_map.paper', 'type' => ReportColumn::TEXT],
                ['key' => 'account_code', 'label' => 'accounts::posting_map.code', 'type' => ReportColumn::TEXT],
                ['key' => 'account_name', 'label' => 'accounts::posting_map.account', 'type' => ReportColumn::TEXT],
                // ⓘ যোগ নয়: এক কাগজ কয়েক খাতে বসে, তাই সারিগুলোর যোগ কাগজের সংখ্যা নয়
                ['key' => 'papers', 'label' => 'accounts::posting_map.papers', 'type' => ReportColumn::TEXT],
                ['key' => 'debit', 'label' => 'accounts::posting_map.debit', 'type' => ReportColumn::MONEY, 'drill' => $ledger],
                ['key' => 'credit', 'label' => 'accounts::posting_map.credit', 'type' => ReportColumn::MONEY, 'drill' => $ledger],
            ],
        );
    }

    /** @param  array<string, mixed>  $f */
    private static function query(array $f): Builder
    {
        $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(a.name_bn, ''), a.name_en)" : 'a.name_en';
        $rows = fn (): Builder => DB::table('ledger_entries as le')
            ->where('le.company_id', $f['company_id'])
            ->whereBetween('le.trx_date', [$f['from'], $f['to']])
            ->tap(ReportEngine::branchWall($f, 'le.branch_id'));

        return $rows()
            ->join('accounts as a', 'a.id', '=', 'le.account_id')
            ->groupBy('le.source_type', 'a.id', 'a.code', 'a.name_en', 'a.name_bn')
            ->orderBy('le.source_type')->orderBy('a.code')
            ->select([
                DB::raw(self::paperName($rows()->distinct()->pluck('le.source_type')->all()).' as paper'),
                'a.id as account_id',
                'a.code as account_code',
                DB::raw("{$name} as account_name"),
                DB::raw('COUNT(DISTINCT le.source_id) as papers'),
                DB::raw('SUM(le.debit) as debit'),
                DB::raw('SUM(le.credit) as credit'),
            ]);
    }

    /** @param  array<int, mixed>  $types  ধরনের নাম এক জায়গা থেকেই ([[SourceName]]) — সারিতে বসে, তাই ফাইলেও একই লেখা */
    private static function paperName(array $types): string
    {
        $q = fn (string $v): string => (string) DB::getPdo()->quote($v);
        $when = implode(' ', array_map(fn ($type): string => 'WHEN '.$q((string) $type).' THEN '.$q(SourceName::of((string) $type)), $types));

        return $when === '' ? 'le.source_type' : "CASE le.source_type {$when} ELSE le.source_type END";
    }
}
