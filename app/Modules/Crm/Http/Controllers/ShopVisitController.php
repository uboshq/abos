<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Geo;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Onboarding;
use App\Modules\Crm\Models\Playbook;
use App\Modules\Crm\Models\ShopVisit;
use App\Modules\Crm\Services\Onboardings;
use App\Modules\Crm\Services\ShopVisits;
use App\Modules\Crm\Support\ProposalModules;
use App\Modules\Sales\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ দোকান যাচাই — তালিকা আর টাইল, ফর্ম (ফোনে GPS আর ছবি, কাগজ থেকে তোলা), একই দোকান কি না দেখা, রাখা, আর একটা যাচাই দেখা
 * (মালিক, ২১ ডিসেম্বর ২০২৬; পরিকল্পনা মালিকের-ফাইল/দোকান-যাচাই-CRM-পরিকল্পনা-২১-ডিসেম্বর.md)।
 *
 * ⛔ অনুমতি: `crm.visit.create` ফর্ম আর রাখা; `crm.visit.view_all` সবার যাচাই, নাহলে কেবল নিজের (পরিকল্পনা ৩৮)।
 */
final class ShopVisitController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ShopVisits $visits,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.visit.create', only: ['create', 'store', 'around']),
            new Middleware('can:crm.visit.view_own', only: ['index', 'show', 'photo', 'proposal', 'agree']),
            new Middleware('can:crm.visit.create', only: ['seed', 'edit', 'update']),
        ];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $seesAll = (bool) $user?->can('crm.visit.view_all');
        $base = ShopVisit::query()->with(['surveyor:id,name', 'lead:id,document_no,name,status'])
            ->when(! $seesAll, fn ($q) => $q->where('surveyed_by', $user?->id));

        $surveyors = $seesAll ? User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereIn('id', (clone $base)->distinct()->pluck('surveyed_by'))->orderBy('name')->pluck('name', 'id')->all() : [];
        $l = fn (string $k) => __('crm::shop_visit.'.$k);
        $list = fn () => (clone $base);
        $filters = Columns::set(array_values(array_filter([
            Columns::is('interest', $l('interest'), 'interest', collect(ShopVisit::INTEREST)->mapWithKeys(fn ($k) => [$k => $l('interest_'.$k)])->all()),
            Columns::is('source', $l('source'), 'source', collect(ShopVisit::SOURCES)->mapWithKeys(fn ($k) => [$k => $l('source_'.$k)])->all()),
            $surveyors === [] ? null : Columns::is('surveyor', $l('surveyor'), 'surveyed_by', array_map('strval', $surveyors)),
        ])));
        // ⓘ তারিখ — পুরোনো `from`/`to` চাবি, পাতার ওপরের ঘরে ([[ListDates]])
        $query = ListDates::narrow($list(), $request, 'visited_at');
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        if (filled($q = trim(PhoneInput::text($request, 'q', '')))) {
            $digits = (string) preg_replace('/\D+/', '', $q);
            $query->where(fn ($w) => $w->where('shop_name', 'like', '%'.$q.'%')->orWhere('document_no', 'like', '%'.$q.'%')
                ->orWhere('address', 'like', '%'.$q.'%')->when($digits !== '', fn ($x) => $x->orWhere('phone', 'like', '%'.$digits.'%')));
        }

        // ⭐ ধাপ (পরিকল্পনা ৩১) আর কোন উত্তর বেশি (৩২) — ছাঁকনি আর তারিখের ভিতরের যাচাই থেকে; খোঁজার লেখা বাদে
        $funnel = [
            'visits' => (clone $query)->count(),
            'interested' => (clone $query)->whereIn('interest', ['hot', 'warm'])->count(),
            'demo' => (clone $query)->where('demo_shown', true)->count(),
            'won' => (clone $query)->whereHas('lead', fn ($l) => $l->where('status', Lead::CONVERTED)->orWhereNotNull('customer_id'))->count(),
        ];
        $answered = [];
        foreach ((clone $query)->latest('visited_at')->limit(2000)->pluck('answers') as $given) {
            foreach ((array) $given as $a) {
                if (! in_array($a['kind'] ?? '', ['multi', 'choice', 'yes_no'], true)) {
                    continue;
                }
                foreach ((array) ($a['value'] ?? []) as $v) {
                    if ($v !== null && $v !== '') {
                        $answered[(string) ($a['q'] ?? '')][(string) $v] = ($answered[(string) ($a['q'] ?? '')][(string) $v] ?? 0) + 1;
                    }
                }
            }
        }
        foreach ($answered as $q => $counts) {
            arsort($counts);
            $answered[$q] = array_slice($counts, 0, 5, true);
        }

        // ⭐ টাইল (পরিকল্পনা ৩০) — আজকের যাচাই, গরম লিড, আজ করার, পেরিয়ে যাওয়া; প্রতিটা চাপলে পেছনের সারি
        $mine = fn ($q) => $seesAll ? $q : $q->where('surveyed_by', $user?->id);
        $today = now()->startOfDay();
        $tasks = Activity::query()->where('kind', 'visit')->where('status', 'open')
            ->whereIn('id', ShopVisit::query()->whereNotNull('followup_activity_id')->tap($mine)->select('followup_activity_id'));
        $tiles = [
            'today' => (clone $base)->where('visited_at', '>=', $today)->count(),
            'hot' => (clone $base)->where('interest', 'hot')->where('visited_at', '>=', now()->subDays(30))->count(),
            // ⓘ এ মাসে গ্রাহক হলেন — যাচাইয়ের লিড যার গ্রাহক এই মাসে (পরিকল্পনা ৩০)
            'won' => (clone $base)->whereHas('lead', fn ($l) => $l->whereNotNull('customer_id')->where('updated_at', '>=', now()->startOfMonth()))->count(),
            'due' => (clone $tasks)->whereBetween('due_at', [$today, $today->copy()->endOfDay()])->count(),
            'late' => (clone $tasks)->where('due_at', '<', $today)->count(),
        ];

        // ⭐ যাচাইকারী ধরে আজ আর এই সপ্তাহ (পরিকল্পনা ৯)
        $board = $seesAll ? ShopVisit::query()->where('visited_at', '>=', now()->startOfWeek())
            ->selectRaw('surveyed_by, COUNT(*) AS week, SUM(visited_at >= ?) AS today, SUM(interest = ?) AS hot', [$today, 'hot'])
            ->groupBy('surveyed_by')->get()->map(fn ($r) => ['name' => $surveyors[$r->surveyed_by] ?? User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereKey($r->surveyed_by)->value('name'),
                'id' => (int) $r->surveyed_by, 'week' => (int) $r->week, 'today' => (int) $r->today, 'hot' => (int) $r->hot])->sortByDesc('week')->values() : collect();

        return view('crm::shop-visits.index', [
            'menu' => $this->menu->forUser($user),
            'rows' => $query->tap(fn (\Illuminate\Database\Eloquent\Builder $q) => HeaderSort::offer($q, 'visited_at', null))->latest('visited_at')->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, $list, $request),
            'tiles' => $tiles,
            'board' => $board,
            'seesAll' => $seesAll,
            'funnel' => $funnel,
            // ⓘ লক্ষ্য — সেটিং ০ হলে দেখানো হয় না (পরিকল্পনা ৮–৯)
            'targets' => ['today' => max(0, (int) $this->settings->get('crm.visit_target_day', 0)), 'hot' => max(0, (int) $this->settings->get('crm.visit_target_week_hot', 0))],
            'answered' => array_slice($answered, 0, 6, true),
        ]);
    }

    public function create(Request $request): View
    {
        return view('crm::shop-visits.form', [
            'menu' => $this->menu->forUser($request->user()),
            'playbook' => $this->playbook(),
            'paper' => $request->query('source') === 'paper',
            'paperDays' => $this->visits->paperDays(),
            'nearM' => $this->visits->nearMetres(),
            'gpsWarnM' => (int) $this->settings->get('crm.visit_gps_warn_m', 100),
        ]);
    }

    /** ⓘ ফর্ম ভরার সময় — এই ফোনের লিড আর আগের যাচাই, আর কাছাকাছি অন্য দোকান (পরিকল্পনা ১৫–১৬) */
    public function around(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:30'], 'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']]);
        $found = $this->visits->lookAround($data['phone'] ?? null, Geo::coordinate($data['lat'] ?? null), Geo::coordinate($data['lng'] ?? null));

        return response()->json([
            'lead' => $found['lead'] === null ? null : ['no' => $found['lead']->document_no, 'name' => $found['lead']->name, 'status' => $found['lead']->status],
            'visits' => $found['visits']->map(fn (ShopVisit $v) => ['no' => $v->document_no, 'when' => $v->visited_at?->format('d-m-Y'), 'interest' => __('crm::shop_visit.interest_'.$v->interest)])->all(),
            'near' => $found['near']->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', Rule::in(ShopVisit::SOURCES)],
            'visited_at' => ['nullable', 'date'],
            'playbook_id' => ['nullable', 'integer'],
            'shop_name' => ['required', 'string', 'max:150'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:300'],
            'web_page' => ['nullable', 'string', 'max:200'],
            'spoke_with' => ['nullable', 'string', 'max:120'],
            'decides' => ['nullable', Rule::in(ShopVisit::DECIDES)],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'gps_accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'near_reason' => ['nullable', 'string', 'max:300'],
            'answers' => ['nullable', 'array', 'max:60'],
            'answers.*' => ['nullable'],
            'own_words' => ['nullable', 'string', 'max:1000'],
            'package' => ['nullable', 'array', 'max:10'],
            'package.*' => [Rule::in(ShopVisit::PACKAGES)],
            'users_count' => ['nullable', 'integer', 'min:0', 'max:999'],
            'offered_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'setup_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'proposal_note' => ['nullable', 'string', 'max:1000'],
            'interest' => ['required', Rule::in(ShopVisit::INTEREST)],
            'leaflet_given' => ['nullable', 'boolean'],
            'demo_shown' => ['nullable', 'boolean'],
            'next_step' => ['nullable', Rule::in(ShopVisit::NEXT_STEPS)],
            'next_visit_at' => ['nullable', 'date', 'after:now'],
            'best_call_time' => ['nullable', 'string', 'max:80'],
            'objections' => ['nullable', 'string', 'max:1000'],
            'consent' => ['nullable', 'boolean'],
            'shop_photo' => ['nullable', 'file', 'image', 'max:8192'],
            'paper_photo' => ['nullable', 'file', 'image', 'max:8192'],
        ]);

        $visit = $this->visits->save($data, $request->user(), $request->file('shop_photo'), $request->file('paper_photo'));

        return redirect()->route('crm.shop_visit.show', $visit->public_id)
            ->with('status', __('crm::shop_visit.saved', ['no' => $visit->document_no]));
    }

    public function show(Request $request, string $visit): View
    {
        $row = $this->visible($request, $visit);

        return view('crm::shop-visits.show', [
            'menu' => $this->menu->forUser($request->user()),
            'visit' => $row,
            'photos' => app(AttachmentEngine::class)->listFor('crm', ShopVisit::PHOTO_SHOP, (int) $row->id),
            'paperPhotos' => app(AttachmentEngine::class)->listFor('crm', ShopVisit::PHOTO_PAPER, (int) $row->id),
            'task' => $row->followup_activity_id ? Activity::acrossBranches()->find($row->followup_activity_id) : null,
            // ⓘ নম্বর যা বলে — যাচাইকারীর বাছাইয়ের সাথে না মিললে পাতায় পাশে দেখায় (পরিকল্পনা ৬)
            'scoreSays' => $this->visits->interestFromScore($row->score === null ? null : (int) $row->score),
            'mayEdit' => $this->visits->mayEdit($row, $request->user()),
        ]);
    }

    /** ⭐ যাচাই বদলানো — নিজের ২৪ ঘণ্টা, তারপর কেবল চাবিওয়ালা ([[ShopVisits::mayEdit()]]; পরিকল্পনা ১৯) */
    public function edit(Request $request, string $visit): View
    {
        $row = $this->visible($request, $visit);
        abort_unless($this->visits->mayEdit($row, $request->user()), 403, __('crm::shop_visit.locked', ['hours' => (int) $this->settings->get('crm.visit_edit_hours', 24)]));

        return view('crm::shop-visits.form', [
            'menu' => $this->menu->forUser($request->user()),
            'playbook' => $row->playbook_id ? Playbook::query()->with('questions')->find((int) $row->playbook_id) : null,
            'paper' => false,
            'paperDays' => $this->visits->paperDays(),
            'nearM' => $this->visits->nearMetres(),
            'gpsWarnM' => (int) $this->settings->get('crm.visit_gps_warn_m', 100),
            'visit' => $row,
        ]);
    }

    public function update(Request $request, string $visit): RedirectResponse
    {
        $row = $this->visible($request, $visit);
        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:150'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:300'],
            'web_page' => ['nullable', 'string', 'max:200'],
            'spoke_with' => ['nullable', 'string', 'max:120'],
            'decides' => ['nullable', Rule::in(ShopVisit::DECIDES)],
            'near_reason' => ['nullable', 'string', 'max:300'],
            'answers' => ['nullable', 'array', 'max:60'],
            'answers.*' => ['nullable'],
            'own_words' => ['nullable', 'string', 'max:1000'],
            'package' => ['nullable', 'array', 'max:10'],
            'package.*' => [Rule::in(ShopVisit::PACKAGES)],
            'users_count' => ['nullable', 'integer', 'min:0', 'max:999'],
            'offered_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'setup_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'proposal_note' => ['nullable', 'string', 'max:1000'],
            'interest' => ['required', Rule::in(ShopVisit::INTEREST)],
            'leaflet_given' => ['nullable', 'boolean'],
            'demo_shown' => ['nullable', 'boolean'],
            'next_step' => ['nullable', Rule::in(ShopVisit::NEXT_STEPS)],
            'next_visit_at' => ['nullable', 'date', 'after:now'],
            'best_call_time' => ['nullable', 'string', 'max:80'],
            'objections' => ['nullable', 'string', 'max:1000'],
            'consent' => ['nullable', 'boolean'],
            'shop_photo' => ['nullable', 'file', 'image', 'max:8192'],
        ]);
        $this->visits->update($row, $data, $request->user(), $request->file('shop_photo'));

        return redirect()->route('crm.shop_visit.show', $row->public_id)->with('status', __('crm::shop_visit.updated', ['no' => $row->document_no]));
    }

    /** ⓘ আগে থেকে সাজানো প্রশ্ন বসানো — প্লেবুকের চাবি যাঁর আছে ([[ShopVisits::seedPlaybook()]]) */
    public function seed(Request $request): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('crm.playbook.manage'), 403);
        $this->visits->seedPlaybook($request->user());

        return redirect()->route('crm.shop_visit.create', $request->only('source'))->with('status', __('crm::shop_visit.seeded'));
    }

    /** ⓘ যাচাইয়ের ছবি — নিজের যাচাই, নাহলে সবার দেখার চাবি; ফাইল এই যাচাইয়েরই হতে হবে */
    public function photo(Request $request, string $visit, int $attachment): Response
    {
        $row = $this->visible($request, $visit);
        $file = Attachment::query()->whereKey($attachment)->where('source_module', 'crm')
            ->whereIn('source_entity', [ShopVisit::PHOTO_SHOP, ShopVisit::PHOTO_PAPER])
            ->where('source_entity_id', $row->id)->firstOrFail();
        $engine = app(AttachmentEngine::class);
        abort_unless($engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => $file->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addcslashes((string) $file->original_name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * ⭐ প্রস্তাবের কাগজ — যাচাইয়ের উত্তর থেকে নিজে তৈরি: দোকান, কী বলেছেন, কোন প্যাকেজ, মাসিক ভাড়া, সেটআপ খরচ, কোন মডিউল খুলবে
     * (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক)। ⓘ ছাপা/PDF ব্রাউজারের ছাপায় (`?print=1`), WhatsApp-এ এক চাপে লেখা যায়।
     */
    public function proposal(Request $request, string $visit): View
    {
        $row = $this->visible($request, $visit);

        return view('crm::shop-visits.proposal', [
            'menu' => $this->menu->forUser($request->user()),
            'visit' => $row,
            'modules' => ProposalModules::for((array) $row->package),
            'onboarding' => Onboarding::query()->where('shop_visit_id', $row->id)->first(),
            // ⓘ Company::name() একটা পদ্ধতি (ভাষা ধরে নাম) — `->name` গুণ নয়, তাই ডাকতে হয়
            'company' => Company::query()->find(CompanyContext::id())?->name(),
        ]);
    }

    /** ⭐ গ্রাহক "রাজি" — চালু করার সারিতে ওঠে, একবারই ([[Onboardings::agree()]]) */
    public function agree(Request $request, string $visit): RedirectResponse
    {
        $row = $this->visible($request, $visit);
        app(Onboardings::class)->agree($row, $request->user());

        /*
         * ⓘ "রাজি" চাপতে পারেন মাঠের যাচাইকারীও (নিজের যাচাই), কিন্তু চালু করার সারি দেখেন কেবল ম্যানেজার (`crm.visit.view_all`) —
         *   আগে সবাইকে সারিতে পাঠানো হত, আর যাচাইকারী কাজ সেরে ৪০৩ পেতেন (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬)। তিনি প্রস্তাবের পাতায় ফেরেন।
         */
        $to = $request->user()?->can('crm.visit.view_all') ? redirect()->route('crm.onboarding.index')
            : redirect()->route('crm.shop_visit.proposal', $row->public_id);

        return $to->with('status', __('crm::onboarding.agreed', ['shop' => $row->shop_name]));
    }

    private function visible(Request $request, string $visit): ShopVisit
    {
        $row = ShopVisit::query()->with(['surveyor:id,name', 'lead'])->where('public_id', $visit)->firstOrFail();
        abort_unless($request->user()?->can('crm.visit.view_all') || (int) $row->surveyed_by === (int) $request->user()?->id, 403);

        return $row;
    }

    private function playbook(): ?Playbook
    {
        return $this->visits->playbook();
    }
}
