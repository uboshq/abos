<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Schedule\ScheduleEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Professional;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ রিসেপশনের ক্যালেন্ডার — দিন ধরে, কর্মী ধরে কলাম (মালিকের নমুনা B0, ট্যাব ১); `?by=room` হলে রুম/চেয়ার ধরে কলাম
 *   (পরিকল্পনা §13 সারি ১) — কোন লাইন কোন রুমে, তা বুকিংয়ের ধরা ঘর থেকে। সপ্তাহ/মাস [[CalendarRangeController]]-এ।
 *
 * ⓘ শাখা = হেডারের শাখা (CompanyContext); সময় শাখার টাইমজোনে দেখায়, জমা UTC-তে।
 * ⓘ কে কখন কাজে — সময়সূচি ইঞ্জিন; কোন বুকিং কোথায় — বুকিংয়ের লাইন। নিজে কোনো হিসাব করে না (মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে")।
 * ⓘ দিনের আয় শুধু যাঁর রিপোর্ট দেখার চাবি আছে (নমুনা: "আয় শুধু ম্যানেজার দেখেন")।
 */
class CalendarController extends Controller implements HasMiddleware
{
    /** ক্যালেন্ডারের এক সারি = ১৫ মিনিট। */
    public const ROW_MIN = 15;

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
        $tz = (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
        $date = $request->date('date', 'Y-m-d', $tz) ?? now($tz);
        $local = CarbonImmutable::parse($date->format('Y-m-d'), $tz);
        $dayUtc = CarbonImmutable::parse($local->toDateString(), 'UTC');

        $open = $this->schedule->branchOpen($branchId, $dayUtc);
        $from = $open[0][0] ?? $local->setTime(9, 0)->utc();
        $to = $open === [] ? $local->setTime(21, 0)->utc() : max(array_map(fn ($w) => $w[1], $open));

        $lines = DB::table('bw_appointment_lines as l')
            ->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
            ->join('bw_services as s', 's.id', '=', 'l.service_id')
            ->leftJoin('customers as c', 'c.id', '=', 'a.customer_id')
            ->when(\App\Core\Support\CompanyContext::id() !== null, fn ($q) => $q->where('l.company_id', \App\Core\Support\CompanyContext::id()))
            ->where('a.branch_id', $branchId)
            ->where('l.starts_at', '<', $to->toDateTimeString())->where('l.ends_at', '>', $from->toDateTimeString())
            ->whereNotIn('a.state', [BookingFlow::CANCELLED, BookingFlow::RESCHEDULED])
            ->orderBy('l.starts_at')->limit(800)
            ->get(['l.id', 'l.professional_id', 'l.starts_at', 'l.ends_at', 'l.price', 'l.any_pro', 'a.public_id', 'a.state', 'a.channel',
                's.name_en as service_en', 's.name_bn as service_bn', 'c.name_en as customer_en', 'c.name_bn as customer_bn']);

        $byRoom = $request->query('by') === 'room';

        $pros = Professional::query()->where('active', true)
            ->where(fn ($q) => $q->where('home_branch_id', $branchId)
                ->orWhereIn('id', \App\Modules\Beauty\Models\Shift::query()->where('branch_id', $branchId)->whereDate('date', $local->toDateString())->select('professional_id'))
                ->orWhereIn('id', $lines->pluck('professional_id')->filter()->all()))
            ->orderBy('display_name')->get(['id', 'display_name', 'tier']);

        $rows = max(1, intdiv((int) $from->diffInMinutes($to), self::ROW_MIN));
        $place = fn ($l): array => [
            'start' => 2 + intdiv(max(0, (int) $from->diffInMinutes(CarbonImmutable::parse($l->starts_at, 'UTC'), false)), self::ROW_MIN),
            'span' => max(1, intdiv((int) CarbonImmutable::parse($l->starts_at, 'UTC')->diffInMinutes(CarbonImmutable::parse($l->ends_at, 'UTC')) + self::ROW_MIN - 1, self::ROW_MIN)),
        ];

        $bn = app()->getLocale() === 'bn';
        $card = fn ($l): array => [
            'id' => $l->public_id, 'state' => $l->state, 'channel' => $l->channel, 'next' => BookingFlow::MOVES[$l->state] ?? [],
            'time' => CarbonImmutable::parse($l->starts_at, 'UTC')->setTimezone($tz)->format('H:i'),
            'service' => $bn ? ($l->service_bn ?: $l->service_en) : $l->service_en,
            'customer' => ($bn ? ($l->customer_bn ?: $l->customer_en) : $l->customer_en) ?: __('beauty::calendar.walk_in'),
        ] + $place($l);

        if ($byRoom) {
            // ⓘ লাইন → রুম: বুকিংয়ের ধরা ঘর (holder = resource) থেকে; কাপল রুমে দুটো লাইন একই কলামে
            $roomOf = DB::table('bw_slot_holds')->where('company_id', CompanyContext::id())->where('holder', 'resource')->whereIn('appointment_line_id', $lines->pluck('id'))
                ->distinct()->get(['appointment_line_id', 'holder_id'])->groupBy('appointment_line_id')->map(fn ($g) => $g->pluck('holder_id')->map(fn ($v) => (int) $v)->all());
            $rooms = \App\Modules\Beauty\Models\Resource::query()->where('branch_id', $branchId)->where('active', true)->orderBy('type_id')->orderBy('name')
                ->get(['id', 'name', 'type_id', 'capacity', 'out_of_service_until']);
            $types = DB::table('bw_resource_types')->where('company_id', CompanyContext::id())->whereIn('id', $rooms->pluck('type_id'))->pluck('name', 'id');
            $columns = $rooms->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'sub' => (string) ($types[$r->type_id] ?? '').((int) $r->capacity > 1 ? ' · '.__('beauty::calendar.seats', ['n' => (int) $r->capacity]) : ''),
                'working' => $r->out_of_service_until === null || CarbonImmutable::parse((string) $r->out_of_service_until)->lt($from),
                'cards' => $lines->filter(fn ($l) => in_array((int) $r->id, $roomOf[$l->id] ?? [], true))->map($card)->values(),
            ]);
        } else {
            $columns = $pros->map(fn (Professional $p) => [
                'id' => $p->id,
                'name' => $p->display_name,
                'sub' => __('beauty::calendar.tier.'.$p->tier),
                'working' => $this->schedule->workable($p->id, $branchId, $dayUtc) !== [],
                'cards' => $lines->where('professional_id', $p->id)->map($card)->values(),
            ]);
        }

        return view('beauty::calendar', [
            'menu' => $this->menu->forUser($request->user()),
            'day' => $local,
            'prev' => $local->subDay()->toDateString(),
            'next' => $local->addDay()->toDateString(),
            'times' => collect(range(0, $rows - 1))->map(fn ($i) => $from->addMinutes($i * self::ROW_MIN)->setTimezone($tz)->format('H:i')),
            'rows' => $rows,
            'columns' => $columns,
            'by' => $byRoom ? 'room' : 'pro',
            'unassigned' => $lines->whereNull('professional_id')->count(),
            'count' => $lines->pluck('public_id')->unique()->count(),
            // ⛔ টাকা bcmath-এ — float-এ যোগ নয়
            'revenue' => $request->user()->can('beauty.report.view')
                ? $lines->unique('id')->reduce(fn (string $sum, $l): string => bcadd($sum, (string) $l->price, 4), '0') : null,
            'states' => array_keys(BookingFlow::MOVES),
            'canMove' => $request->user()->can('beauty.appointment.update'),
            'canCancel' => $request->user()->can('beauty.appointment.cancel'),
        ]);
    }
}
