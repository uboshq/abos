<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Tip;
use App\Core\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ কর্মীর ফোন — "আমার দিন" (নমুনা B0 ট্যাব ৮; abos-64)। কর্মী কেবল নিজের বুকিং আর নিজের টিপ দেখেন, দোকানের আয় নয়।
 *
 * ⓘ কর্মী = এই ব্যবহারকারীর সাথে বাঁধা `bw_professionals` সারি; না থাকলে ৪০৩।
 * ⓘ "সেবা শুরু" BookingFlow দিয়ে (সম্মতির বাধাসহ); বিল রিসেপশনে। মাসের কমিশন আর পুলের টিপ Commission ইঞ্জিনের own() থেকে — কেবল নিজের সারি।
 */
final class MyDayController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly CommissionEngine $commission) {}

    public function show(Request $request): View
    {
        $me = Professional::query()->where('user_id', $request->user()?->id)->first();
        if ($me === null) {
            // মালিক/ম্যানেজারের কাছে মেনু থাকতে পারে, কিন্তু তিনি কর্মী-সারিতে বাঁধা নন — ৪০৩ নয়, কারণ লেখা
            return view('beauty::foh.my-day', ['menu' => $this->menu->forUser($request->user()), 'me' => null, 'rows' => collect(), 'tips' => '0', 'month' => null]);
        }
        $today = Carbon::today();
        $lines = AppointmentLine::query()->where('professional_id', $me->id)
            ->whereBetween('starts_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])->orderBy('starts_at')->get();
        $bookings = Appointment::query()->whereIn('id', $lines->pluck('appointment_id'))->get()->keyBy('id');
        $services = Service::query()->whereIn('id', $lines->pluck('service_id'))->get()->keyBy('id');
        $customers = \App\Modules\Customer\Models\Customer::query()->whereIn('id', $bookings->pluck('customer_id')->filter())->get()->keyBy('id');

        return view('beauty::foh.my-day', [
            'menu' => $this->menu->forUser($request->user()),
            'me' => $me,
            'rows' => $lines->map(fn ($l) => [
                'at' => Carbon::parse((string) $l->starts_at),
                'booking' => $bookings->get($l->appointment_id),
                'service' => $services->get($l->service_id)?->name_en,
                'customer' => ($b = $bookings->get($l->appointment_id)) && $b->customer_id ? $customers->get($b->customer_id)?->name() : null,
            ]),
            'tips' => Money::sumOf(Tip::query()->withoutGlobalScope('user-branch')->where('professional_id', $me->id)
                ->whereDate('created_at', $today)->get(), fn (Tip $t) => (string) $t->amount),
            'month' => $this->commission->own((int) $me->id, $today->format('Y-m')),
        ]);
    }

    /** নিজের বুকিংয়ে "সেবা শুরু" — কেবল যে বুকিংয়ে নিজের লাইন আছে */
    public function start(Request $request, Appointment $appointment): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless(AppointmentLine::query()->where('appointment_id', $appointment->id)->where('professional_id', $me->id)->exists(), 403);
        app(BookingFlow::class)->move((int) $appointment->id, BookingFlow::IN_SERVICE, $request->user()?->id);

        return back()->with('status', __('beauty::foh.today.moved.start'));
    }

    private function me(Request $request): Professional
    {
        $me = Professional::query()->where('user_id', $request->user()?->id)->first();
        abort_if($me === null, 403);

        return $me;
    }
}
