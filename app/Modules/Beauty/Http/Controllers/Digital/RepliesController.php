<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\InboundReply;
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
    /** newest first, as before */
    private const SORTS = ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']];

    public function index(Request $request, MenuBuilder $menu): View
    {
        $all = $request->query('show') === 'all';
        $branch = CompanyContext::branchId();
        // owner order 19 Dec: the full list frame - filter panel, search, sort, columns ([[Panel::of()]])
        $base = fn () => InboundReply::query()
            ->when(! $all, fn ($q) => $q->where('outcome', InboundReply::FOR_DESK)->whereNull('seen_at'))
            // a reply tied to a booking shows in that booking's branch; one with several bookings shows everywhere
            ->when($branch !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('appointment_id')
                ->orWhereIn('appointment_id', Appointment::query()->where('branch_id', $branch)->select('id'))))
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->where(
                fn ($w) => $w->where('phone', 'like', "%{$term}%")->orWhere('body', 'like', "%{$term}%")));
        $filters = Columns::set([
            Columns::between(__('beauty::booking.two_way.col_at'), 'created_at'),
            $all ? Columns::is('outcome', __('beauty::booking.two_way.col_outcome'), 'outcome', collect(InboundReply::OUTCOMES)
                ->mapWithKeys(fn ($o) => [$o => __('beauty::booking.two_way.outcome.'.$o)])->all()) : null,
        ]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), of: ['customer_id']));
        $filters->apply($query, $request);
        $rows = $query
            ->tap(fn ($q) => ListSort::apply($q, $request, self::SORTS))
            ->paginate(PerPage::of())->withQueryString();

        return view('beauty::digital.replies', [
            'menu' => $menu->forUser($request->user()),
            'rows' => $rows,
            'all' => $all,
            'filters' => Panel::of($filters, $base, $request),
            'sortOptions' => collect(self::SORTS)->keys()->mapWithKeys(fn ($k) => [$k => __('core.list_sort.'.$k)])->all(),
            'bookings' => Appointment::query()->whereIn('id', $rows->pluck('appointment_id')->filter())->get()->keyBy('id'),
            // the guests through each reply (company wall, no branch wall)
            'customers' => $rows->getCollection()->load('customer')->pluck('customer')->filter()->keyBy('id'),
        ]);
    }

    public function seen(int $reply): RedirectResponse
    {
        $row = InboundReply::query()->whereKey($reply)->firstOrFail();
        $row->forceFill(['seen_at' => now()])->save();

        return back()->with('status', __('beauty::booking.two_way.seen_done'));
    }
}
