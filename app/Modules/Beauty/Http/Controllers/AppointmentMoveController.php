<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Booking\BookingFlow;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Appointment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * ⭐ ক্যালেন্ডারের কার্ড থেকে অবস্থা বদল — এসেছেন, সেবা শুরু, শেষ, আসেননি, বাতিল।
 * ⓘ নিয়ম সব [[BookingFlow]]-এ (কোথা থেকে কোথায়, কারণ, সম্মতির পাহারা, ঘর ছাড়া); এখানে কেবল চাবি দেখা।
 * ⛔ বাতিল আর আসেননি — আলাদা চাবি `beauty.appointment.cancel`।
 */
class AppointmentMoveController extends Controller implements HasMiddleware
{
    public function __construct(private readonly BookingFlow $flow) {}

    public static function middleware(): array
    {
        return [new Middleware('can:beauty.appointment.update')];
    }

    public function __invoke(Request $request, string $appointment): RedirectResponse
    {
        $row = Appointment::query()->wherePublicId($appointment)->firstOrFail();

        $data = $request->validate([
            'to' => ['required', Rule::in(array_keys(BookingFlow::MOVES))],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        if (in_array($data['to'], [BookingFlow::CANCELLED, BookingFlow::NO_SHOW], true)) {
            abort_unless($request->user()->can('beauty.appointment.cancel'), 403);
        }

        $this->flow->move((int) $row->id, $data['to'], (int) $request->user()->id, $data['reason'] ?? null);

        return back()->with('saved', __('beauty::calendar.moved', ['state' => __('beauty::calendar.state.'.$data['to'])]));
    }
}
