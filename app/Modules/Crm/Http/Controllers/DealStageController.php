<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\DealAlerts;
use App\Modules\Crm\Services\StageGates;
use App\Modules\MasterData\Models\OpportunityStage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১ — ধাপের শর্তের পাতা (crm.stage_rule.manage) আর হার-জিতের পাতা (crm.win_loss.view; দেখার দেয়াল মেনে)।
 */
class DealStageController extends Controller implements HasMiddleware
{
    /** হার-জিতের সময়ের সবচেয়ে বড় ফাঁক — এক বছরের বেশি নয় (ভারী প্রশ্ন আটকাতে)। */
    private const MAX_DAYS = 366;

    public function __construct(
        private readonly StageGates $gates,
        private readonly DealAlerts $alerts,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.stage_rule.manage', only: ['rules', 'save']),
            new Middleware('can:crm.win_loss.view', only: ['winLoss', 'stuck']),
        ];
    }

    public function rules(Request $request): View
    {
        return view('crm::deal_stage.rules', [
            'menu' => $this->menu->forUser($request->user()),
            'stages' => OpportunityStage::query()->active()->orderBy('sort_order')->orderBy('id')->get(),
            'fields' => StageGates::FIELDS,
            'rules' => $this->gates->rules(),
            'limits' => $this->alerts->limits(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rule' => ['nullable', 'array'],
            'rule.*' => ['array'],
            'rule.*.*' => ['string', Rule::in(array_keys(StageGates::FIELDS))],
            'limit' => ['nullable', 'array'],
            'limit.*.days' => ['nullable', 'integer', 'min:0', 'max:999'],
            'limit.*.next' => ['nullable', 'boolean'],
        ]);

        $chosen = (array) ($data['rule'] ?? []);
        $limits = (array) ($data['limit'] ?? []);

        /* ⛔ কেবল এই কোম্পানির ধাপ — না পাঠানো ধাপের শর্ত মুছে যায় (সব টিক তুলে দিলে ঘর আসে না) */
        foreach (OpportunityStage::query()->active()->pluck('id') as $stageId) {
            $this->gates->setRules((int) $stageId, array_values((array) ($chosen[$stageId] ?? [])));
            /* ⭐ ফাঁক ২ — পড়ে থাকার সীমা আর পরের কাজের শর্ত ([[DealAlerts]]) */
            $this->alerts->setLimit((int) $stageId, (int) ($limits[$stageId]['days'] ?? 0), (bool) ($limits[$stageId]['next'] ?? false));
        }

        return redirect()->route('crm.deal_stage.rules')->with('saved', __('crm::stage.saved'));
    }

    /**
     * ⭐ ফাঁক ২ — এখন আটকে থাকা ডিল: পড়ে থাকা বা পরের কাজ নেই, দেখার দেয়ালের ভিতরে; সবচেয়ে পুরনো আগে, পাতা ভাগ, মোট সংখ্যা আর মূল্য।
     */
    public function stuck(Request $request): View
    {
        $rows = $this->alerts->stuck($this->alerts->visibleTo($request->user()))->sortByDesc('days')->values();
        // ⭐ ছাঁকনি — কেন আটকে, কোন ধাপে, কার (মালিক, ৩০ ডিসেম্বর ২০২৬); সারি মুহূর্তে গোনা, তাই ছাঁকা সংগ্রহেই — মোটও ছাঁকা সারির
        $filters = Facets::panel([
            Facets::pick('why', (string) __('crm::alert.why'), ['stale' => (string) __('crm::alert.stale'), 'no_next_step' => (string) __('crm::alert.no_next_step')]),
            Facets::pick('stage', (string) __('crm::stage.stage'), $rows->pluck('deal.stage')->filter()->unique('id')
                ->mapWithKeys(fn ($s) => [(int) $s->id => (string) ($s->name_bn ?: $s->name_en)])->all()),
            Facets::pick('salesperson', (string) __('crm::alert.salesperson'), $rows->pluck('deal.salesperson')->filter()->unique('id')
                ->mapWithKeys(fn ($p) => [(int) $p->id => (string) $p->name])->all()),
        ], $request);
        $why = in_array($request->query('why'), ['stale', 'no_next_step'], true) ? PhoneInput::text($request, 'why') : null;
        $stage = $request->integer('stage');
        $salesperson = $request->integer('salesperson');
        $rows = $rows->when($why, fn ($c) => $c->where($why, true))
            ->when($stage > 0, fn ($c) => $c->filter(fn ($r) => (int) $r['deal']->stage_id === $stage))
            ->when($salesperson > 0, fn ($c) => $c->filter(fn ($r) => (int) $r['deal']->salesperson?->id === $salesperson))
            ->values();
        $perPage = 25;
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('crm::deal_stage.stuck', [
            'filters' => $filters,
            'menu' => $this->menu->forUser($request->user()),
            'rows' => new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
                ['path' => $request->url(), 'query' => $request->query()]),
            'totals' => [
                'count' => $rows->count(),
                'stale' => $rows->where('stale', true)->count(),
                'no_next_step' => $rows->where('no_next_step', true)->count(),
                'value' => $rows->reduce(fn (string $t, $r) => bcadd($t, (string) $r['deal']->estimated_value, 4), '0'),
            ],
        ]);
    }

    public function winLoss(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->startOfMonth();

        if ($from->greaterThan($to) || $from->diffInDays($to) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => __('crm::stage.period_bad')]);
        }

        return view('crm::deal_stage.win_loss', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'report' => $this->gates->winLoss($request->user(), $from, $to),
        ]);
    }
}
