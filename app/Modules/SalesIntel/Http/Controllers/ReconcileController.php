<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Modules\SalesIntel\Models\BankLine;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Services\BankMatching;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * জমা ব্যাংকের সাথে মেলানো — নমুনা v4-এর পর্দা ১৬ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)। নিয়ম [[BankMatching]]-এ।
 *
 * ট্যাব: বিবরণীর প্রতিটা ব্যাংক (তারিখের ঘরসহ)। বাঁয়ে সময়ের ভেতরের দাবি, ডানে সেই ব্যাংকের সারি; নিচে দাবি মোট · পাকা · প্রস্তাব ·
 * এখনো মেলেনি, আর "সব প্রস্তাব পাকা করুন"। দেখা `sales_intel.view`; আনা আর পাকা `sales_intel.collection.match` (Finance)।
 */
final class ReconcileController implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly BankMatching $matching,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales_intel.view', only: ['index']),
            new Middleware('can:sales_intel.collection.match', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        [$from, $to] = $this->period($request);
        $banks = BankLine::query()->distinct()->orderBy('bank_name')->pluck('bank_name')->all();
        $bank = in_array($request->query('bank'), $banks, true) ? (string) $request->query('bank') : ($banks[0] ?? null);

        $lines = BankLine::query()->where('bank_name', $bank ?? '')->whereBetween('txn_date', [$from->toDateString(), $to->toDateString()])
            ->with('entry.distributor')->orderBy('txn_date')->orderBy('id');
        // ⓘ দাবি: সময়ের ভেতরের সব আদায় (বাতিল আর খসড়া নয়) — পাকা হয়েছে এমনগুলোর কেবল এই ব্যাংকের সারিতে মেলাগুলো
        $claims = Entry::query()->where('kind', 'collection')->whereIn('status', ['submitted', 'approved'])
            ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])
            ->where(fn ($w) => $w->whereIn('match_status', ['claimed', 'unmatched'])
                ->orWhereIn('id', BankLine::query()->where('bank_name', $bank ?? '')->whereNotNull('entry_id')->select('entry_id')))
            ->with('distributor')->orderBy('entry_date')->orderBy('id');

        $allLines = (clone $lines)->get();
        $allClaims = (clone $claims)->get();
        $openClaims = $allClaims->filter(fn (Entry $e) => in_array($e->getAttribute('match_status'), ['claimed', 'unmatched'], true));
        $proposals = $this->matching->proposals($allLines, $openClaims);
        $proposedEntries = array_flip($proposals);
        $lineNo = $allLines->values()->mapWithKeys(fn (BankLine $l, int $i) => [$l->id => $i + 1])->all();

        $sum = fn ($c) => Money::sumOf($c, fn (Entry $e) => (string) $e->net_amount);
        $matched = $allClaims->filter(fn (Entry $e) => $e->getAttribute('match_status') === 'matched');
        $proposed = $allClaims->filter(fn (Entry $e) => isset($proposedEntries[$e->id]));
        $totals = ['all' => $sum($allClaims), 'matched' => $sum($matched), 'proposed' => $sum($proposed)];
        $totals['open'] = bcsub(bcsub($totals['all'], $totals['matched'], Money::SCALE), $totals['proposed'], Money::SCALE);

        return view('sales_intel::reconcile.index', [
            'menu' => $this->menu->forUser($request->user()),
            'banks' => $banks,
            'bank' => $bank,
            'from' => $from,
            'to' => $to,
            'claims' => $claims->paginate(PerPage::of(), ['*'], 'claims')->withQueryString(),
            'lines' => $lines->paginate(PerPage::of(), ['*'], 'lines')->withQueryString(),
            'proposals' => $proposals,
            'proposedEntries' => $proposedEntries,
            'lineNo' => $lineNo,
            'openClaims' => $openClaims,
            'totals' => $totals,
            // ⓘ বিবরণীর সব সারির (সব পাতা) জমার যোগ — টেবিলের সর্বমোট
            'lineTotal' => Money::sumOf($allLines, fn (BankLine $l) => (string) $l->amount),
            'canMatch' => (bool) $request->user()?->can('sales_intel.collection.match'),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate(['bank_name' => ['required', 'string', 'max:120'], 'file' => ['required', 'file', 'mimes:csv,txt', 'max:4096']]);
        $rows = array_map('str_getcsv', file((string) $request->file('file')?->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);

        $done = $this->matching->import((string) $data['bank_name'], array_values($rows), $request->user());

        return redirect()->route('sales_intel.reconcile.index', ['bank' => trim((string) $data['bank_name'])])
            ->with('saved', __('sales_intel::reconcile.imported', $done));
    }

    public function confirm(Request $request, BankLine $line): RedirectResponse
    {
        $data = $request->validate(['entry_id' => ['required', 'integer']]);
        $this->matching->confirm($line, Entry::query()->where('kind', 'collection')->findOrFail((int) $data['entry_id']), $request->user());

        return back()->with('saved', __('sales_intel::reconcile.confirmed'));
    }

    /** ⓘ পাতায় যা প্রস্তাব দেখানো হয়েছিল, ঠিক সেগুলো — আবার হিসাব করে (মাঝে কিছু বদলালে নতুন প্রস্তাবই) */
    public function confirmAll(Request $request): RedirectResponse
    {
        $data = $request->validate(['bank' => ['required', 'string', 'max:120'], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d']]);
        $lines = BankLine::query()->where('bank_name', $data['bank'])->whereBetween('txn_date', [$data['from'], $data['to']])->get();
        $claims = Entry::query()->where('kind', 'collection')->whereIn('status', ['submitted', 'approved'])->whereIn('match_status', ['claimed', 'unmatched'])
            ->whereBetween('entry_date', [$data['from'], $data['to']])->get();

        $count = $this->matching->confirmAll($this->matching->proposals($lines, $claims), $request->user());

        return back()->with('saved', __('sales_intel::reconcile.confirmed_all', ['count' => $count]));
    }

    public function ours(Request $request, BankLine $line): RedirectResponse
    {
        $data = $request->validate(['ours' => ['required', 'boolean']]);
        $this->matching->setOurs($line, (bool) $data['ours'], $request->user());

        return back()->with('saved', __('sales_intel::reconcile.'.($data['ours'] ? 'reopened' : 'not_ours_saved')));
    }

    /** @return array{0: Carbon, 1: Carbon} ⓘ ডিফল্ট এ মাসের ১ তারিখ থেকে আজ */
    private function period(Request $request): array
    {
        $read = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? Carbon::parse((string) $request->query($key)) : null;
        $from = $read('from') ?? now()->startOfMonth();
        $to = $read('to') ?? now()->startOfDay();

        return $from->gt($to) ? [$to, $from] : [$from->startOfDay(), $to->startOfDay()];
    }
}
