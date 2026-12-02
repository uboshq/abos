<?php

declare(strict_types=1);

namespace App\Modules\Hr\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Hr\Models\LeaveApplication;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * মানবসম্পদের রিপোর্ট — বাকি রিপোর্টের তালিকা (মালিক, ২ ডিসেম্বর ২০২৬: "আন্তর্জাতিক মানের আর কি রিপোর্ট বাকি")।
 *
 * ⓘ HR-এ এতদিন একটাও ইঞ্জিনের রিপোর্ট ছিল না — হাজিরার শিট, বেতনের রান আর পেস্লিপ নিজের পাতায় আছে; এগুলো তার বাইরের
 * তিনটা প্রশ্ন: সবার ছুটির জের একসাথে, বেতনের খরচ মাস ধরে, আর কর্মী কত এল-গেল।
 * ⓘ শাখার দেয়াল কর্মীর শাখায় ([[ReportEngine::branchWall()]]); মোছা কর্মী বাদ। ⛔ কেবল পড়া।
 */
final class HrReports
{
    public const LEAVE_BALANCE = 'hr.leave_balance';

    public const PAYROLL_COST = 'hr.payroll_cost';

    public const HEADCOUNT = 'hr.headcount';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::leaveBalance());
        $engine->register(self::payrollCost());
        $engine->register(self::headcount());
    }

    /**
     * সবার ছুটির জের — কর্মী × ছুটির ধরন: বছরের পাওনা, নেওয়া, বাকি।
     *
     * ⭐ কর্মীর পাতার হুবহু একই হিসাব ([[\App\Modules\Hr\Services\LeaveService::balance()]]): বছর = "পর্যন্ত" তারিখের পঞ্জিকা-বছর,
     * নেওয়া = সেই বছরে শুরু হওয়া মঞ্জুর আবেদনের দিন, বাকি = পাওনা − নেওয়া; সীমাহীন ধরনে (বছরে ০ দিন) বাকি খালি।
     * ⓘ যে কর্মী সেই বছরে কোনো দিন চাকরিতে ছিলেন, আর সক্রিয় ছুটির ধরন।
     */
    public static function leaveBalance(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::LEAVE_BALANCE,
            permission: 'hr.leave.view',
            title: 'hr::report.leave_balance',
            filters: ['date_range', 'branch'],
            asOfDate: true,
            query: function (array $f): Builder {
                $on = Carbon::parse($f['to']);
                $start = $on->copy()->startOfYear()->toDateString();
                $end = $on->copy()->endOfYear()->toDateString();

                $taken = DB::table('hr_leave_applications')
                    ->where('company_id', $f['company_id'])
                    ->where('status', LeaveApplication::APPROVED)
                    ->whereBetween('from_date', [$start, $end])
                    ->groupBy('employee_id', 'leave_type_id')
                    ->selectRaw('employee_id, leave_type_id, SUM(days) as taken');

                return DB::table('hr_employees as e')
                    ->crossJoin('hr_leave_types as t')
                    ->leftJoinSub($taken, 'k', fn ($j) => $j->on('k.employee_id', '=', 'e.id')->on('k.leave_type_id', '=', 't.id'))
                    ->where('e.company_id', $f['company_id'])
                    ->tap(ReportEngine::branchWall($f, 'e.branch_id'))
                    ->whereNull('e.deleted_at')
                    ->where('e.joining_date', '<=', $end)
                    ->where(fn ($q) => $q->whereNull('e.leaving_date')->orWhere('e.leaving_date', '>=', $start))
                    ->where('t.company_id', $f['company_id'])
                    ->where('t.is_active', true)
                    ->whereNull('t.deleted_at')
                    ->orderBy('e.code')
                    ->orderBy('t.code')
                    ->select('e.id as employee_id')
                    ->selectRaw("CONCAT(e.code, ' - ', ".self::name('e').') as employee_name')
                    ->selectRaw(self::name('t').' as leave_type')
                    ->selectRaw('t.days_per_year as allowed')
                    ->selectRaw('COALESCE(k.taken, 0) as taken')
                    ->selectRaw('CASE WHEN t.days_per_year > 0 THEN t.days_per_year - COALESCE(k.taken, 0) END as days_left');
            },
            columns: [
                ['key' => 'employee_name', 'label' => 'hr::report.employee'],
                ['key' => 'leave_type', 'label' => 'hr::report.leave_type', 'width' => '10rem'],
                ['key' => 'allowed', 'label' => 'hr::report.allowed', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'taken', 'label' => 'hr::report.taken', 'type' => ReportColumn::QUANTITY],
                ['key' => 'days_left', 'label' => 'hr::report.days_left', 'type' => ReportColumn::QUANTITY, 'total' => false],
            ],
        );
    }

    /**
     * বেতনের খরচ — মাস × শাখা বা বিভাগ: কতজন, মোট বেতন, কাটা, নিট।
     *
     * ⓘ কেবল পাকা বেতনের রান ([[DocumentStatus::POSTED]]), রানের মাস ধরে; প্রতিটা পেস্লিপ তার কর্মীর শাখা/বিভাগে। মোটগুলো পেস্লিপের
     * নিজের ঘর — রানের মোট ঠিক এগুলোর যোগ।
     */
    public static function payrollCost(): ReportDefinition
    {
        $drill = ['route' => 'hr.payroll.index', 'params' => ['month' => 'month']];

        return new ReportDefinition(
            key: self::PAYROLL_COST,
            permission: 'hr.payroll.view',
            title: 'hr::report.payroll_cost',
            filters: ['date_range', 'branch', 'group_by'],
            choices: ['group_by' => ['branch' => 'hr::report.by_branch', 'department' => 'hr::report.by_department']],
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            query: function (array $f): Builder {
                $byDepartment = ($f['group_by'] ?? null) === 'department';
                $part = $byDepartment ? 'e.department_id' : 'e.branch_id';
                $name = $byDepartment
                    ? "COALESCE(".self::name('d').", ".DB::getPdo()->quote((string) __('hr::report.no_department')).')'
                    : "COALESCE(".self::name('b').", ".DB::getPdo()->quote((string) __('hr::report.no_branch')).')';

                return DB::table('hr_payslips as s')
                    ->join('hr_payroll_runs as r', 'r.id', '=', 's.payroll_run_id')
                    ->join('hr_employees as e', 'e.id', '=', 's.employee_id')
                    ->leftJoin('branches as b', 'b.id', '=', 'e.branch_id')
                    ->leftJoin('mdm_departments as d', 'd.id', '=', 'e.department_id')
                    ->where('r.company_id', $f['company_id'])
                    ->tap(ReportEngine::branchWall($f, 'e.branch_id'))
                    ->whereIn('r.status', DocumentStatus::POSTED)
                    ->whereNull('r.deleted_at')
                    ->whereBetween('r.month', [Carbon::parse($f['from'])->startOfMonth()->toDateString(), $f['to']])
                    ->groupBy('r.month', DB::raw($part), DB::raw($name))
                    ->orderBy('r.month')
                    ->orderByRaw($name)
                    ->selectRaw("DATE_FORMAT(r.month, '%Y-%m') as month")
                    ->selectRaw("{$name} as part_name")
                    ->selectRaw('COUNT(DISTINCT s.employee_id) as people')
                    ->selectRaw('SUM(s.gross) as gross, SUM(s.deductions) as deductions, SUM(s.net) as net');
            },
            columns: [
                ['key' => 'month', 'label' => 'hr::report.month', 'width' => '7rem'],
                ['key' => 'part_name', 'label' => 'hr::report.part'],
                ['key' => 'people', 'label' => 'hr::report.people', 'type' => ReportColumn::QUANTITY],
                ['key' => 'gross', 'label' => 'hr::field.gross', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'deductions', 'label' => 'hr::field.deductions', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'net', 'label' => 'hr::field.net', 'type' => ReportColumn::MONEY, 'drill' => $drill],
            ],
        );
    }

    /**
     * কর্মীর সংখ্যা — শাখা ধরে: শুরুতে, যোগ দিলেন, ছাড়লেন, শেষে।
     *
     * ⓘ শুরুতে = "থেকে"-র আগের দিন শেষে চাকরিতে; শেষে = "পর্যন্ত"-র দিন শেষে চাকরিতে (ছাড়ার দিনটা চাকরির শেষ দিন — সেদিন শেষে
     * আর নেই)। যোগ দিলেন / ছাড়লেন = সময়ের মধ্যে যোগদানের / ছাড়ার তারিখ। ⭐ তাই প্রতিটা সারিতে শেষে = শুরুতে + যোগ − ছাড়া।
     */
    public static function headcount(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::HEADCOUNT,
            permission: 'hr.employee.view',
            title: 'hr::report.headcount',
            filters: ['date_range', 'branch'],
            query: function (array $f): Builder {
                $before = Carbon::parse($f['from'])->subDay()->toDateString();
                $from = $f['from'];
                $to = Carbon::parse($f['to'])->toDateString();
                // ⓘ দিনটা শেষে চাকরিতে — যোগদান সেদিন বা আগে, আর ছাড়া নেই বা পরে (ছাড়ার দিনটা শেষ দিন: সেদিন শেষে আর নেই)
                $in = fn (string $day) => '(e.joining_date <= '.DB::getPdo()->quote($day)
                    .' AND (e.leaving_date IS NULL OR e.leaving_date > '.DB::getPdo()->quote($day).'))';

                return DB::table('hr_employees as e')
                    ->leftJoin('branches as b', 'b.id', '=', 'e.branch_id')
                    ->where('e.company_id', $f['company_id'])
                    ->tap(ReportEngine::branchWall($f, 'e.branch_id'))
                    ->whereNull('e.deleted_at')
                    ->groupBy('e.branch_id', 'b.name_en', 'b.name_bn')
                    ->orderByRaw(self::name('b'))
                    ->selectRaw('COALESCE('.self::name('b').', '.DB::getPdo()->quote((string) __('hr::report.no_branch')).') as part_name')
                    ->selectRaw("SUM(CASE WHEN {$in($before)} THEN 1 ELSE 0 END) as opening")
                    ->selectRaw('SUM(CASE WHEN e.joining_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as joined', [$from, $to])
                    ->selectRaw('SUM(CASE WHEN e.leaving_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as left_count', [$from, $to])
                    ->selectRaw("SUM(CASE WHEN {$in($to)} THEN 1 ELSE 0 END) as closing")
                    ->havingRaw('opening <> 0 OR joined <> 0 OR left_count <> 0 OR closing <> 0');
            },
            columns: [
                ['key' => 'part_name', 'label' => 'hr::report.branch'],
                ['key' => 'opening', 'label' => 'hr::report.opening', 'type' => ReportColumn::QUANTITY],
                ['key' => 'joined', 'label' => 'hr::report.joined', 'type' => ReportColumn::QUANTITY],
                ['key' => 'left_count', 'label' => 'hr::report.left', 'type' => ReportColumn::QUANTITY],
                ['key' => 'closing', 'label' => 'hr::report.closing', 'type' => ReportColumn::QUANTITY],
            ],
        );
    }

    /** পাতার ভাষায় নাম — বাংলায় বাংলা নাম, না থাকলে ইংরেজি */
    private static function name(string $alias): string
    {
        return app()->getLocale() === 'bn'
            ? "COALESCE(NULLIF({$alias}.name_bn, ''), {$alias}.name_en)"
            : "{$alias}.name_en";
    }
}
