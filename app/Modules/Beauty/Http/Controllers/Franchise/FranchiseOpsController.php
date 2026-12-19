<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Franchise;

use App\Core\Engines\Settlement\SettlementEngine;
use App\Core\Engines\Settlement\SettlementRefused;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\Franchise\CrossRedemption;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\Franchise\Inspection;
use App\Modules\Beauty\Models\Franchise\InspectionChecklist;
use App\Modules\Beauty\Models\Franchise\RoyaltyRun;
use App\Modules\Beauty\Services\Franchise\InspectionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ — চুক্তির বাইরের তিন পর্দা:
 *   ক্রস-রিডেম্পশন (আমাদের বিক্রি করা প্যাকেজ/গিফট/মেম্বারশিপ অন্য কোম্পানির দোকানে ব্যবহার → মাসের বিবরণী, ছাপা, [[SettlementEngine]]),
 *   মান-পরিদর্শন (চেকলিস্ট, শাখার পরিদর্শন, স্কোর — [[InspectionService]]),
 *   মাসের রয়্যালটির বিবরণী (ছাপা, দুই পক্ষের সই)।
 */
final class FranchiseOpsController extends Controller implements HasMiddleware
{
    use \App\Core\Concerns\GrandTotals;

    public function __construct(private readonly MenuBuilder $menu, private readonly SettlementEngine $settlement, private readonly InspectionService $inspections) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:beauty.franchise.view', only: ['redemptions', 'redemptionStatement', 'inspectionsIndex', 'inspection', 'royaltyStatement']),
            new Middleware('can:beauty.franchise.royalty', only: ['redeem', 'settle']),
            new Middleware('can:beauty.inspection.manage', only: ['storeChecklist', 'toggleChecklist', 'createInspection', 'storeInspection']),
        ];
    }

    // ── ক্রস-রিডেম্পশন ──────────────────────────────────────────────

    public function redemptions(Request $request): View
    {
        $period = (string) $request->query('period', '');
        $to = (int) $request->query('to_company', 0);
        $open = (string) $request->query('open', '');
        $q = trim((string) $request->query('q', ''));
        $rows = CrossRedemption::query()->with('toCompany')
            ->when(preg_match('/^\d{4}-\d{2}$/', $period) === 1, fn ($w) => $w->where('period', $period))
            ->when($to > 0, fn ($w) => $w->where('to_company_id', $to))
            ->when($open === 'open', fn ($w) => $w->whereNull('settled_at'))
            ->when($open === 'settled', fn ($w) => $w->whereNotNull('settled_at'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('reference', 'like', '%'.$q.'%')->orWhere('statement_no', 'like', '%'.$q.'%')));
        [$from, $till] = \App\Modules\Beauty\Support\BeautyLists::range($request);
        $rows->when($from, fn ($w) => $w->where('redeemed_at', '>=', $from))
            ->when($till, fn ($w) => $w->where('redeemed_at', '<', \Carbon\CarbonImmutable::parse($till)->addDay()->toDateString()));
        $sort = \App\Modules\Beauty\Support\BeautyLists::sort($rows, $request, [
            'recent' => fn ($w) => $w->orderByDesc('redeemed_at')->orderByDesc('id'),
            'oldest' => fn ($w) => $w->orderBy('redeemed_at')->orderBy('id'),
            'amount' => fn ($w) => $w->orderByDesc('value'),
        ]);
        $grand = $this->grandTotals($rows, ['value' => 't.value', 'payable' => 't.payable']);

        return view('beauty::franchise.redemptions', ['menu' => $this->menu->forUser($request->user()), 'period' => $period, 'to' => $to, 'open' => $open, 'q' => $q, 'sort' => $sort,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::redemptions($request, $this->partners()),
            'grand' => $grand, 'companies' => $this->partners(), 'lastMonth' => now()->subMonthNoOverflow()->format('Y-m'),
            'rows' => $rows->paginate(\App\Core\Support\PerPage::of())->withQueryString()]);
    }

    public function redeem(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to_company_id' => ['required', 'integer', Rule::in(array_keys($this->partners()))],
            'kind' => ['required', Rule::in(CrossRedemption::KINDS)],
            'reference' => ['nullable', 'string', 'max:60'],
            'value' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'redeemed_on' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $this->engine(fn () => $this->settlement->redeemElsewhere((int) $data['to_company_id'], null, $data['kind'], null, $data['reference'] ?? null,
            (string) $data['value'], CarbonImmutable::parse($data['redeemed_on']), $request->user()?->id), 'value');

        return redirect()->route('beauty.franchise.redemptions')->with('saved', __('beauty::franchise.m.redeemed'));
    }

    public function settle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to_company_id' => ['required', 'integer', Rule::in(array_keys($this->partners()))],
            'period' => ['required', 'string', 'size:7'],
        ]);
        $done = $this->engine(fn () => $this->settlement->settleRedemptions((int) $data['to_company_id'], $data['period']), 'period');

        return redirect()->route('beauty.franchise.redemptions.statement', ['statement' => $done['statement_no']])
            ->with('saved', __('beauty::franchise.m.settled', ['no' => $done['statement_no']]));
    }

    /** একটা বিবরণী — পর্দায় আর ?print=1-এ কাগজে, দুই কোম্পানির সইয়ের ঘরসহ */
    public function redemptionStatement(Request $request, string $statement): View
    {
        $rows = CrossRedemption::query()->with('toCompany')->where('statement_no', $statement)->orderBy('redeemed_at')->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);
        $sum = fn (string $col): string => $rows->reduce(fn (string $s, CrossRedemption $r): string => bcadd($s, (string) $r->{$col}, 4), '0');

        return view($request->boolean('print') ? 'beauty::franchise.redemption-print' : 'beauty::franchise.redemption-statement', [
            'menu' => $request->boolean('print') ? [] : $this->menu->forUser($request->user()),
            'statement' => $statement, 'rows' => $rows, 'partner' => $rows->first()?->toCompany, 'period' => (string) $rows->first()?->period,
            'company' => \App\Models\Company::query()->find(CompanyContext::id()),
            'grand' => ['value' => $sum('value'), 'payable' => $sum('payable')]]);
    }

    // ── মান-পরিদর্শন ────────────────────────────────────────────────

    public function inspectionsIndex(Request $request): View
    {
        $branch = (int) $request->query('branch', 0);
        $q = trim((string) $request->query('q', ''));
        $reach = self::ownsTheFranchise($request->user()) ? null : app(\App\Core\Services\DataScope::class)->viewBranchIds($request->user());
        $rows = Inspection::query()->with('checklist')
            ->when($branch > 0, fn ($w) => $w->where('branch_id', $branch))
            // ⓘ ফ্র্যাঞ্চাইজের মালিক সব শাখা; বাকিরা নিজের নাগালের শাখার পরিদর্শন ([[seesBranch()]])
            ->when($reach !== null, fn ($w) => $w->whereIn('branch_id', $reach ?: [0]))
            ->when($q !== '', fn ($w) => $w->where('note', 'like', '%'.$q.'%'))
            ->when($request->integer('checklist') > 0, fn ($w) => $w->where('checklist_id', $request->integer('checklist')));
        [$from, $till] = \App\Modules\Beauty\Support\BeautyLists::range($request);
        $rows->when($from, fn ($w) => $w->where('inspected_at', '>=', $from))->when($till, fn ($w) => $w->where('inspected_at', '<=', $till));
        $sort = \App\Modules\Beauty\Support\BeautyLists::sort($rows, $request, [
            'recent' => fn ($w) => $w->orderByDesc('inspected_at')->orderByDesc('id'),
            'oldest' => fn ($w) => $w->orderBy('inspected_at')->orderBy('id'),
            'score_low' => fn ($w) => $w->orderBy('score'),
        ]);
        $average = $this->average($rows); // ⓘ পাতা ভাগের আগে — paginate কোয়েরিতে limit বসায়
        $page = $rows->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        $checklists = InspectionChecklist::query()->orderByDesc('active')->orderBy('name')->get();

        return view('beauty::franchise.inspections', ['menu' => $this->menu->forUser($request->user()), 'rows' => $page, 'q' => $q, 'branch' => $branch, 'sort' => $sort,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::inspections($request, $this->branches(), $checklists->pluck('name', 'id')->all()),
            'branches' => $this->branches(), 'checklists' => $checklists,
            'average' => $average]);
    }

    public function storeChecklist(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'items' => ['required', 'string', 'max:5000']]);
        $items = self::items($data['items']);
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('beauty::franchise.v.checklist_empty')]);
        }
        InspectionChecklist::query()->create(['name' => $data['name'], 'items' => $items, 'active' => true]);

        return redirect()->route('beauty.franchise.inspections')->with('saved', __('beauty::franchise.m.checklist_saved'));
    }

    public function toggleChecklist(InspectionChecklist $checklist): RedirectResponse
    {
        $checklist->forceFill(['active' => ! $checklist->active])->save();

        return redirect()->route('beauty.franchise.inspections')->with('saved', __('beauty::franchise.m.checklist_saved'));
    }

    public function createInspection(Request $request): View
    {
        $checklist = InspectionChecklist::query()->where('active', true)->findOrFail((int) $request->query('checklist'));

        return view('beauty::franchise.inspection-form', ['menu' => $this->menu->forUser($request->user()), 'checklist' => $checklist,
            'branches' => $this->branches(), 'agreements' => $this->liveAgreements()]);
    }

    public function storeInspection(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'checklist_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer', Rule::in(array_keys($this->branches()))],
            'agreement_id' => ['nullable', 'integer', Rule::in(array_keys($this->liveAgreements()))],
            'answers' => ['array'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        abort_unless(self::seesBranch($request->user(), (int) $data['branch_id']), 404);
        $checklist = InspectionChecklist::query()->findOrFail((int) $data['checklist_id']);
        $answers = [];
        foreach (array_keys(array_values((array) $checklist->items)) as $i) {
            $answers[$i] = $request->input('answers.'.$i);
            if ($answers[$i] === null) {
                unset($answers[$i]);
            }
        }
        $done = $this->inspections->record($checklist, (int) $data['branch_id'], isset($data['agreement_id']) ? (int) $data['agreement_id'] : null,
            $answers, $data['note'] ?? null, $request->user()?->id);

        return redirect()->route('beauty.franchise.inspection', ['inspection' => $done->id])->with('saved', __('beauty::franchise.m.inspected', ['score' => $done->score]));
    }

    public function inspection(Request $request, Inspection $inspection): View
    {
        abort_unless(self::seesBranch($request->user(), (int) $inspection->branch_id), 404);
        $inspection->load('checklist');

        return view('beauty::franchise.inspection', ['menu' => $this->menu->forUser($request->user()), 'inspection' => $inspection,
            'branchName' => $this->branches()[(int) $inspection->branch_id] ?? '#'.$inspection->branch_id,
            'agreement' => $inspection->agreement_id ? FranchiseAgreement::query()->find($inspection->agreement_id) : null]);
    }

    // ── রয়্যালটির বিবরণী ────────────────────────────────────────────

    public function royaltyStatement(Request $request, FranchiseAgreement $agreement, RoyaltyRun $run): View
    {
        abort_unless((int) $run->agreement_id === (int) $agreement->id, 404);
        $agreement->load('franchisee');

        // ⓘ চালান হলে দুই খাতার ভাউচার নম্বর — ফ্র্যাঞ্চাইজিরটা তাদের কোম্পানিতে, তাই কোম্পানি ধরে খোঁজা
        $no = fn (?int $id, int $company): ?string => $id === null ? null : \App\Modules\Accounts\Models\Voucher::withoutGlobalScopes()
            ->where('company_id', $company)->whereKey($id)->value('document_no');

        return view('beauty::franchise.royalty-print', ['agreement' => $agreement, 'run' => $run,
            'company' => \App\Models\Company::query()->find(CompanyContext::id()),
            'ours' => $no($run->franchisor_voucher_id === null ? null : (int) $run->franchisor_voucher_id, (int) CompanyContext::id()),
            'theirs' => $no($run->franchisee_voucher_id === null ? null : (int) $run->franchisee_voucher_id, (int) $agreement->franchisee_company_id)]);
    }

    // ── ভেতরের কাজ ──────────────────────────────────────────────────

    /** "প্রশ্ন | ভার" প্রতি লাইনে; ভার না দিলে ১ @return list<array{text: string, weight: string}> */
    public static function items(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            if ($parts[0] === '') {
                continue;
            }
            $w = isset($parts[1]) && is_numeric($parts[1]) && bccomp($parts[1], '0', 4) > 0 ? bcadd($parts[1], '0', 2) : '1';
            $out[] = ['text' => mb_substr($parts[0], 0, 200), 'weight' => $w];
        }

        return array_slice($out, 0, 100);
    }

    /** তালিকার গড় স্কোর (ফিল্টার মেনে) */
    private function average(\Illuminate\Database\Eloquent\Builder $rows): string
    {
        $q = (clone $rows)->reorder();
        $n = (int) $q->count();
        if ($n === 0) {
            return '0.00';
        }

        return bcdiv((string) ((clone $rows)->reorder()->sum('score')), (string) $n, 2);
    }

    /**
     * নিজের শাখা আর চালু চুক্তির ফ্র্যাঞ্চাইজির শাখা — পরিদর্শক দুই জায়গাতেই যায়।
     *
     * @return array<int, string>
     */
    private function branches(): array
    {
        $companies = [(int) CompanyContext::id(), ...array_map('intval', FranchiseAgreement::query()->whereIn('state', ['signed', 'active'])->pluck('franchisee_company_id')->all())];

        return Branch::acrossAllCompanies()->whereIn('company_id', array_unique($companies))->orderBy('company_id')->orderBy('name_en')->get()
            ->mapWithKeys(fn (Branch $b): array => [(int) $b->id => $b->name()])->all();
    }

    /** @return array<int, string> */
    private function liveAgreements(): array
    {
        return FranchiseAgreement::query()->whereIn('state', ['signed', 'active'])->orderBy('document_no')->pluck('document_no', 'id')
            ->mapWithKeys(fn ($no, $id): array => [(int) $id => (string) $no])->all();
    }

    /**
     * যাদের সাথে চুক্তি আছে (দুই দিকেই) — ক্রস-রিডেম্পশন এদের দোকানেই।
     *
     * @return array<int, string>
     */
    private function partners(): array
    {
        $me = (int) CompanyContext::id();
        $ids = FranchiseAgreement::acrossAllCompanies()->whereIn('state', ['signed', 'active'])
            ->where(fn ($q) => $q->where('company_id', $me)->orWhere('franchisee_company_id', $me))
            ->get(['company_id', 'franchisee_company_id'])
            ->flatMap(fn ($a): array => [(int) $a->company_id, (int) $a->franchisee_company_id])->unique()->reject(fn (int $id): bool => $id === $me)->all();

        return \App\Models\Company::query()->whereKey($ids)->orderBy('name_en')->get()
            ->mapWithKeys(fn ($c): array => [(int) $c->id => (string) ($c->name_bn ?: $c->name_en)])->all();
    }

    private function engine(callable $call, string $field): mixed
    {
        try {
            return $call();
        } catch (SettlementRefused $e) {
            throw ValidationException::withMessages([$field => __('beauty::franchise.v.'.$e->reason, $e->params)]);
        }
    }

    /** ফ্র্যাঞ্চাইজের মালিক — সব শাখার পরিদর্শন দেখেন (CO, ১৯ ডিসেম্বর ২০২৬) */
    private static function ownsTheFranchise(?\App\Models\User $user): bool
    {
        return $user !== null && $user->can('beauty.franchise.manage');
    }

    /** মালিক সব শাখা; বাকিরা কেবল নিজের নাগালের ([[BranchWall::allows()]]) — অন্যটা ৪০৪ */
    private static function seesBranch(?\App\Models\User $user, int $branchId): bool
    {
        return self::ownsTheFranchise($user) || \App\Modules\Beauty\Support\BranchWall::allows($user, $branchId);
    }
}
