<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Services\Digital\StaffCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Beauty plan row 18 - "my calendar": the signed-in professional (bw_professionals.user_id, as on "My day") makes or removes
 * her own calendar link; the feed itself opens by the link's token ([[\App\Modules\Beauty\TokenDoors\BeautyStaffCalendarDoor]]).
 */
final class StaffCalendarController extends Controller
{
    public function __construct(private readonly StaffCalendar $calendar) {}

    public function show(Request $request, MenuBuilder $menu): View
    {
        return view('beauty::digital.my-calendar', [
            'menu' => $menu->forUser($request->user()),
            'me' => $this->me($request),
            'url' => session('calendar_url'),
        ]);
    }

    public function issue(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        abort_if($me === null, 404);
        $token = $this->calendar->issue($me);

        // shown once on the next page (this user's own session); only the hash stays in the books
        return redirect()->route('beauty.my_calendar')->with('calendar_url', route('beauty.public.calendar', $token))
            ->with('status', __('beauty::booking.staff_calendar.made'));
    }

    public function revoke(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        abort_if($me === null, 404);
        $this->calendar->revoke($me);

        return redirect()->route('beauty.my_calendar')->with('status', __('beauty::booking.staff_calendar.removed'));
    }

    /** the feed - the door opened the company; the professional is found again here (two layers) */
    public function feed(string $token): Response
    {
        $professional = $this->calendar->forToken($token);
        abort_if($professional === null, 404);

        return response($this->calendar->ics($professional), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="bookings.ics"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function me(Request $request): ?Professional
    {
        return Professional::query()->where('user_id', $request->user()?->id)->where('active', true)->first();
    }
}
