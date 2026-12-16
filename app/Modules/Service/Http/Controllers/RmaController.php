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
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index', 'claims', 'parts']),
            new Middleware('can:rma,job', only: ['send', 'receive', 'claim']),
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
            ->orderByDesc('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('service::rma.claims', ['menu' => $this->menu->forUser($request->user()), 'jobs' => $jobs, 'state' => $state]);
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

        return view('service::rma.parts', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows]);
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
