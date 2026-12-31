<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Crm\Models\Booking;
use App\Modules\Crm\Models\BookingPage;
use App\Modules\Crm\Services\Bookings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * বুকিং লিংক — কর্মীর দিক ([[Bookings]]): নিজের লিংক বানানো, বন্ধ করা, সামনের সাক্ষাৎ, বাতিল।
 *
 * ⛔ crm.booking.view — কেবল নিজের লিংক আর নিজের সাক্ষাৎ (বিক্রয়কর্মী কেবল নিজেরটা দেখেন);
 *    crm.booking.manage — সবার, আর অন্যের নামে লিংক। শাখা: দেখার শাখার লিংক (মডেলের শাখার দেয়াল)।
 */
final class BookingPageController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Bookings $bookings,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.booking.view')];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম), চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো, পাতা;
        // ⓘ সামনের সাক্ষাৎ আগের মতো দেখা যায় এমন সব লিংকের (শুধু এই পাতার নয়)
        $list = fn () => $this->pages($request)->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('title', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('active', __('crm::booking.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        $pages = ListSort::apply($query, $request, ['name_az' => [['is_active', 'desc'], ['title', 'asc']], 'newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']])
            ->paginate(PerPage::of())->withQueryString();
        $every = $this->pages($request)->get(['id', 'title', 'owner_user_id']);
        $all = $user->can('crm.booking.manage');

        return view('crm::booking.index', [
            'menu' => $this->menu->forUser($user),
            'filters' => Panel::of($filters, $list, $request),
            'pages' => $pages,
            'upcoming' => Booking::query()->whereIn('page_id', $every->pluck('id'))->where('status', Booking::BOOKED)
                ->where('starts_at', '>=', CarbonImmutable::now()->startOfDay())->orderBy('starts_at')->limit(100)->get(),
            'titles' => $every->pluck('title', 'id')->all(),
            'owners' => User::query()->whereKey($every->pluck('owner_user_id')->unique()->all())->pluck('name', 'id')->all(),
            'people' => $all ? $this->people()->all() : [(int) $user->id => $user->name],
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()
                : [],
            'days' => range(0, 6),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $user = $request->user();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'owner_user_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:150'],
            'duration_minutes' => ['required', 'integer', 'between:10,240'],
            'buffer_minutes' => ['nullable', 'integer', 'between:0,120'],
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'day_start' => ['required', 'date_format:H:i'],
            'day_end' => ['required', 'date_format:H:i'],
            'notice_hours' => ['nullable', 'integer', 'between:0,168'],
            'horizon_days' => ['nullable', 'integer', 'between:1,60'],
            'per_day_limit' => ['nullable', 'integer', 'between:1,50'],
            'location' => ['nullable', 'string', 'max:200'],
        ]);
        /* ⛔ অন্যের নামে লিংক কেবল manage চাবিতে; নইলে নিজের নামেই */
        $owner = $user->can('crm.booking.manage') ? (int) ($data['owner_user_id'] ?? $user->id) : (int) $user->id;
        if (! $this->people()->has($owner)) {
            throw ValidationException::withMessages(['owner_user_id' => __('crm::booking.owner_not_allowed')]);
        }
        $data['owner_user_id'] = $owner;

        try {
            $this->bookings->createPage($companyId, CompanyContext::branchId() ?? (int) $data['branch_id'], $data, (int) $user->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['title' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::booking.saved'));
    }

    public function close(Request $request, int $page): RedirectResponse
    {
        $this->bookings->close($this->pages($request)->findOrFail($page));

        return back()->with('saved', __('crm::booking.closed_now'));
    }

    public function cancel(Request $request, int $booking): RedirectResponse
    {
        $row = Booking::query()->whereIn('page_id', $this->pages($request)->select('id'))->findOrFail($booking);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        try {
            $this->bookings->cancel($row, $data['reason']);
        } catch (LogicException $e) {
            throw ValidationException::withMessages(['reason' => __('crm::booking.cannot_cancel')]);
        }

        return back()->with('saved', __('crm::booking.cancelled'));
    }

    /** @return Builder<BookingPage> নিজের, বা manage চাবিতে সবার — দেখার শাখার */
    private function pages(Request $request): Builder
    {
        return BookingPage::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->when(! $request->user()->can('crm.booking.manage'), fn ($q) => $q->where('owner_user_id', $request->user()->id));
    }

    /** @return Collection<int, string> কোম্পানির সচল মানুষ যাঁরা লিড দেখতে পান */
    private function people(): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('sales.lead.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}
