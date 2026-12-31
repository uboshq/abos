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
use App\Modules\Crm\Models\Playbook;
use App\Modules\Crm\Models\PlaybookAnswer;
use App\Modules\Crm\Services\Playbooks;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\OpportunityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৫ — প্লেবুক বানানো (crm.playbook.manage) আর ডিলে উত্তর দেওয়া (crm.playbook.use; ডিল দেখার দেয়ালের ভিতরে)।
 */
class PlaybookController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Playbooks $playbooks,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.playbook.manage', only: ['index', 'create', 'store', 'close']),
            new Middleware('can:crm.playbook.use', only: ['fill', 'answer']),
        ];
    }

    public function index(Request $request): View
    {
        $base = Playbook::query()->where('company_id', CompanyContext::id());
        $list = fn () => (clone $base)->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('active', __('crm::playbook.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list()->withCount('questions');
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', by: 'created_by'));
        $filters->apply($query, $request);

        return view('crm::playbook.index', [
            'menu' => $this->menu->forUser($request->user()),
            // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম), চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো
            'filters' => Panel::of($filters, $list, $request),
            'books' => ListSort::apply($query, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc'], 'name_az' => ['name', 'asc']])
                ->paginate(PerPage::of())->withQueryString(),
            'stages' => OpportunityStage::query()->withTrashed()->pluck('name_en', 'id'),
            'answeredDeals' => PlaybookAnswer::query()->where('company_id', CompanyContext::id())
                ->groupBy('playbook_id')->selectRaw('playbook_id, COUNT(DISTINCT opportunity_id) as deals')->pluck('deals', 'playbook_id'),
            'totals' => [
                'all' => (clone $base)->count(),
                'active' => (clone $base)->where('is_active', true)->count(),
                'deals' => PlaybookAnswer::query()->where('company_id', CompanyContext::id())->distinct()->count('opportunity_id'),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return view('crm::playbook.create', [
            'menu' => $this->menu->forUser($request->user()),
            'stages' => OpportunityStage::query()->active()->orderBy('sort_order')->get()
                ->filter(fn ($s) => ! $s->is_won && ! $s->is_lost)
                ->mapWithKeys(fn ($s) => [$s->id => $s->name_bn ?: $s->name_en]),
            'rows' => 6,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'guidance' => ['nullable', 'string', 'max:2000'],
            'stage_id' => ['nullable', 'integer'],
            'purpose' => ['nullable', 'in:deal,shop_visit'],
            'questions' => ['required', 'array', 'max:'.Playbooks::MAX_QUESTIONS],
            'questions.*.question' => ['nullable', 'string', 'max:300'],
            'questions.*.kind' => ['nullable', 'string'],
            'questions.*.choices' => ['nullable', 'string', 'max:1000'],
            'questions.*.required' => ['nullable', 'boolean'],
        ]);

        try {
            $this->playbooks->create($data, $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['questions' => $e->getMessage()]);
        }

        return redirect()->route('crm.playbook.index')->with('saved', __('crm::playbook.saved'));
    }

    public function close(Request $request, int $playbook): RedirectResponse
    {
        Playbook::query()->where('company_id', CompanyContext::id())->findOrFail($playbook)->update(['is_active' => false]);

        return redirect()->route('crm.playbook.index')->with('saved', __('crm::playbook.closed'));
    }

    public function fill(Request $request, int $deal, int $playbook): View
    {
        [$record, $book] = $this->pair($request, $deal, $playbook);
        $entry = $this->playbooks->forDeal($record)->first(fn ($row) => $row['playbook']->id === $book->id);
        abort_if($entry === null, 404);

        return view('crm::playbook.fill', [
            'menu' => $this->menu->forUser($request->user()),
            'deal' => $record,
            'entry' => $entry,
        ]);
    }

    public function answer(Request $request, int $deal, int $playbook): RedirectResponse
    {
        [$record, $book] = $this->pair($request, $deal, $playbook);
        $data = $request->validate(['answer' => ['nullable', 'array'], 'answer.*' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->playbooks->answer($record, $book->load('questions'), (array) ($data['answer'] ?? []), $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['answer' => $e->getMessage()]);
        }

        return redirect()->route('sales.opportunity.show', $record->id)->with('saved', __('crm::playbook.answered'));
    }

    /** @return array{0: Opportunity, 1: Playbook} — ডিল দেখার দেয়ালের ভিতরে, প্লেবুক এই কোম্পানির */
    private function pair(Request $request, int $deal, int $playbook): array
    {
        $record = Opportunity::query()->visibleTo($request->user())->findOrFail($deal);
        /* ⛔ দলের "read" ভূমিকা উত্তর লেখেন না ([[OpportunityService::mayEdit()]]) */
        abort_unless(app(OpportunityService::class)->mayEdit($record, $request->user()), 403);

        return [
            $record,
            Playbook::query()->where('company_id', CompanyContext::id())->findOrFail($playbook),
        ];
    }
}
