<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Branch;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\CampaignTracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * CRM C5 — প্রচারণার পর্দা: তালিকা, নতুন, খোলা পাতা (জমা, বাতিল, এখনই পাঠানো, A/B-র জয়ী)। নিয়ম সব [[Campaigns]]-এ।
 *
 * ── চাবি দুইটা ──────────────────────────────────────────────────────────
 *   crm.campaign.view    তালিকা আর পাতা দেখা
 *   crm.campaign.manage  নতুন, জমা, বাতিল, পাঠানো, জয়ী বাছা; সেগমেন্ট আর ওয়েব-ফর্মও এই চাবিতে
 *
 * ⛔ অনুমোদন সইয়ে ([[Campaigns::submit()]]) — পর্দায় "অনুমোদন" বোতাম নেই; সই হয় Approval Centre-এ।
 * ⛔ শাখার দেয়াল মডেলে ([[Campaign]]) — অন্য শাখার প্রচারণা সব পথে ৪০৪।
 * ⓘ সময় বলা প্রচারণা নিজে যায় ([[CrmClock]]); "এখনই পাঠান" কেবল অনুমোদিত আর সময় হওয়াটায়।
 */
class CampaignController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Campaigns $campaigns,
        private readonly ApprovalEngine $approvals,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.campaign.view'),
            new Middleware('can:crm.campaign.manage', only: ['create', 'store', 'submit', 'cancel', 'send', 'winner']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), সাজানো, পাতা (CO ২০ ডিসেম্বর ২০২৬, মালিকের অডিট); অবস্থা এখন প্যানেলে
        $base = fn () => Campaign::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim(PhoneInput::text($request, 'q'))).'%';
                $q->where(fn ($w) => $w->where('document_no', 'like', $like)->orWhere('name', 'like', $like));
            });
        $filters = Columns::set([
            Columns::is('status', __('crm::campaign.status_label'), 'status', collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('crm::campaign.status.'.$s)])->all()),
        ]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        $campaigns = ListSort::apply($query, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc'], 'name_az' => ['name', 'asc']])
            ->paginate(PerPage::of())->withQueryString();

        return view('crm::campaign.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $base, $request),
            'campaigns' => $campaigns,
            'q' => $request->query('q'),
        ]);
    }

    public const STATUSES = ['draft', 'waiting', 'approved', 'sending', 'done', 'cancelled'];

    public function create(Request $request): View
    {
        return view('crm::campaign.create', [
            'menu' => $this->menu->forUser($request->user()),
            'segments' => Segment::query()->whereNull('retired_at')->orderBy('name')->pluck('name', 'id'),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])
                : collect(),
            'mailReady' => $this->campaigns->mailReady(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'segment_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:150'],
            'road' => ['required', Rule::in(Campaigns::ROADS)],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'body_b' => ['nullable', 'string', 'max:5000'],
            'ab_share' => ['nullable', 'integer', 'between:5,50'],
            'send_at' => ['nullable', 'date', 'after_or_equal:now'],
            'track' => ['nullable', 'boolean'],
        ]);
        /* ⛔ শাখা বাছা থাকলে সেই শাখারই — অন্য শাখার নামে প্রচারণা নয় */
        $data['branch_id'] = CompanyContext::branchId() ?? (int) $data['branch_id'];

        $campaign = $this->guard('name', fn () => $this->campaigns->draft($companyId, $data, (int) $request->user()->id));

        return redirect()->route('crm.campaign.show', $campaign->id)->with('saved', __('crm::campaign.saved'));
    }

    public function show(Request $request, int $campaign): View
    {
        $record = Campaign::query()->findOrFail($campaign);

        return view('crm::campaign.show', [
            'menu' => $this->menu->forUser($request->user()),
            'campaign' => $record,
            'segment' => Segment::query()->whereKey($record->segment_id)->value('name'),
            'results' => $this->campaigns->results($record),
            'tracking' => $record->road === 'email' && $record->track ? app(CampaignTracking::class)->stats($record) : null,
            'approval' => $this->approvals->latestFor($record, Campaigns::ACTION),
            'canManage' => $request->user()->can('crm.campaign.manage'),
            'due' => $record->send_at === null || $record->send_at->isPast(),
        ]);
    }

    public function submit(Request $request, int $campaign): RedirectResponse
    {
        $record = Campaign::query()->findOrFail($campaign);
        $this->guard('campaign', fn () => $this->campaigns->submit($record, null, (int) $request->user()->id));

        return back()->with('saved', $record->fresh()->status === 'approved' ? __('crm::campaign.approved_now') : __('crm::campaign.sent_for_signature'));
    }

    public function cancel(Request $request, int $campaign): RedirectResponse
    {
        $record = Campaign::query()->findOrFail($campaign);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        /* ⓘ সইয়ের অপেক্ষায় থাকলে আগে অনুরোধটা ফেরানো — কেবল যিনি চেয়েছিলেন তিনিই পারেন (অনুমোদনের নিয়ম) */
        $pending = $this->approvals->latestFor($record, Campaigns::ACTION);
        if ($pending !== null && $pending->status === Approval::PENDING) {
            try {
                $this->approvals->cancel($pending, $request->user());
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['reason' => __('crm::campaign.only_asker_withdraws')]);
            }
        }
        $this->guard('reason', fn () => $this->campaigns->cancel($record, $data['reason']));

        return back()->with('saved', __('crm::campaign.cancelled'));
    }

    public function send(Request $request, int $campaign): RedirectResponse
    {
        $record = Campaign::query()->findOrFail($campaign);
        /* ⓘ মেইল একটা একটা করে, ফাঁক রেখে যায় — অনুরোধের ভেতরে নয়; ঘড়ি পাঁচ মিনিটের মধ্যে ধরে ([[CrmClock]]) */
        if ($record->road === 'email') {
            return back()->with('saved', __('crm::campaign.mail_by_clock'));
        }
        $n = $this->guard('campaign', fn () => $this->campaigns->send($record));

        return back()->with('saved', __('crm::campaign.sent_rows', ['n' => $n]));
    }

    public function winner(Request $request, int $campaign): RedirectResponse
    {
        $record = Campaign::query()->findOrFail($campaign);
        $data = $request->validate(['variant' => ['required', Rule::in(['a', 'b'])]]);
        $this->guard('variant', fn () => $this->campaigns->pickWinner($record, $data['variant']));

        return back()->with('saved', __('crm::campaign.saved'));
    }

    private function guard(string $field, callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException|LogicException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
