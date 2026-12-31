<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\TableBooking;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Services\TableBookings;
use App\Modules\Restaurant\Support\RestaurantLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › বুকিং (মালিক, ১৭ ডিসেম্বর ২০২৬; [[TableBookings]])।
 * ⛔ দেখা `restaurant.view`; বুকিং নেওয়া/বদল `restaurant.reservation.manage`; বসানো (অর্ডার খোলে) আরও `restaurant.order.manage`।
 */
final class ReservationController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly TableBookings $bookings) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.reservation.manage', except: ['index']),
            new Middleware('can:restaurant.order.manage', only: ['seat']),
        ];
    }

    public function index(Request $request): View
    {
        $day = $request->filled('date') ? rescue(fn () => Carbon::parse(PhoneInput::moment($request->query('date')) ?? 'now'), today(), false) : today();
        $branchId = RestaurantBranch::current() ?? 0;

        $q = trim(PhoneInput::text($request, 'q', ''));
        // ⭐ ABOS-এর তালিকার ছাঁচ — দিনের ঘর (আগের `date` চাবি) আর অবস্থা ধরে গোনা ছাঁকনি ([[Panel::of()]])
        $set = new FilterSet([
            Facets::day('date', __('restaurant::bookings.day'), $day->toDateString()),
            RestaurantLists::choice('status', __('restaurant::bookings.status'), collect(TableBooking::STATUSES)->mapWithKeys(fn ($s) => [$s => __('restaurant::bookings.status_'.$s)])->all(), 'status', 'violet'),
        ]);
        $base = fn () => TableBooking::query()->where('branch_id', $branchId)->whereDate('starts_at', $day->toDateString())
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('guest_name', 'like', '%'.$q.'%')->orWhere('guest_phone', 'like', '%'.$q.'%')));
        $query = $base()->with(['table', 'order']);
        $set = $set->plus(Standard::facets($base(), branch: 'branch_id', by: 'created_by'));
        $set->apply($query, $request);
        $sort = RestaurantLists::sort($query, $request, ['time' => fn ($w) => $w->orderBy('starts_at'), 'recent' => fn ($w) => $w->orderByDesc('starts_at')]);

        return view('restaurant::reservation.index', [
            'menu' => $this->menu->forUser($request->user()),
            'day' => $day,
            'sort' => $sort,
            'filters' => Panel::of($set, $base, $request),
            'bookings' => $query->paginate(PerPage::of())->withQueryString(),
            'tables' => DiningTable::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('area')->orderBy('code')->get(),
            'canManage' => (bool) $request->user()?->can('restaurant.reservation.manage'),
            'canSeat' => (bool) $request->user()?->can('restaurant.order.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:80'],
            'guest_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'party_size' => ['required', 'integer', 'min:1', 'max:200'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'minutes' => ['nullable', 'integer', 'min:15', 'max:600'],
            'table_id' => ['nullable', 'integer', Rule::exists('rest_tables', 'id')->where('company_id', CompanyContext::id())],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $booking = $this->bookings->book([
            'guest_name' => (string) $data['guest_name'], 'guest_phone' => (string) $data['guest_phone'], 'party_size' => (int) $data['party_size'],
            'starts_at' => $data['date'].' '.$data['time'], 'minutes' => (int) ($data['minutes'] ?? 90),
            'table_id' => isset($data['table_id']) ? (int) $data['table_id'] : null, 'note' => $data['note'] ?? null,
        ], $request->user());

        return redirect()->route('restaurant.reservation.index', ['date' => $booking->starts_at->toDateString()])->with('status', __('restaurant::bookings.booked'));
    }

    public function assign(Request $request, int $booking): RedirectResponse
    {
        $row = TableBooking::query()->inViewedBranch()->findOrFail($booking);
        $data = $request->validate(['table_id' => ['required', 'integer', Rule::exists('rest_tables', 'id')->where('company_id', CompanyContext::id())]]);
        $this->bookings->assign($row, (int) $data['table_id']);

        return back()->with('status', __('restaurant::bookings.assigned'));
    }

    public function seat(Request $request, int $booking): RedirectResponse
    {
        $order = $this->bookings->seat(TableBooking::query()->inViewedBranch()->findOrFail($booking), $request->user());

        return redirect()->route('restaurant.order.show', $order->id)->with('status', __('restaurant::orders.opened', ['no' => $order->order_no]));
    }

    public function close(Request $request, int $booking): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in([TableBooking::NO_SHOW, TableBooking::CANCELLED])]]);
        $this->bookings->close(TableBooking::query()->inViewedBranch()->findOrFail($booking), (string) $data['status']);

        return back()->with('status', __('restaurant::bookings.status_'.$data['status']));
    }
}
