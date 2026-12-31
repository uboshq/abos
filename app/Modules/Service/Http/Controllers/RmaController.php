<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Inventory\Models\RmaCase;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\CostBooking;
use App\Modules\Service\Services\RmaDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ S4 — ব্র্যান্ডে পাঠানো (RMA), ওয়ারেন্টির দাবি, যন্ত্রাংশের চাহিদা (পরিকল্পনার অংশ ৬ আর ৭)।
 * ⓘ সব কাজ [[RmaDesk]]-এ, যা মজুদের [[RmaService]] দিয়ে চলে।
 */
class RmaController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index', 'claims', 'parts']),
            new Middleware('can:rma,job', only: ['send', 'receive', 'claim']),
            new Middleware('can:service.job.assign', only: ['askDone']),
            new Middleware('can:accounts.voucher.create', only: ['book']), // ⭐ ফাঁক ২০১
        ];
    }

    public function index(Request $request): View
    {
        $jobs = JobCard::query()->with('rma')->whereNotNull('rma_case_id')
            ->when(! $request->boolean('all'), fn ($q) => $q->where('status', JobCard::SENT_TO_BRAND))
            ->orderByRaw('expected_back_on is null')->orderBy('expected_back_on')->tap(fn ($w) => ListDates::narrow($w, $request))
            ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'service::field.state_is.']], branch: 'branch_id', of: ['customer_id', 'technician_id'], by: 'created_by'))->paginate(PerPage::of())->withQueryString();

        return view('service::rma.index', ['menu' => $this->menu->forUser($request->user()), 'jobs' => $jobs]);
    }

    public function claims(Request $request): View
    {
        // ⓘ ঠিকানায় না থাকলে "খোলা"; ছাঁকনির "—" (`?state=`) মানে যেকোনো অবস্থা — খালিটা default দিয়ে ঢাকা নয় (input-shape পুনঃপাঠ, ২৪ ডিসেম্বর ২০২৬)
        $state = $request->query->has('state') ? PhoneInput::text($request, 'state') : 'open';
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereIn('intake_kind', [JobCard::OWN_REPAIR, JobCard::OWN_RMA])
            ->when(in_array($state, JobCard::CLAIM_STATES, true), fn ($q) => $q->where('claim_state', $state))
            ->with('claimVoucher.lines')->orderByDesc('id')
            ->tap(Standard::on(dates: 'created_at', branch: 'branch_id', of: ['customer_id', 'technician_id'], by: 'created_by'));
        $grand = $this->grandTotals($jobs, ['claim_amount' => 't.claim_amount']);
        $jobs = $jobs->paginate(PerPage::of())->withQueryString();

        return view('service::rma.claims', ['menu' => $this->menu->forUser($request->user()), 'jobs' => $jobs, 'state' => $state, 'grand' => $grand,
            'recon' => self::reconcile(), 'books' => self::booksMatch(),
            'moneyAccounts' => $request->user()->can('accounts.voucher.create') ? Account::query()->whereIn('money_kind', Account::MONEY_KINDS)
                ->where('is_group', false)->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name()])->all() : []]);
    }

    /**
     * ⭐ ফাঁক ২০১ — দাবিতে "এল" টাকা খাতার সাথে মেলানো: পাকা রসিদে, খসড়ায়, আর কোনো রসিদ নেই (বা বাতিল) — শেষেরটা খাতায় তোলার বাকি।
     *
     * ⓘ abos-64 — রসিদের অঙ্ক "এল"-এর সাথে না মিললে আলাদা ঘরে (খসড়ার অঙ্ক ভাউচারের পর্দায় বদলানো যায়)
     *
     * @return array{posted: string, draft: string, unbooked: string, unbooked_jobs: int, mismatch: string, mismatch_jobs: int}
     */
    public static function booksMatch(): array
    {
        $rows = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereNotNull('claim_state')->where('claim_state', '!=', 'rejected')
            ->where('claim_received', '>', 0)->with('claimVoucher.lines')->get(['id', 'claim_received', 'claim_voucher_id']);
        $out = ['posted' => '0', 'draft' => '0', 'unbooked' => '0', 'unbooked_jobs' => 0, 'mismatch' => '0', 'mismatch_jobs' => 0];
        foreach ($rows as $j) {
            $k = CostBooking::state($j->claimVoucher, (string) $j->claim_received);
            $out[$k] = bcadd($out[$k], (string) $j->claim_received, 4);
            $out['unbooked_jobs'] += $k === 'unbooked' ? 1 : 0;
            $out['mismatch_jobs'] += $k === 'mismatch' ? 1 : 0;
        }

        return $out;
    }

    /** ⭐ ফাঁক ২০১ — খাতায় তোলার বাকি দাবির রসিদের খসড়া (একবারে ৫০টা পর্যন্ত, প্রতিটা কাজের আলাদা রসিদ) */
    public function book(Request $request, RmaDesk $desk): RedirectResponse
    {
        $data = $request->validate(['money_account_id' => ['required', 'integer']]);
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereNotNull('claim_state')->where('claim_state', '!=', 'rejected')
            ->where('claim_received', '>', 0)->with('claimVoucher')->orderBy('id')->limit(500)->get()
            ->filter(fn (JobCard $j) => $j->claimVoucher === null || $j->claimVoucher->isCancelled())->take(50);
        // ⓘ খাতটাই ভুল হলে সবগুলোতে একই — আগেই থামা
        if (! Account::query()->whereKey((int) $data['money_account_id'])->whereIn('money_kind', Account::MONEY_KINDS)
            ->where('is_group', false)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['money_account_id' => __('service::validation.claim_book_account')]);
        }
        // ⓘ abos-64 — প্রতিটা আলাদা লেনদেনে; কোনোটা আটকালে আগেরগুলো খসড়া থাকে — কয়টা হলো আর কোনটা আটকাল দুটোই দেখানো
        $n = 0;
        $skipped = [];
        foreach ($jobs as $job) {
            try {
                $desk->book($job, (int) $data['money_account_id']);
                $n++;
            } catch (\Throwable $e) {
                report($e);
                $skipped[] = $job->document_no;
            }
        }

        $back = redirect()->route('service.claim.index')->with('saved', __('service::message.claim_booked', ['n' => $n]));

        return $skipped === [] ? $back : $back->withErrors(['money_account_id' => __('service::validation.claim_book_skipped', ['list' => implode(', ', array_slice($skipped, 0, 10))])]);
    }

    /**
     * ⭐ ফাঁক ৯৬ — দাবির টাকা মেলানো: মোট দাবি, এল, বাকি (খোলা দাবির), বাতিল; বাকির বয়স (০–৩০/৩১–৬০/৬১–৯০/৯০+ দিন)
     *   আর ব্র্যান্ড ধরে বাকি। ⓘ দেখার শাখার দেয়াল কাজের নিজের।
     *
     *   ⓘ দাবি = এল + বাকি + মাফ + বাতিল (abos-64): "পাওয়া গেছে" দাবিতে যা আসেনি তা "মাফ"।
     *
     * @return array{claimed: string, received: string, outstanding: string, waived: string, rejected: string, ages: array<string, string>, brands: Collection<int, array{brand: string, outstanding: string, jobs: int}>}
     */
    public static function reconcile(): array
    {
        // ⓘ হেডারের শাখা মানে (abos-64)
        $rows = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereNotNull('claim_state')->whereNotNull('claim_amount')
            ->get(['id', 'brand', 'claim_amount', 'claim_received', 'claim_state', 'claim_opened_on', 'received_at']);
        $sum = fn ($c, string $f) => (string) $c->reduce(fn (string $s, JobCard $j) => bcadd($s, (string) ($j->{$f} ?? '0'), 4), '0');
        $due = fn (JobCard $j): string => bcsub((string) $j->claim_amount, (string) ($j->claim_received ?? '0'), 4);
        $open = $rows->where('claim_state', 'open')->filter(fn (JobCard $j) => bccomp($due($j), '0', 4) > 0);
        $ages = ['0_30' => '0', '31_60' => '0', '61_90' => '0', '90_plus' => '0'];
        foreach ($open as $j) {
            $days = (int) ($j->claim_opened_on ?? $j->received_at ?? now())->diffInDays(now());
            $bucket = $days <= 30 ? '0_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : '90_plus'));
            $ages[$bucket] = bcadd($ages[$bucket], $due($j), 4);
        }

        return [
            'claimed' => $sum($rows, 'claim_amount'),
            'received' => $sum($rows->where('claim_state', '!=', 'rejected'), 'claim_received'),
            'waived' => (string) $rows->where('claim_state', 'settled')->reduce(fn (string $s, JobCard $j) => bcadd($s, $due($j), 4), '0'),
            'outstanding' => (string) $open->reduce(fn (string $s, JobCard $j) => bcadd($s, $due($j), 4), '0'),
            'rejected' => $sum($rows->where('claim_state', 'rejected'), 'claim_amount'),
            'ages' => $ages,
            'brands' => $open->groupBy(fn (JobCard $j) => trim((string) $j->brand) ?: '—')
                ->map(fn ($g, string $b) => ['brand' => $b, 'jobs' => $g->count(), 'outstanding' => (string) $g->reduce(fn (string $s, JobCard $j) => bcadd($s, $due($j), 4), '0')])
                ->sort(fn (array $a, array $b) => bccomp((string) $b['outstanding'], (string) $a['outstanding'], 4))->values(),
        ];
    }

    /** ⓘ খোলা কাজে কোন যন্ত্রাংশ লাগবে, আর মজুদে কত আছে — না থাকলে ক্রয়ের চাহিদাপত্রে (ক্রয় মডিউল) */
    public function parts(Request $request, StockService $stock): View
    {
        $lines = QuoteLine::query()->with(['product'])
            ->where('kind', QuoteLine::PART)->whereNotNull('product_id')
            ->whereIn('job_card_id', JobCard::query()->whereIn('status', [JobCard::AWAITING_CONSENT, JobCard::AWAITING_PARTS, JobCard::IN_REPAIR])->select('id'))
            ->get();

        $rows = $lines->groupBy('product_id')->map(function ($group) use ($stock) {
            $product = $group->first()->product;
            $need = (string) $group->reduce(fn ($c, $l) => bcadd((string) $c, (string) $l->qty, 4), '0');
            $have = $product === null ? '0' : $stock->availableQty($product);

            return ['product' => $product, 'need' => $need, 'have' => $have, 'short' => bccomp($need, $have, 4) > 0,
                'jobs' => $group->pluck('job_card_id')->unique()->count()];
        })->sortByDesc('short')->when($request->boolean('short'), fn ($all) => $all->where('short', true))->values();
        Standard::offer(Facets::flag('short', (string) __('service::field.parts_short_only')));

        // ⭐ ফাঁক ১৮ — টেকনিশিয়ানের চাওয়া, এখনো দেওয়া হয়নি (দেখা যায় এমন কাজেরই — শাখার দেয়াল কাজের)
        $asks = JobEvent::query()->with(['job', 'user'])
            ->whereNotNull('part_ask')->whereNull('part_done_at')
            ->whereIn('job_card_id', JobCard::query()->select('id'))
            ->tap(Standard::on(dates: 'happened_at'))
            ->orderBy('happened_at')->limit(200)->get();

        return view('service::rma.parts', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'asks' => $asks]);
    }

    /** ⭐ ফাঁক ১৮ — চাওয়া যন্ত্রাংশ দেওয়া হলো: চিহ্ন, আর যিনি চেয়েছিলেন তাঁকে খবর */
    public function askDone(Request $request, JobEvent $event, NotificationService $notify): RedirectResponse
    {
        abort_if($event->part_ask === null || $event->part_done_at !== null, 404);
        $job = JobCard::query()->findOrFail($event->job_card_id); // ⓘ শাখার দেয়াল কাজের — দেখা না গেলে 404
        $event->forceFill(['part_done_at' => now(), 'part_done_by' => $request->user()->id])->save();

        $asker = $event->user_id === null ? null : User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)->find($event->user_id);
        if ($asker !== null && $asker->id !== $request->user()->id) {
            $notify->send($asker, 'service.part_given', __('service::message.part_given', ['part' => $event->part_ask, 'no' => $job->document_no]), null,
                route('service.my.index'), priority: 'normal', key: 'svc-part-given:'.$event->id, about: $job);
        }

        return redirect()->route('service.parts.index')->with('saved', __('service::message.part_given_saved'));
    }

    public function send(Request $request, JobCard $job, RmaDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::in(Warehouse::query()->pluck('id')->all())],
            'sent_to_kind' => ['required', Rule::in(RmaCase::SENT_TO)],
            'sent_to_name' => ['required', 'string', 'max:200'],
            'courier' => ['nullable', 'string', 'max:80'],
            'tracking_no' => ['nullable', 'string', 'max:80'],
            'expected_back_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $desk->send($job, $data);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.rma_saved'));
    }

    public function receive(Request $request, JobCard $job, RmaDesk $desk): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300'], 'replacement' => ['nullable', 'string', 'max:60']]);
        $desk->receive($job, $data['note'] ?? null, $data['replacement'] ?? null);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.rma_saved'));
    }

    public function claim(Request $request, JobCard $job, RmaDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'claim_amount' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,4})?$/'], // ⓘ "1e3" নয় (abos-64)
            'claim_state' => ['required', Rule::in(JobCard::CLAIM_STATES)],
            'claim_note' => ['nullable', 'string', 'max:300'],
            'claim_received' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,4})?$/'], // ⭐ ফাঁক ৯৬
        ]);
        $desk->claim($job, isset($data['claim_amount']) ? (string) $data['claim_amount'] : null, $data['claim_state'], $data['claim_note'] ?? null,
            isset($data['claim_received']) ? (string) $data['claim_received'] : null);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.claim_saved'));
    }
}
