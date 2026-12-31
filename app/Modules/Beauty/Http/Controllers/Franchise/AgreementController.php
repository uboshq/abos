<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Franchise;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Settlement\SettlementEngine;
use App\Core\Engines\Settlement\SettlementRefused;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\Franchise\FranchiseDisclosure;
use App\Modules\Beauty\Models\Franchise\Inspection;
use App\Modules\Beauty\Models\Franchise\RoyaltyRun;
use App\Modules\Beauty\Services\Franchise\FranchiseService;
use App\Modules\Beauty\Support\BeautyListFilters;
use App\Modules\Beauty\Support\BeautyLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ — চুক্তির পর্দা ([[FranchiseService]]): তালিকা, নতুন চুক্তি, চুক্তির পাতা (তথ্যপত্র, সই, শেষ, রয়্যালটি)।
 */
final class AgreementController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu, private readonly FranchiseService $franchise, private readonly SettlementEngine $settlement) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:beauty.franchise.view', only: ['index', 'show']),
            new Middleware('can:beauty.franchise.manage', only: ['create', 'store', 'disclose', 'acknowledge', 'sign', 'end']),
            new Middleware('can:beauty.franchise.royalty', only: ['run', 'approve', 'invoice']),
        ];
    }

    public function index(Request $request): View
    {
        $state = PhoneInput::text($request, 'state', '');
        $q = trim(PhoneInput::text($request, 'q', ''));
        $set = BeautyListFilters::agreements();
        $base = fn () => FranchiseAgreement::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('document_no', 'like', '%'.$q.'%')
                ->orWhereHas('franchisee', fn ($c) => $c->where('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%'))));
        $rows = $base()->with('franchisee');
        $set = $set->plus(Standard::facets($base(), by: 'created_by'));
        $set->apply($rows, $request);
        $sort = BeautyLists::sort($rows, $request, [
            'recent' => fn ($w) => $w->orderByDesc('id'),
            'oldest' => fn ($w) => $w->orderBy('id'),
            'number' => fn ($w) => $w->orderBy('document_no'),
        ]);
        $grand = $this->grandTotals($rows, ['initial_fee' => 't.initial_fee']);

        return view('beauty::franchise.index', ['menu' => $this->menu->forUser($request->user()), 'state' => $state, 'q' => $q, 'grand' => $grand, 'sort' => $sort,
            'filters' => Panel::of($set, $base, $request),
            'rows' => $rows->paginate(PerPage::of())->withQueryString()]);
    }

    public function create(Request $request): View
    {
        return view('beauty::franchise.create', ['menu' => $this->menu->forUser($request->user()), 'companies' => $this->companies(),
            'parents' => FranchiseAgreement::query()->where('type', 'master')->whereIn('state', ['signed', 'active'])->pluck('document_no', 'id')->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $money = ['nullable', 'regex:/^\d{1,14}(\.\d{1,4})?$/'];
        $pct = ['nullable', 'regex:/^\d{1,3}(\.\d{1,4})?$/'];
        $data = $request->validate([
            'franchisee_company_id' => ['required', 'integer', Rule::in(array_keys($this->companies()))],
            'type' => ['required', Rule::in(FranchiseAgreement::TYPES)],
            'parent_agreement_id' => ['nullable', 'integer', Rule::exists('bw_franchise_agreements', 'id')->where('company_id', CompanyContext::id())->where('type', 'master')],
            'areas' => ['nullable', 'string', 'max:500'],
            'exclusive' => ['nullable', 'boolean'],
            'opening' => ['nullable', 'string', 'max:500'],
            'initial_fee' => $money,
            'royalty_mode' => ['required', Rule::in(FranchiseAgreement::ROYALTY_MODES)],
            'royalty_percent' => $pct, 'royalty_fixed' => $money, 'royalty_minimum' => $money,
            'royalty_tiers' => ['nullable', 'string', 'max:500'],
            'redemption_percent' => $pct,
            'abroad' => ['nullable', 'boolean'],
            'marketing_percent' => $pct, 'master_share_percent' => $pct, 'management_fee_percent' => $pct, 'profit_share_percent' => $pct,
            'price_mode' => ['required', Rule::in(['suggested', 'max'])],
            'data_sharing' => ['required', Rule::in(['none', 'brand_profile'])],
            'exit_data' => ['required', Rule::in(['franchisee', 'franchisor'])],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on'],
            'renewal_terms' => ['nullable', 'string', 'max:300'],
        ]);
        $tiers = [];
        foreach (preg_split('/[\r\n]+/', (string) ($data['royalty_tiers'] ?? '')) ?: [] as $line) {
            if (preg_match('/^\s*(\d{1,14}(?:\.\d{1,4})?)\s*[:=]\s*(\d{1,3}(?:\.\d{1,4})?)\s*$/', $line, $m) === 1) {
                $tiers[] = ['from' => $m[1], 'percent' => $m[2]];
            }
        }
        $opening = [];
        foreach (preg_split('/[\r\n]+/', (string) ($data['opening'] ?? '')) ?: [] as $line) {
            if (preg_match('/^\s*(\d{4}-\d{2}-\d{2})\s*[:=]\s*(\d{1,4})\s*$/', $line, $m) === 1) {
                $opening[] = ['by' => $m[1], 'count' => (int) $m[2]];
            }
        }
        $areas = array_values(array_filter(array_map('trim', explode(',', (string) ($data['areas'] ?? '')))));
        $no = 'FRA-'.now()->format('Y').'-'.str_pad((string) (FranchiseAgreement::query()->count() + 1), 4, '0', STR_PAD_LEFT);
        $agreement = FranchiseAgreement::query()->create([
            'franchisee_company_id' => (int) $data['franchisee_company_id'], 'type' => $data['type'],
            'parent_agreement_id' => $data['type'] === 'master' ? null : ($data['parent_agreement_id'] ?? null),
            'document_no' => $no, 'territory' => ['areas' => $areas], 'exclusive' => (bool) ($data['exclusive'] ?? false), 'opening_schedule' => $opening,
            'initial_fee' => (string) ($data['initial_fee'] ?? '0') ?: '0',
            'royalty' => array_filter(['mode' => $data['royalty_mode'], 'percent' => $data['royalty_percent'] ?? null, 'fixed' => $data['royalty_fixed'] ?? null,
                'minimum' => $data['royalty_minimum'] ?? null, 'tiers' => $tiers ?: null, 'redemption_percent' => $data['redemption_percent'] ?? null,
                'abroad' => (bool) ($data['abroad'] ?? false) ?: null], fn ($v) => $v !== null && $v !== ''),
            'marketing_percent' => (string) ($data['marketing_percent'] ?? '0') ?: '0',
            'master_share_percent' => $data['master_share_percent'] ?? null, 'management_fee_percent' => $data['management_fee_percent'] ?? null,
            'profit_share_percent' => $data['profit_share_percent'] ?? null, 'price_mode' => $data['price_mode'], 'data_sharing' => $data['data_sharing'],
            'exit_data' => $data['exit_data'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null,
            'renewal_terms' => $data['renewal_terms'] ?? null, 'state' => 'draft', 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('beauty.franchise.show', ['agreement' => $agreement->id])->with('saved', __('beauty::franchise.saved'));
    }

    public function show(Request $request, FranchiseAgreement $agreement): View
    {
        $agreement->load(['franchisee', 'parent', 'disclosures']);
        // ⓘ পাতার তারিখের পরিসর — রয়্যালটির মাস আর পরিদর্শনের দিন একই পরিসরে ([[BeautyListFilters::agreementPage()]])
        [$from, $to] = BeautyLists::range($request);
        $runs = $agreement->runs()->when($from, fn ($q) => $q->where('period', '>=', substr($from, 0, 7)))->when($to, fn ($q) => $q->where('period', '<=', substr($to, 0, 7)))->get();

        return view('beauty::franchise.show', ['menu' => $this->menu->forUser($request->user()), 'agreement' => $agreement,
            'behind' => $this->franchise->openingBehind($agreement), 'clashes' => $this->franchise->territoryClashes($agreement),
            'lastMonth' => Carbon::today()->subMonthNoOverflow()->format('Y-m'), 'runs' => $runs,
            'filters' => BeautyListFilters::agreementPage($request),
            'inspections' => Inspection::query()->where('agreement_id', $agreement->id)->with(['checklist', 'branch'])
                ->when($from, fn ($q) => $q->where('inspected_at', '>=', $from))->when($to, fn ($q) => $q->where('inspected_at', '<', Carbon::parse($to)->addDay()->toDateString()))
                ->orderByDesc('inspected_at')->limit(20)->get()]);
    }

    public function disclose(Request $request, FranchiseAgreement $agreement): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'string', 'max:40'], 'given_on' => ['required', 'date']]);
        $this->franchise->disclose($agreement, $data['version'], Carbon::parse($data['given_on']), null, $request->user()?->id);

        return $this->back($agreement, 'disclosed');
    }

    public function acknowledge(Request $request, FranchiseAgreement $agreement, FranchiseDisclosure $disclosure): RedirectResponse
    {
        abort_unless((int) $disclosure->agreement_id === (int) $agreement->id, 404);
        $data = $request->validate(['acknowledged_on' => ['required', 'date']]);
        $this->franchise->acknowledge($disclosure, Carbon::parse($data['acknowledged_on']));

        return $this->back($agreement, 'acknowledged');
    }

    public function sign(Request $request, FranchiseAgreement $agreement): RedirectResponse
    {
        $data = $request->validate(['signed_on' => ['required', 'date']]);
        $this->franchise->sign($agreement, Carbon::parse($data['signed_on']));

        return $this->back($agreement, 'signed');
    }

    public function end(Request $request, FranchiseAgreement $agreement): RedirectResponse
    {
        $data = $request->validate(['end_kind' => ['required', Rule::in(['ended', 'terminated'])], 'end_reason' => ['required', 'string', 'max:200'], 'end_on' => ['required', 'date']]);
        $this->franchise->end($agreement, $data['end_kind'] === 'terminated', $data['end_reason'], Carbon::parse($data['end_on']));

        return $this->back($agreement, 'ended');
    }

    public function run(Request $request, FranchiseAgreement $agreement): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'string', 'size:7']]);
        $this->engine(fn () => $this->settlement->royaltyRun((int) $agreement->id, $data['period'], $request->user()?->id));

        return $this->back($agreement, 'run_done');
    }

    public function approve(Request $request, FranchiseAgreement $agreement, RoyaltyRun $run): RedirectResponse
    {
        abort_unless((int) $run->agreement_id === (int) $agreement->id, 404);
        $this->engine(fn () => $this->settlement->approveRun((int) $run->id, $request->user()?->id));

        return $this->back($agreement, 'run_approved');
    }

    /** অনুমোদিত মাসের রয়্যালটি দুই কোম্পানির খাতায় চালান ([[SettlementEngine::invoiceRun()]]) */
    public function invoice(Request $request, FranchiseAgreement $agreement, RoyaltyRun $run): RedirectResponse
    {
        abort_unless((int) $run->agreement_id === (int) $agreement->id, 404);
        $this->engine(fn () => $this->settlement->invoiceRun((int) $run->id, $request->user()?->id));

        return $this->back($agreement, 'run_invoiced');
    }

    /** নিষ্পত্তি ইঞ্জিনের "না" — কারণের কোড বিউটির ভাষায় */
    private function engine(callable $call): mixed
    {
        try {
            return $call();
        } catch (SettlementRefused $e) {
            throw ValidationException::withMessages(['period' => __('beauty::franchise.v.'.$e->reason, $e->params)]);
        }
    }

    private function back(FranchiseAgreement $agreement, string $message): RedirectResponse
    {
        return redirect()->route('beauty.franchise.show', ['agreement' => $agreement->id])->with('saved', __('beauty::franchise.m.'.$message));
    }

    /** @return array<int, string> ফ্র্যাঞ্চাইজি হতে পারে এমন অন্য চালু কোম্পানি */
    private function companies(): array
    {
        return Company::query()->where('is_active', true)->whereKeyNot(CompanyContext::id())->orderBy('name_en')
            ->get()->mapWithKeys(fn ($c) => [(int) $c->id => (string) ($c->name_bn ?: $c->name_en)])->all();
    }
}
