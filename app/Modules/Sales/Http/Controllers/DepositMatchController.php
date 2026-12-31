<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintableDocument;
use App\Core\Engines\Print\PrintEngine;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\DateFormat;
use App\Core\Support\Money;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\BankStatementLine;
use App\Modules\Sales\Models\DepositClaim;
use App\Modules\Sales\Services\DepositMatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ জমা মেলানো — অফিসের দিক (জমার খবর ধাপ গ; মালিক, ১৬ নভেম্বর ২০২৬: "শেষ কথা ব্যাংক স্টেটমেন্ট")।
 *
 * ⓘ এক পাতায় চার ভাগ, NEXUS নমুনার অফিসের ধারা: উপরে স্টেটমেন্ট তোলা (ফাইল বা হাতে এক সারি) → নিজে থেকে মেলানোর প্রস্তাব
 * (এক চাপে মেলান) → ব্যাংকে মিলেছে, "অনুমোদন দিন" বাকি → দুই দিকের না-মেলা: খবর আর ব্যাংকের সারি, হাতে মেলানো।
 * ⓘ "অনুমোদন দিন" আগের গ্রহণের দরজাতেই যায় (`sales.claim.accept`) — খাতায় তোলার পথ একটাই।
 */
class DepositMatchController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly DepositMatchService $matches,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.claim.match', only: ['index', 'load', 'line', 'match', 'matchLine', 'unmatch']),
            new Middleware('can:sales.claim.view', only: ['receipt']),
        ];
    }

    public function index(Request $request): View
    {
        /*
         * ⭐ দলের প্রস্তাব — এক ব্যাংক-সারি, কয়েকটা খবর (মালিক, ২১ নভেম্বর ২০২৬)। ⓘ কেবল দেখা শাখার (বা শাখাহীন) সারি; দলে থাকা
         * খবর একার প্রস্তাবে আর নয় — একই খবর দুই জায়গায় দেখালে কোনটা চাপবেন বোঝা যেত না।
         */
        $groups = $this->matches->groupSuggestions();
        if ($groups !== []) {
            $visible = $this->linesInView()->whereKey(array_map(fn (array $g) => (int) $g['line']->id, $groups))->pluck('id')
                ->map(fn ($id) => (int) $id)->all();
            $groups = array_values(array_filter($groups, fn (array $g) => in_array((int) $g['line']->id, $visible, true)));
        }
        $inGroups = collect($groups)->flatMap(fn (array $g) => $g['claims']->pluck('id'))->map(fn ($id) => (int) $id)->all();

        $suggested = array_values(array_filter($this->matches->suggestions(), fn (array $p) => ! in_array((int) $p['claim']->id, $inGroups, true)));
        $suggestedIds = array_map(fn (array $p) => (int) $p['claim']->id, $suggested);

        /* ⭐ ছাঁকনি তিন তালিকাতেই — তারিখ আর গ্রাহক (মালিক, ৩১ ডিসেম্বর ২০২৬: "প্রত্যেকটা তালিকাতে … ফিল্টারের বারটা দাও")।
           ⓘ প্রস্তাবের তালিকা পুরোটাই থাকে — ওটা কাজ, খোঁজার তালিকা নয়। */
        $filters = Columns::set(Standard::facets(DepositClaim::query()->inViewedBranch()->open(), dates: 'claimed_on', of: ['customer_id']));

        $matched = DepositClaim::query()->inViewedBranch()->open()->whereNotNull('statement_line_id')
            ->tap(fn ($q) => $filters->apply($q, $request))
            ->with(['customer.location.parent', 'customer.branch', 'statementLine.bankAccount', 'matcher', 'collection', 'voucher'])
            ->orderBy('claimed_on')->orderBy('id')->limit(200)->get();

        $waiting = $this->matches->waitingClaims()
            ->tap(fn ($q) => $filters->apply($q, $request))
            ->with(['customer.location.parent', 'customer.branch', 'bankAccount'])
            ->orderBy('claimed_on')->orderBy('id')->limit(200)->get();

        $lines = $this->linesInView()->with('bankAccount')->tap(fn ($q) => ListDates::narrow($q, $request, 'trx_date'))->orderBy('trx_date')->orderBy('id')->limit(200)->get();

        return view('sales::claim.match', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::plain($filters, $request),
            'suggested' => $suggested,
            'groups' => $groups,
            // ⓘ ভাগের সারি — এক সারিতে কয়টা খবর (খোলা বা খাতায়); দুই বা বেশি হলে "ভাগের সারি" চিহ্ন আর চার্জের ঘর শূন্য
            'sharedCounts' => DepositClaim::query()->withoutGlobalScopes()->whereNull('deleted_at')
                ->whereIn('statement_line_id', $matched->pluck('statement_line_id')->filter()->unique()->values()->all())
                ->groupBy('statement_line_id')->selectRaw('statement_line_id, COUNT(*) as n')->pluck('n', 'statement_line_id')
                ->map(fn ($n) => (int) $n)->all(),
            'suggestedIds' => $suggestedIds,
            'matched' => $matched,
            'waiting' => $waiting,
            'lines' => $lines,
            'days' => $this->matches->windowDays(),
            'banks' => Account::query()->notAnotherBranchsTill()->active()
                ->whereIn('money_kind', [Account::BANK, Account::MFS])->where('is_group', false)->orderBy('code')->get(),
            'confirmedToday' => DepositClaim::query()->inViewedBranch()->where('status', DepositClaim::ACCEPTED)
                ->where('decided_at', '>=', now()->startOfDay())->count(),
        ]);
    }

    /** ব্যাংকের স্টেটমেন্ট ফাইল — CSV বা XLSX */
    public function load(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ]);

        $result = $this->matches->load(Account::query()->findOrFail((int) $data['account_id']), $request->file('file'));

        return back()
            ->with('status', __('sales::deposit.loaded', ['added' => $result['added'], 'known' => $result['known'], 'bad' => count($result['bad'])]))
            ->withErrors($result['bad'] === [] ? [] : ['file' => implode(' · ', array_slice($result['bad'], 0, 10))]);
    }

    /** হাতে এক সারি — ব্যাংকের অ্যাপে দেখা জমা */
    public function line(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'trx_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $added = $this->matches->addByHand(Account::query()->findOrFail((int) $data['account_id']), $data);

        return back()->with('status', __($added ? 'sales::deposit.line_added' : 'sales::deposit.line_known'));
    }

    public function match(Request $request, DepositClaim $claim): RedirectResponse
    {
        $this->inView($claim);

        $data = $request->validate([
            'line' => ['required', 'integer'],
        ]);

        $line = $this->linesInView(free: false)->whereKey((int) $data['line'])->first();
        abort_if($line === null, 404);

        $this->matches->match($claim, $line);

        return back()->with('status', __('sales::deposit.matched', ['no' => $claim->public_id]));
    }

    /**
     * ⭐ এক ব্যাংক-সারি, কয়েকটা খবর — টিক দেওয়া খবরগুলো একসাথে (মালিক, ২১ নভেম্বর ২০২৬; [[DepositMatchService::matchMany()]])।
     * ⛔ মোট = সারির অঙ্ক, হুবহু (সেবায়); দেখা শাখার বাইরের খবর বা সারি — ৪০৪।
     */
    public function matchLine(Request $request, int $line): RedirectResponse
    {
        $data = $request->validate([
            'claims' => ['required', 'array', 'min:1', 'max:50'],
            'claims.*' => ['integer', 'distinct'],
        ]);

        $row = $this->linesInView(free: false)->whereKey($line)->first();
        abort_if($row === null, 404);

        $ids = array_values(array_unique(array_map('intval', $data['claims'])));
        $claims = DepositClaim::query()->inViewedBranch()->whereKey($ids)->get();
        abort_if($claims->count() !== count($ids), 404);

        $matched = $this->matches->matchMany($row, $claims);

        return back()->with('status', __('sales::deposit.matched_many', ['count' => count($matched)]));
    }

    public function unmatch(Request $request, DepositClaim $claim): RedirectResponse
    {
        $this->inView($claim);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $this->matches->unmatch($claim, $data['reason']);

        return back()->with('status', __('sales::deposit.unmatched'));
    }

    /**
     * ⭐ মানি রিসিট — খাতায় ওঠা জমার (কেন্দ্রীয় ছাপার ইঞ্জিন; ইংরেজি অঙ্ক; "নাম · পয়েন্ট · শাখা"; প্রস্তুতকারী / অনুমোদনকারী)।
     * ⛔ খাতায় না ওঠা খবরের রিসিট নয় — হাতে পেলে দোকানি ভাবতেন টাকা জমা হয়ে গেছে।
     */
    public function receipt(Request $request, DepositClaim $claim, PrintEngine $print): Response
    {
        $this->inView($claim);
        abort_unless($claim->isAccepted() && ($claim->voucher_id !== null || $claim->collection_id !== null), 404);

        $claim->load(['customer.location.parent', 'customer.branch', 'collection.account', 'voucher.lines.account', 'statementLine', 'submitter', 'decider', 'matcher']);
        $paper = $this->paperOf($claim);
        abort_if($paper === null, 404);

        $amount = $paper['amount'];

        $doc = new PrintableDocument(
            title: __('sales::deposit.receipt_title'),
            meta: array_filter([
                'sales::deposit.receipt_no' => $paper['no'],
                'core.print.date' => DateFormat::format($paper['date']),
                'sales::field.customer' => (string) $claim->customer?->nameWithPoint(),
                'sales::field.account' => $paper['account'],
                'sales::portal.reference' => (string) ($claim->reference ?? ''),
                'sales::slip.depositor' => (string) ($claim->depositor ?? ''),
                'sales::deposit.bank_date' => $claim->statementLine === null ? '' : DateFormat::format($claim->statementLine->trx_date),
                'sales::deposit.claim_no' => (string) $claim->public_id,
            ], fn (string $v) => $v !== ''),
            lines: [[
                'name' => (string) __('sales::deposit.receipt_line', ['date' => DateFormat::format($claim->claimed_on)]),
                'qty' => '',
                'unit' => '',
                'rate' => '',
                'amount' => Money::format($amount),
            ]],
            totals: array_filter([
                'sales::field.bank_charge' => bccomp($paper['charge'], '0', 4) > 0 ? Money::format($paper['charge']) : '',
                'core.print.total' => Money::format($amount),
            ], fn (string $v) => $v !== ''),
            signatures: ['core.print.prepared_by', 'core.print.approved_by'],
            narration: $paper['narration'],
        );

        $locale = \App\Core\Support\PaperLanguage::for($claim->customer);
        $pdf = $print->render(
            template: 'print.document',
            data: ['doc' => $doc->withWordsFor($amount, $locale), 'title' => $doc->title.' '.$paper['no']],
            paper: PaperSize::A5,
            locale: $locale,
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$paper['no'].'.pdf"',
        ]);
    }

    /**
     * ⭐ খাতায় তোলার কাগজ — নতুন খবরে রসিদ ভাউচার (RCV-…), ২০ নভেম্বর ২০২৬-এর আগের খবরে তার আদায় (COL-…)।
     * ⓘ অঙ্ক দুই কাগজেই "যা পাঠানো হলো" (ব্যাংকে এসেছে + চার্জ); খাত — টাকা যে খাতে ঢুকল; কাগজটা পাকা না হলে রিসিট নয়।
     *
     * @return array{no: string, date: mixed, account: string, amount: string, charge: string, narration: ?string}|null
     */
    private function paperOf(DepositClaim $claim): ?array
    {
        if ($claim->voucher_id !== null) {
            $voucher = $claim->voucher;

            if ($voucher === null || ! $voucher->isPosted() || $voucher->isCancelled()) {
                return null;
            }

            $money = $voucher->lines->first(fn ($line) => $line->account !== null && $line->account->money_kind !== null
                && bccomp((string) $line->debit, '0', 4) > 0)?->account;

            return [
                'no' => (string) $voucher->document_no,
                'date' => $voucher->trx_date,
                'account' => (string) $money?->name(),
                'amount' => (string) $voucher->amount,
                'charge' => (string) ($voucher->charge_amount ?? '0'),
                'narration' => $voucher->narration,
            ];
        }

        $collection = $claim->collection;

        return $collection === null ? null : [
            'no' => (string) $collection->document_no,
            'date' => $collection->trx_date,
            'account' => (string) $collection->account?->name(),
            'amount' => (string) $collection->amount,
            'charge' => (string) ($collection->bank_charge ?? '0'),
            'narration' => $collection->narration,
        ];
    }

    /** ⛔ দেখা শাখার বাইরের খবর — ৪০৪ (শাখার দেয়াল) */
    private function inView(DepositClaim $claim): void
    {
        abort_unless(DepositClaim::query()->inViewedBranch()->whereKey($claim->getKey())->exists(), 404);
    }

    /**
     * ব্যাংকের সারি — দেখা শাখার, বা শাখাহীন (প্রধান কার্যালয়ের তোলা)।
     *
     * @return \Illuminate\Database\Eloquent\Builder<BankStatementLine>
     */
    private function linesInView(bool $free = true): \Illuminate\Database\Eloquent\Builder
    {
        $branch = ViewedBranch::one();

        return ($free ? $this->matches->freeLines() : BankStatementLine::query())
            ->when($branch !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch)));
    }
}
