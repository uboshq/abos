<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\Timesheet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৬ — টেকনিশিয়ানের টাইমশিট ([[Timesheet]]): পাতা আর CSV (Excel খোলে); অনুমতি service.report.view।
 */
final class TimesheetController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view')];
    }

    public function index(Request $request, Timesheet $sheet): View
    {
        return view('service::report.timesheet', ['menu' => $this->menu->forUser($request->user()), 'sheet' => $sheet->week($this->day($request))]);
    }

    public function export(Request $request, Timesheet $sheet): StreamedResponse
    {
        $data = $sheet->week($this->day($request));
        app(\App\Core\Services\ExportJournal::class)->wrote($data['rows']->count());

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('service::field.technician'), ...$data['days'], __('service::field.ts_hours'), __('service::field.rep_jobs')]);
            foreach ($data['rows'] as $r) {
                // ⓘ নাম = + - @ দিয়ে শুরু হলে আগে ' (CSV injection)
                $tech = preg_match('/^[=+\-@\t\r]/', ltrim($r['technician'], ' ')) === 1 ? "'".$r['technician'] : $r['technician'];
                fputcsv($out, [$tech, ...array_map(fn (int $m): string => self::hours($m), array_values($r['days'])), self::hours($r['total']), (string) $r['jobs']]);
            }
            fclose($out);
        }, 'service-timesheet-'.$data['from']->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ⭐ ফাঁক ১১৭ — মাসের বেতন-পাতা, CSV (Excel খোলে); ?month=YYYY-MM */
    public function paysheet(Request $request, Timesheet $sheet): StreamedResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->filled('month') ? Carbon::createFromFormat('Y-m-d', $request->query('month').'-01') : Carbon::today();
        abort_if($month->copy()->startOfMonth()->isAfter(Carbon::today()), 422);
        $data = $sheet->month($month);
        app(\App\Core\Services\ExportJournal::class)->wrote($data['rows']->count());

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('service::field.technician'), __('service::field.ts_hours'), __('service::field.rep_done'), __('service::field.rep_comeback'),
                __('service::field.rep_labour'), __('service::field.rep_incentive')]);
            foreach ($data['rows'] as $r) {
                $tech = preg_match('/^[=+\-@\t\r]/', ltrim($r['technician'], ' ')) === 1 ? "'".$r['technician'] : $r['technician'];
                fputcsv($out, [$tech, self::hours($r['minutes']), (string) $r['done'], (string) $r['comebacks'],
                    bcadd($r['labour'], '0', 2), bcadd($r['incentive'], '0', 2)]);
            }
            fclose($out);
        }, 'service-paysheet-'.$data['from']->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ঘণ্টা, দুই দশমিক (মিনিট ÷ ৬০) */
    public static function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, '.', '');
    }

    private function day(Request $request): Carbon
    {
        $request->validate(['week' => ['nullable', 'date', 'before_or_equal:today']]);

        return $request->filled('week') ? Carbon::parse((string) $request->query('week')) : Carbon::today();
    }
}
