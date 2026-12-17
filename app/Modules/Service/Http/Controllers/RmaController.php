<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\RmaCase;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\RmaDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ S4 — ব্র্যান্ডে পাঠানো (RMA), ওয়ারেন্টির দাবি, যন্ত্রাংশের চাহিদা (পরিকল্পনার অংশ ৬ আর ৭)।
 * ⓘ সব কাজ [[RmaDesk]]-এ, যা মজুদের [[RmaService]] দিয়ে চলে।
 */
class RmaController extends Controller implements HasMiddleware
{
    use \App\Core\Concerns\GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index', 'claims', 'parts']),
            new Middleware('can:rma,job', only: ['send', 'receive', 'claim']),
            new Middleware('can:service.job.assign', only: ['askDone']),
        ];
    }

    public function index(Request $request): View
    {
        $jobs = JobCard::query()->with('rma')->whereNotNull('rma_case_id')
            ->when(! $request->boolean('all'), fn ($q) => $q->where('status', JobCard::SENT_TO_BRAND))
            ->orderByRaw('expected_back_on is null')->orderBy('expected_back_on')->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('service::rma.index', ['menu' => $this->menu->forUser($request->user()), 'jobs' => $jobs]);
    }

    public function claims(Request $request): View
    {
        $state = (string) $request->query('state', 'open');
        $jobs = JobCard::query()->whereIn('intake_kind', [JobCard::OWN_REPAIR, JobCard::OWN_RMA])
            ->when(in_array($state, JobCard::CLAIM_STATES, true), fn ($q) => $q->where('claim_state', $state))
            ->orderByDesc('id');
        $grand = $this->grandTotals($jobs, ['claim_amount' => 't.claim_amount']);
        $jobs = $jobs->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('service::rma.claims', ['menu' => $this->menu->forUser($request->user()), 'jobs' => $jobs, 'state' => $state, 'grand' => $grand]);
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
        })->sortByDesc('short')->values();

        // ⭐ ফাঁক ১৮ — টেকনিশিয়ানের চাওয়া, এখনো দেওয়া হয়নি (দেখা যায় এমন কাজেরই — শাখার দেয়াল কাজের)
        $asks = \App\Modules\Service\Models\JobEvent::query()->with(['job', 'user'])
            ->whereNotNull('part_ask')->whereNull('part_done_at')
            ->whereIn('job_card_id', JobCard::query()->select('id'))
            ->orderBy('happened_at')->limit(200)->get();

        return view('service::rma.parts', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'asks' => $asks]);
    }

    /** ⭐ ফাঁক ১৮ — চাওয়া যন্ত্রাংশ দেওয়া হলো: চিহ্ন, আর যিনি চেয়েছিলেন তাঁকে খবর */
    public function askDone(Request $request, \App\Modules\Service\Models\JobEvent $event, \App\Core\Services\NotificationService $notify): RedirectResponse
    {
        abort_if($event->part_ask === null || $event->part_done_at !== null, 404);
        $job = JobCard::query()->findOrFail($event->job_card_id); // ⓘ শাখার দেয়াল কাজের — দেখা না গেলে 404
        $event->forceFill(['part_done_at' => now(), 'part_done_by' => $request->user()->id])->save();

        $asker = $event->user_id === null ? null : \App\Models\User::query()->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))->where('is_active', true)->find($event->user_id);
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
            'claim_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'claim_state' => ['required', Rule::in(JobCard::CLAIM_STATES)],
            'claim_note' => ['nullable', 'string', 'max:300'],
        ]);
        $desk->claim($job, isset($data['claim_amount']) ? (string) $data['claim_amount'] : null, $data['claim_state'], $data['claim_note'] ?? null);

        return redirect()->route('service.job.show', ['job' => $job->id])->with('saved', __('service::message.claim_saved'));
    }
}
