<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\InboundReply;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beauty plan rows 17/73 - the desk's list of guests' "1" / "2" replies ([[\App\Modules\Beauty\Services\Digital\TwoWayReplies]]):
 * by default the ones the desk must look at (several bookings, a deposit or a clinical check owed, a refused move) and not
 * yet seen; "all" shows every reply and what it did. Only bookings of the branch in view.
 */
final class RepliesController extends Controller
{
    public function index(Request $request, MenuBuilder $menu): View
    {
        $all = $request->query('show') === 'all';
        $branch = CompanyContext::branchId();
        $rows = InboundReply::query()
            ->when(! $all, fn ($q) => $q->where('outcome', InboundReply::FOR_DESK)->whereNull('seen_at'))
            // a reply tied to a booking shows in that booking's branch; one with several bookings shows everywhere
            ->when($branch !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('appointment_id')
                ->orWhereIn('appointment_id', Appointment::query()->where('branch_id', $branch)->select('id'))))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('beauty::digital.replies', [
            'menu' => $menu->forUser($request->user()),
            'rows' => $rows,
            'all' => $all,
            'bookings' => Appointment::query()->whereIn('id', $rows->pluck('appointment_id')->filter())->get()->keyBy('id'),
            'customers' => Customer::query()->whereIn('id', $rows->pluck('customer_id')->filter())->get()->keyBy('id'),
        ]);
    }

    public function seen(int $reply): RedirectResponse
    {
        $row = InboundReply::query()->whereKey($reply)->firstOrFail();
        $row->forceFill(['seen_at' => now()])->save();

        return back()->with('status', __('beauty::booking.two_way.seen_done'));
    }
}
