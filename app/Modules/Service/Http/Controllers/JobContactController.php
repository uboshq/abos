<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobContact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩২ — যোগাযোগের খাতা: জব দেখতে পারলেই লেখা যায়; "আজ যাঁদের ফোন করার কথা" তালিকা —
 *   প্রতিটা খোলা জবের শেষ লেখার "আবার কবে" আজ বা আগে।
 */
final class JobContactController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:view,job', only: ['store']),
            new Middleware('can:service.job.view', only: ['due']),
        ];
    }

    public function store(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(JobContact::CHANNELS)],
            'outcome' => ['required', Rule::in(JobContact::OUTCOMES)],
            'note' => ['nullable', 'string', 'max:300'],
            'next_at' => ['nullable', 'date', 'after:now', 'before:'.now()->addDays(90)->toDateString()],
        ]);
        if ($data['outcome'] === 'call_back' && empty($data['next_at'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['next_at' => __('service::validation.contact_next_needed')]);
        }
        JobContact::query()->create([...$data, 'job_card_id' => $job->id, 'created_by' => $request->user()?->id]);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.contact_saved'));
    }

    public function due(Request $request): View
    {
        $latest = JobContact::query()->selectRaw('MAX(id)')->groupBy('job_card_id');
        $term = trim(PhoneInput::text($request, 'q', ''));
        $list = JobContact::query()->with(['job', 'author'])->whereIn('id', $latest)
            ->whereNotNull('next_at')->where('next_at', '<=', Carbon::today()->endOfDay())
            /* ⓘ abos-64 — হেডারের দেখা শাখা মানে ([[ViewedBranch]]) */
            ->whereHas('job', fn ($q) => \App\Core\Support\ViewedBranch::narrow($q->whereIn('status', JobCard::OPEN_STATES), 'svc_job_cards.branch_id'))
            ->when($term !== '', fn ($q) => $q->whereHas('job', fn ($j) => $j->where(fn ($w) => $w->where('document_no', 'like', '%'.$term.'%')
                ->orWhere('customer_name', 'like', '%'.$term.'%')->orWhere('customer_phone', 'like', '%'.$term.'%'))));
        $filters = Columns::set([
            (new ChoiceFacet('when', (string) __('service::field.contact_when'), [
                'late' => ['label' => (string) __('service::field.contact_late'), 'tone' => 'red', 'apply' => fn (Builder $q) => $q->where('next_at', '<', Carbon::now())],
                'today' => ['label' => (string) __('service::field.contact_later_today'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q->where('next_at', '>=', Carbon::now())],
            ]))->look('amber', '◷'),
            Columns::is('outcome', (string) __('service::field.contact_outcome'), 'outcome', (array) __('service::field.contact_outcome_is')),
        ]);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', by: 'created_by'));
        $filters->apply($list, $request);
        $rows = $list->tap(fn ($q) => HeaderSort::offer($q, 'next_at', null))->orderBy('next_at')->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('service::contacts.due', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'filters' => Panel::of($filters, fn () => clone $whole, $request)]);
    }
}
