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
use App\Modules\Crm\Models\Event;
use App\Modules\Crm\Models\EventRegistration;
use App\Modules\Crm\Services\Events;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * ইভেন্ট আর ওয়েবিনার — কর্মীর দিক ([[Events]]): তালিকা, নতুন, কে নাম লেখালেন, দরজায় কোড, না-আসা, বন্ধ।
 *
 * ⛔ crm.event.view দেখা আর দরজায় কোড মেলানো; crm.event.manage বানানো, বন্ধ, না-আসা লেখা। দেখার শাখার ইভেন্ট।
 */
final class EventController extends Controller implements HasMiddleware
{
    public const PEOPLE_MAX = 2000;

    public function __construct(
        private readonly Events $events,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.event.view'),
            new Middleware('can:crm.event.manage', only: ['store', 'close', 'noShows']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম), খোলা/বন্ধ প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => $this->scoped()->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('title', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('open', __('crm::event.state'), 'is_open', ['1' => __('crm::event.open'), '0' => __('crm::event.closed')]),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        $events = ListSort::apply($query, $request, ['newest' => ['starts_at', 'desc'], 'oldest' => ['starts_at', 'asc'], 'name_az' => ['title', 'asc']])
            ->paginate(PerPage::of())->withQueryString();

        return view('crm::event.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'events' => $events,
            'counts' => EventRegistration::query()->whereIn('event_id', $events->getCollection()->pluck('id'))->whereIn('status', ['registered', 'attended'])
                ->selectRaw('event_id, count(*) as n')->groupBy('event_id')->pluck('n', 'event_id')->all(),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all() : [],
            'canManage' => $request->user()->can('crm.event.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'title' => ['required', 'string', 'max:150'],
            'about' => ['nullable', 'string', 'max:3000'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'place' => ['nullable', 'string', 'max:200'],
            'online_link' => ['nullable', 'string', 'max:500'],
            'seats' => ['nullable', 'integer', 'between:1,100000'],
        ]);
        try {
            $event = $this->events->create($companyId, CompanyContext::branchId() ?? (int) $data['branch_id'], $data, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['title' => $e->getMessage()]);
        }

        return redirect()->route('crm.event.show', $event->id)->with('saved', __('crm::event.saved'));
    }

    public function show(Request $request, int $event): View
    {
        $record = $this->scoped()->findOrFail($event);

        return view('crm::event.show', [
            'menu' => $this->menu->forUser($request->user()),
            'event' => $record,
            'link' => route('crm.event.public', $record->token),
            /* ⓘ ২০০০-এর বেশি হলে তালিকা কাটা — পর্দায় বলা হয় (abos-64) */
            'people' => ($people = EventRegistration::query()->where('event_id', $record->id)->orderBy('name')->limit(self::PEOPLE_MAX + 1)->get())->take(self::PEOPLE_MAX),
            'peopleCut' => $people->count() > self::PEOPLE_MAX,
            'counts' => $this->events->counts($record),
            'left' => $this->events->seatsLeft($record),
            'canManage' => $request->user()->can('crm.event.manage'),
        ]);
    }

    public function checkIn(Request $request, int $event): RedirectResponse
    {
        $record = $this->scoped()->findOrFail($event);
        $data = $request->validate(['code' => ['required', 'string', 'max:8']]);
        try {
            $reg = $this->events->checkIn($record, $data['code']);
        } catch (InvalidArgumentException|LogicException) {
            throw ValidationException::withMessages(['code' => __('crm::event.code_wrong')]);
        }

        return back()->with('saved', __('crm::event.checked_in', ['name' => $reg->name]));
    }

    public function noShows(Request $request, int $event): RedirectResponse
    {
        $record = $this->scoped()->findOrFail($event);
        try {
            $n = $this->events->markNoShows($record);
        } catch (LogicException) {
            throw ValidationException::withMessages(['code' => __('crm::event.not_ended')]);
        }

        return back()->with('saved', __('crm::event.no_shows_marked', ['n' => $n]));
    }

    public function close(Request $request, int $event): RedirectResponse
    {
        $this->events->close($this->scoped()->findOrFail($event));

        return back()->with('saved', __('crm::event.closed_now'));
    }

    /** @return Builder<Event> */
    private function scoped(): Builder
    {
        return Event::query()->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()));
    }
}
