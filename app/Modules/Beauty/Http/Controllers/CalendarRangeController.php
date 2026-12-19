<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Schedule\ScheduleEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ ক্যালেন্ডারের সপ্তাহ আর মাস (পরিকল্পনা §13 সারি ১) — দিনের ক্যালেন্ডারের পাশে।
 *
 * সপ্তাহ: কর্মী × দিন — কয়টা বুকিং, আর কাজের সময়ের কত ভাগ বুক করা (সময়সূচি ইঞ্জিনের কাজের জানালা দিয়ে ভাগ)।
 * মাস: দিন ধরে বুকিংয়ের সংখ্যা; দিনে চাপলে সেই দিনের ক্যালেন্ডার।
 * ⓘ সপ্তাহ শুরু শনিবার (বাংলাদেশের কাজের সপ্তাহ); সব দিন শাখার ঘড়িতে, জমা UTC-তে।
 */
final class CalendarRangeController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ScheduleEngine $schedule,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:beauty.appointment.view')];
    }

    public function __invoke(Request $request): View
    {
        $branchId = (int) CompanyContext::branchId();
        $tz = (string) (BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
        $span = $request->query('span') === 'month' ? 'month' : 'week';
        $date = CarbonImmutable::parse(($request->date('date', 'Y-m-d', $tz) ?? now($tz))->format('Y-m-d'), $tz);

        if ($span === 'week') {
            $first = $date->startOfWeek(CarbonImmutable::SATURDAY);
            $last = $first->addDays(6);
            $prev = $first->subWeek();
            $next = $first->addWeek();
        } else {
            $first = $date->startOfMonth();
            $last = $date->endOfMonth()->startOfDay();
            $prev = $first->subMonth();
            $next = $first->addMonth();
        }

        $lines = DB::table('bw_appointment_lines as l')
            ->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
            ->where('l.company_id', CompanyContext::id())
            ->where('a.branch_id', $branchId)
            ->where('l.starts_at', '>=', $first->utc()->toDateTimeString())
            ->where('l.starts_at', '<', $last->addDay()->utc()->toDateTimeString())
            ->whereNotIn('a.state', [BookingFlow::CANCELLED, BookingFlow::RESCHEDULED])
            ->get(['l.professional_id', 'l.starts_at', 'l.ends_at', 'a.id as booking'])
            ->map(fn ($l) => (object) [
                'pro' => $l->professional_id !== null ? (int) $l->professional_id : null,
                'day' => CarbonImmutable::parse($l->starts_at, 'UTC')->setTimezone($tz)->toDateString(),
                'min' => (int) CarbonImmutable::parse($l->starts_at, 'UTC')->diffInMinutes(CarbonImmutable::parse($l->ends_at, 'UTC')),
                'booking' => (int) $l->booking,
            ]);

        $days = [];
        for ($d = $first; $d <= $last; $d = $d->addDay()) {
            $days[] = $d;
        }

        $view = [
            'menu' => $this->menu->forUser($request->user()),
            'span' => $span,
            'first' => $first,
            'last' => $last,
            'prev' => $prev->toDateString(),
            'next' => $next->toDateString(),
            'days' => $days,
            'totals' => collect($days)->mapWithKeys(fn (CarbonImmutable $d) => [$d->toDateString() => $lines->where('day', $d->toDateString())->pluck('booking')->unique()->count()]),
        ];

        if ($span === 'week') {
            $pros = Professional::query()->where('active', true)
                ->where(fn ($q) => $q->where('home_branch_id', $branchId)->orWhereIn('id', $lines->pluck('pro')->filter()->unique()->all()))
                ->orderBy('display_name')->get(['id', 'display_name']);

            $view['rows'] = $pros->map(fn (Professional $p) => [
                'name' => $p->display_name,
                'cells' => collect($days)->map(function (CarbonImmutable $d) use ($p, $branchId, $lines): array {
                    $mine = $lines->where('pro', $p->id)->where('day', $d->toDateString());
                    $work = 0;
                    foreach ($this->schedule->workable($p->id, $branchId, CarbonImmutable::parse($d->toDateString(), 'UTC')) as [$a, $b]) {
                        $work += (int) $a->diffInMinutes($b);
                    }

                    return [
                        'date' => $d->toDateString(),
                        'count' => $mine->pluck('booking')->unique()->count(),
                        'busy' => $work > 0 ? min(100, intdiv(100 * (int) $mine->sum('min'), $work)) : null,
                    ];
                })->all(),
            ]);
        }

        return view('beauty::calendar-range', $view);
    }
}
