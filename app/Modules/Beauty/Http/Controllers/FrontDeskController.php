<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ রিসেপশনের আজকের দিন (বিউটি B0, abos-64) — বুকিংগুলো সময়ের ক্রমে: এসেছেন (চেক-ইন) → সেবা শুরু → শেষ ও বিল;
 *   আসেননি / বাতিল কারণসহ; আর দিনের তালিকা ছাপা (বুকিং + ওয়াক-ইন)।
 *
 * ⓘ অবস্থা বদলায় কেবল [[BookingFlow::move()]] — "সেবা শুরু"-র আগে সম্মতির বাধা সেখানেই ([[BeautyStartCheck]])।
 */
final class FrontDeskController extends Controller
{
    /** কোন বোতাম কোন অবস্থায় যায় */
    public const ACTIONS = [
        'arrive' => BookingFlow::ARRIVED,
        'start' => BookingFlow::IN_SERVICE,
        'no_show' => BookingFlow::NO_SHOW,
        'cancel' => BookingFlow::CANCELLED,
    ];

    public function __construct(private readonly MenuBuilder $menu) {}

    public function today(Request $request): View
    {
        return view('beauty::foh.today.index', [
            'menu' => $this->menu->forUser($request->user()),
            ...$this->day($this->branch(), $this->dayOf($request)),
            // ⚠️ ব্যাকবারের মাল কম ছিল — সেবা থামেনি, মজুদ থেকে বেরোয়নি; গুদামে খোঁজ নিতে (abos-64)
            'shortages' => \App\Modules\Beauty\Models\BackbarUse::query()->where('branch_id', $this->branch())
                ->where('state', \App\Modules\Beauty\Models\BackbarUse::SHORT)->where('created_at', '>=', now()->subDays(7))
                ->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    /** দিনের তালিকা ছাপা — একই তথ্য, কাগজের রূপে (মেনু নেই) */
    public function print(Request $request): View
    {
        $branch = $this->branch();

        return view('beauty::foh.today.print', [
            ...$this->day($branch, $this->dayOf($request)),
            'branchName' => (string) Branch::query()->find($branch)?->name(),
        ]);
    }

    public function move(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        abort_unless((int) $appointment->branch_id === $this->branch(), 404);

        app(BookingFlow::class)->move((int) $appointment->id, self::ACTIONS[$data['action']], $request->user()?->id, $data['reason'] ?? null);

        return back()->with('status', __('beauty::foh.today.moved.'.$data['action']));
    }

    /**
     * @return array{day: Carbon, bookings: Collection<int, array<string, mixed>>, walkins: Collection<int, QueueTicket>}
     */
    private function day(int $branch, Carbon $day): array
    {
        $bookings = Appointment::query()->where('branch_id', $branch)
            ->whereBetween('starts_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->orderBy('starts_at')->get();
        $lines = AppointmentLine::query()->whereIn('appointment_id', $bookings->pluck('id'))->orderBy('starts_at')->get()->groupBy('appointment_id');
        $services = Service::query()->whereIn('id', $lines->flatten()->pluck('service_id')->unique())->get()->keyBy('id');
        $pros = Professional::query()->whereIn('id', $lines->flatten()->pluck('professional_id')->filter()->unique())->pluck('display_name', 'id');
        $customers = \App\Modules\Customer\Models\Customer::query()->whereIn('id', $bookings->pluck('customer_id')->filter()->unique())->get()->keyBy('id');

        return [
            'day' => $day,
            'bookings' => $bookings->map(fn (Appointment $a) => [
                'model' => $a,
                'at' => Carbon::parse((string) $a->starts_at),
                'until' => Carbon::parse((string) $a->ends_at),
                'customer' => $a->customer_id === null ? null : $customers->get($a->customer_id),
                'lines' => ($lines->get($a->id) ?? collect())->map(fn ($l) => [
                    'service' => $services->get($l->service_id)?->{app()->getLocale() === 'bn' ? 'name_bn' : 'name_en'} ?: $services->get($l->service_id)?->name_en,
                    'pro' => $l->professional_id === null ? null : $pros->get($l->professional_id),
                ])->all(),
            ]),
            'walkins' => QueueController::models(app(QueueEngine::class)->waiting($branch))
                ->concat(QueueTicket::query()->where('branch_id', $branch)->whereDate('day', $day->toDateString())
                    ->whereNotIn('state', QueueTicket::OPEN)->orderBy('number')->get()),
        ];
    }

    private function dayOf(Request $request): Carbon
    {
        $raw = (string) $request->query('day', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? Carbon::parse($raw) : Carbon::today();
    }

    private function branch(): int
    {
        $branch = ViewedBranch::one() ?? CompanyContext::branchId();
        abort_if($branch === null, 404);

        return (int) $branch;
    }
}
