<?php

declare(strict_types=1);

namespace App\Modules\Documents\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Dashboard\Viz\Card;
use App\Core\Dashboard\Viz\Svg;
use App\Core\Engines\Dashboard\Breakdown;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\DateRange;
use App\Core\Engines\Dashboard\Listing;
use App\Core\Engines\Dashboard\Series;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\Attachment;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentChoices;
use App\Modules\Documents\Services\DocumentSignatures;
use App\Modules\Documents\Services\DocumentWorkflow;
use App\Modules\Documents\Support\DocumentCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * নথির ড্যাশবোর্ড — মালিকের ড্যাশবোর্ড নকশা §১৩ ("Documentation Dashboard"), ৬ অক্টোবর ২০২৬।
 *
 * ⓘ নথি মানে ERP-তে জোড়া প্রতিটা ফাইল (`attachments`, কোরের [[Attachment]]) — বিল, চালান, কর্মীর কাগজ, যেখানেই জোড়া।
 * ⓘ ভাগ করা লিংক আর পাঠানো কাগজ কোরের দুই খাতা থেকে (`doc_shares`, `doc_deliveries`)।
 * ⚠️ নথির টেবিলে শাখা নেই — তাই নথির সংখ্যা গোটা কোম্পানির; লিংক আর পাঠানো কাগজ হেডারে বাছা শাখা মানে।
 * ⛔ নকশার মেয়াদ, স্বাক্ষর, OCR, AI — ERP এই তথ্য রাখে না; ওগুলো এখানে নেই, বানানো সংখ্যাও নেই।
 */
final class DocumentsDashboard implements ProvidesDashboard
{
    /** "শিগগির মেয়াদ শেষ" — আজ থেকে কত দিন (নমুনা: 60; আগে 30 — নিরীক্ষা, ২৩ নভেম্বর ২০২৬); সংখ্যা আর গ্রাফ একই শর্তে */
    private const SOON_DAYS = 60;

    public static function dashboard(): DashboardDefinition
    {
        $today = Carbon::today();
        $live = Attachment::query();

        $bytes = (string) ((clone $live)->sum('size_bytes') ?: '0');

        return new DashboardDefinition(
            title: __('documents::dashboard.title'),
            subtitle: __('documents::dashboard.subtitle'),

            stats: [
                // ⭐ সপ্তম ধাপ — DOC-এর নিজের নয়টা সংখ্যা (পরিকল্পনা §৩), দেখা যায় এমন কাগজ থেকে
                ...self::shelf($today),

                new Stat(
                    label: __('documents::dashboard.total'),
                    value: (string) (clone $live)->count(),
                    hint: __('documents::dashboard.total_hint'),
                ),
                new Stat(
                    label: __('documents::dashboard.new_today'),
                    value: (string) (clone $live)->whereDate('created_at', $today->toDateString())->count(),
                    hint: __('documents::dashboard.new_today_hint'),
                ),
                new Stat(
                    label: __('documents::dashboard.storage'),
                    value: self::size($bytes),
                    hint: __('documents::dashboard.storage_hint'),
                ),
                new Stat(
                    label: __('documents::dashboard.shared'),
                    // ⓘ চালু লিংক = বাতিল হয়নি আর মেয়াদ আজকের পরেও আছে
                    value: (string) self::shares()->whereNull('revoked_at')
                        ->where('expires_at', '>', $today->copy()->endOfDay()->toDateTimeString())->count(),
                    hint: __('documents::dashboard.shared_hint'),
                ),
                new Stat(
                    label: __('documents::dashboard.recycled'),
                    value: (string) Attachment::onlyTrashed()->count(),
                    hint: __('documents::dashboard.recycled_hint'),
                ),
            ],

            panels: [
                self::monthly($today),
                self::byKind(),
                self::byModule(),
                // ⭐ সপ্তম ধাপ — DOC-এর কাজ আর অবস্থা (পরিকল্পনা §৩)
                self::shelfActivity($today),
                self::shelfStatus(),
            ],

            listings: [self::shelfRecent(), self::recent()],

            // ⭐ খোলার পর্দায় ছয়টা গ্রাফ — মালিক, ২০ নভেম্বর ২০২৬ (নমুনা boards15 'doc'); যে সংখ্যা-চার্ট গ্রাফে এল, পাতায় আর আলাদা নয়
            sections: [Card::board(fn (): array => self::charts($today), covers: [
                __('documents::dashboard.doc_total'), __('documents::dashboard.doc_active'),
                // ⓘ অনুমোদনের ধাপ ধরে ভাগ আর ফাইলের ধরনের গোনা ঢাকা নয় — গ্রাফে অন্য ভাগ আর কেবল %, তাই নিচে থাকে (নিরীক্ষা, ২৩ নভেম্বর ২০২৬)
                __('documents::dashboard.doc_pending_approval'), __('documents::dashboard.doc_pending_signature'),
                __('documents::dashboard.doc_archived'),
                __('documents::dashboard.doc_activity'),
                // ⓘ জায়গার ঘর কেবল যাঁর বোর্ডে জায়গার কাঁটা-মিটার আছে — বাকিদের পাতায় আগের "জায়গা নিয়েছে" সংখ্যাটা থাকে, হারায় না
                ...(auth()->user()?->can('system_admin.settings.manage') ? [__('documents::dashboard.storage')] : []),
                __('documents::dashboard.doc_expiring'),
                __('documents::dashboard.by_module'),
            ])],
        );
    }

    /**
     * ⭐ নথির গ্রাফের বোর্ড — অবস্থা (ওয়াফল), 14 দিনের কাজ (জোড়া রেখা), ধরন সংখ্যায় আর জায়গায় (100% স্তূপ), জায়গা (কাঁটা-মিটার),
     *   শিগগির মেয়াদ শেষ (সময়রেখা), কোন কাজে কত নথি (লোলিপপ)।
     * ⛔ তাকের কাগজ কেবল [[shelfBase()]]-এর দেয়ালে (শাখা, বিভাগ, গোপনীয়তা); অন্য কাজে জোড়া নথি [[attachedElsewhere()]] দিয়ে —
     *   নিচের সংখ্যাগুলোর হুবহু উৎস।
     *
     * @return list<array<string, mixed>>
     */
    private static function charts(Carbon $today): array
    {
        $base = self::shelfBase();
        $cards = [];

        // অবস্থা — প্রতিটা কাগজ ঠিক একটা ভাগে: আর্কাইভে → অনুমোদনে → সইয়ের অপেক্ষায় → মেয়াদ পেরোনো → বাকিটা চলতি
        $review = [DocumentCatalog::SUBMITTED, DocumentCatalog::UNDER_REVIEW];
        $signing = Approval::query()->where('module', DocumentWorkflow::MODULE)->where('action', DocumentSignatures::ACTION)
            ->pending()->whereNotNull('approvable_id')->select('approvable_id');
        $total = (clone $base)->count();
        $archived = (clone $base)->onlyArchived()->count();
        $inReview = (clone $base)->notArchived()->whereIn('dms_documents.status', $review)->count();
        $toSign = (clone $base)->notArchived()->whereNotIn('dms_documents.status', $review)
            ->whereIn('dms_documents.id', $signing)->count();
        $expired = (clone $base)->notArchived()->where('dms_documents.status', DocumentCatalog::EXPIRED)
            ->whereNotIn('dms_documents.id', $signing)->count();
        $active = max(0, $total - $archived - $inReview - $toSign - $expired);
        $cards[] = Card::make(__('documents::dashboard.viz_status'), 'waffle', ['p' => [
            [__('documents::dashboard.doc_active'), $active, number_format($active)],
            [__('documents::dashboard.doc_archived'), $archived, number_format($archived)],
            [__('documents::dashboard.doc_in_review'), $inReview, number_format($inReview)],
            [__('documents::dashboard.doc_pending_signature'), $toSign, number_format($toSign)],
            [__('documents::dashboard.doc_status_expired'), $expired, number_format($expired)],
        ]], value: number_format($total), sub: __('documents::dashboard.doc_status_board_hint'),
            href: route('documents.index'), colour: '#2160d8');

        // গত 14 দিনের কাজ — আগের চার্টের হুবহু বিন্দু
        $points = self::shelfActivity($today)->points;
        $last = count($points) - 1;
        $cards[] = Card::make(__('documents::dashboard.doc_activity'), 'line', [
            'v' => array_map(fn ($p) => (int) $p['first'], $points),
            'v2' => array_map(fn ($p) => (int) $p['second'], $points),
            'l' => array_map(fn ($k) => in_array($k, [0, 7], true) ? $points[$k]['label'] : ($k === $last ? __('documents::dashboard.today') : ''), array_keys($points)),
            'color' => '#7c3aed', 'c2' => '#0ea5e9',
        ], sub: __('documents::dashboard.doc_activity_hint'), legend: [
            [__('documents::dashboard.doc_uploaded'), '#7c3aed'], [__('documents::dashboard.doc_downloaded'), '#0ea5e9'],
        ], colour: '#7c3aed');

        // নথির ধরন — সংখ্যায় আর জায়গায়, অন্য কাজে জোড়া নথি (আগের ধরনের চার্টের একই উৎস)
        $kinds = ['pdf' => [0, '0'], 'image' => [0, '0'], 'sheet' => [0, '0'], 'word' => [0, '0'], 'other' => [0, '0']];
        foreach (self::attachedElsewhere()->selectRaw('mime_type, COUNT(*) as n, SUM(size_bytes) as b')->groupBy('mime_type')->toBase()->get() as $r) {
            $k = self::kindOf((string) $r->mime_type);
            $kinds[$k][0] += (int) $r->n;
            $kinds[$k][1] = bcadd($kinds[$k][1], (string) ($r->b ?? '0'), 0);
        }
        $kindColours = array_slice(Svg::PALETTE, 0, 5);
        $cards[] = Card::make(__('documents::dashboard.viz_kinds'), 'stack100', [
            'rows' => [
                [__('documents::dashboard.by_count'), array_column($kinds, 0)],
                [__('documents::dashboard.by_space'), array_column($kinds, 1)],
            ],
            'colors' => $kindColours,
        ], sub: __('documents::dashboard.by_kind_board_hint'), legend: array_map(
            fn (string $k, int $i) => [__('documents::dashboard.kind_'.$k), $kindColours[$i]], array_keys($kinds), range(0, 4),
        ), colour: '#0ea5e9');

        // জায়গা — সব জোড়া নথির মাপ, সার্ভারের ডিস্কে বাকি খালি জায়গার তুলনায় (bcmath-এ; float কেবল আঁকার মাপে)
        // ⓘ নমুনা বলে "বরাদ্দ 50 GB" — কিন্তু ব্যবস্থায় নথির জন্য কোনো বরাদ্দ (quota) বসানোর জায়গা নেই (২৩ নভেম্বর ২০২৬ খুঁজে দেখা); তাই ডিস্কের
        //   খালি জায়গার তুলনাই থাকে, আর কার্ডের লাইনে সেটাই বলা ("বরাদ্দ বসানো নেই")। বরাদ্দ এলে এখানে সেটার তুলনা বসবে।
        $bytes = (string) (Attachment::query()->sum('size_bytes') ?: '0');
        // ⛔ সার্ভারের ডিস্কের খবর কেবল যাঁর সিস্টেমের সেটিংসের চাবি আছে — ডকুমেন্ট খুলতে পারা সবাই সার্ভারের ভেতরের তথ্য দেখবেন না
        //   (fe-র পর্যালোচনা, ২০ নভেম্বর ২০২৬); বাকিরা কার্ডের মাথায় কেবল মোট জায়গা দেখেন
        $free = auth()->user()?->can('system_admin.settings.manage') ? @disk_free_space(storage_path()) : false;
        $gauge = [];
        if ($free !== false && bccomp($bytes, '0', 0) > 0) {
            $freeBytes = sprintf('%.0f', $free);
            $room = bcadd($bytes, $freeBytes, 0);
            if (bccomp($room, '0', 0) > 0) {
                $ratio = bcdiv($bytes, $room, 4);
                $gauge = ['v' => $ratio, 'label' => bcmul($ratio, '100', 0).'%', 'color' => '#16a34a',
                    'sub' => __('documents::dashboard.storage_sub', ['used' => self::size($bytes), 'free' => self::size($freeBytes)])];
            }
        }
        if ($free !== false) {
            $cards[] = Card::make(__('documents::dashboard.storage'), 'gauge', $gauge, value: self::size($bytes),
                sub: __('documents::dashboard.storage_board_hint'), colour: '#14b8a6');
        }

        // শিগগির মেয়াদ শেষ — আজ থেকে 60 দিন, নমুনার মতো (নিচের "শিগগির মেয়াদ শেষ" সংখ্যার একই শর্ত, [[self::SOON_DAYS]]), সবচেয়ে কাছের ছয়টা
        $soon = (clone $base)->notArchived()->whereNotNull('dms_documents.expiry_date')
            ->whereDate('dms_documents.expiry_date', '>=', $today->toDateString())
            ->whereDate('dms_documents.expiry_date', '<=', $today->copy()->addDays(self::SOON_DAYS)->toDateString());
        $expiring = (clone $soon)->count();
        $bars = (clone $soon)->orderBy('dms_documents.expiry_date')->limit(6)->get(['dms_documents.id', 'dms_documents.name', 'dms_documents.expiry_date']);
        $cards[] = Card::make(__('documents::dashboard.expiry_soon'), 'gantt', $bars->isEmpty() ? [] : [
            'ticks' => [__('documents::dashboard.today'), '+15', '+30', '+45', '+60'],
            'today' => 0,
            'p' => $bars->map(function (Document $d) use ($today) {
                $days = (int) $today->diffInDays(Carbon::parse($d->expiry_date)->startOfDay());

                return [mb_strimwidth((string) $d->name, 0, 16, '…'), 0, max(1, $days) / self::SOON_DAYS,
                    $days <= 7 ? '#e11d48' : ($days <= 15 ? '#f97316' : null)];
            })->all(),
        ], value: number_format($expiring), sub: __('documents::dashboard.doc_expiring_hint'),
            href: route('documents.expiry'), colour: '#e11d48');

        // কোন কাজে কত নথি — আগের চার্টের হুবহু ভাগ
        $modules = self::byModule()->parts;
        $cards[] = Card::make(__('documents::dashboard.by_module'), 'lollipop', [
            'v' => array_map(fn ($p) => (int) $p['value'], $modules),
            'l' => array_map(fn ($p) => mb_strimwidth((string) $p['label'], 0, 14, '…'), $modules),
        ], sub: __('documents::dashboard.by_module_hint'), colour: '#e8175d');

        return $cards;
    }

    /**
     * ⭐ তাকের কাগজ — যিনি দেখছেন তিনি যে কাগজগুলো দেখতে পান (তিন দেয়াল, বিভাগ, গোপনীয়তা), তাদের গোড়া।
     * ⛔ গোনাও দেয়ালের ভিতরে — "অতি গোপন" কাগজ যিনি দেখেন না তাঁর মোটে সেটা ঢোকে না।
     */
    private static function shelfBase(): Builder
    {
        $user = auth()->user();
        $query = Document::query()->inViewedBranch();

        return $user instanceof User ? $query->visibleTo($user) : $query->whereRaw('1 = 0');
    }

    /** @return list<Stat> মালিকের §৩-এর নয়টা */
    private static function shelf(Carbon $today): array
    {
        $base = self::shelfBase();
        $userId = (int) auth()->id();
        $soon = $today->copy()->addDays(self::SOON_DAYS)->toDateString();

        $count = fn (callable $narrow) => (string) $narrow(clone $base)->count();

        $pendingSignature = Approval::query()
            ->where('module', DocumentWorkflow::MODULE)
            ->where('action', DocumentSignatures::ACTION)
            ->pending()
            ->whereIn('approvable_id', (clone $base)->select('dms_documents.id'))
            ->count();

        $bytes = (string) (DB::table('attachments')
            ->where('attachments.company_id', CompanyContext::id())
            ->whereIn('attachments.id', DB::table('dms_document_versions')
                ->where('dms_document_versions.company_id', CompanyContext::id())
                ->whereIn('dms_document_versions.document_id', (clone $base)->select('dms_documents.id'))
                ->select('dms_document_versions.attachment_id'))
            ->sum('attachments.size_bytes') ?: '0');

        return [
            new Stat(label: __('documents::dashboard.doc_total'), value: $count(fn ($q) => $q),
                hint: __('documents::dashboard.doc_total_hint'), href: route('documents.index')),
            new Stat(label: __('documents::dashboard.doc_active'),
                value: $count(fn ($q) => $q->notArchived()->whereNotIn('dms_documents.status', [DocumentCatalog::EXPIRED])),
                hint: __('documents::dashboard.doc_active_hint'), tone: Stat::GOOD),
            new Stat(label: __('documents::dashboard.doc_mine'),
                value: $count(fn ($q) => $q->where(fn ($w) => $w->where('dms_documents.owner_id', $userId)->orWhere('dms_documents.created_by', $userId))),
                hint: __('documents::dashboard.doc_mine_hint'), href: route('documents.mine')),
            new Stat(label: __('documents::dashboard.doc_pending_approval'),
                value: $count(fn ($q) => $q->whereIn('dms_documents.status', [DocumentCatalog::SUBMITTED, DocumentCatalog::UNDER_REVIEW])),
                hint: __('documents::dashboard.doc_pending_approval_hint'), href: route('documents.approval'), tone: Stat::WARN),
            new Stat(label: __('documents::dashboard.doc_pending_signature'), value: (string) $pendingSignature,
                hint: __('documents::dashboard.doc_pending_signature_hint'), href: route('documents.signatures'), tone: Stat::WARN),
            new Stat(label: __('documents::dashboard.doc_expiring'),
                value: $count(fn ($q) => $q->notArchived()->whereNotNull('dms_documents.expiry_date')
                    ->whereDate('dms_documents.expiry_date', '>=', $today->toDateString())
                    ->whereDate('dms_documents.expiry_date', '<=', $soon)),
                hint: __('documents::dashboard.doc_expiring_hint'), href: route('documents.expiry'), tone: Stat::WARN),
            new Stat(label: __('documents::dashboard.doc_expired'),
                value: $count(fn ($q) => $q->notArchived()->whereNotNull('dms_documents.expiry_date')
                    ->whereDate('dms_documents.expiry_date', '<', $today->toDateString())),
                hint: __('documents::dashboard.doc_expired_hint'), href: route('documents.expiry', ['expiry' => 'expired']), tone: Stat::BAD),
            new Stat(label: __('documents::dashboard.doc_archived'), value: $count(fn ($q) => $q->onlyArchived()),
                hint: __('documents::dashboard.doc_archived_hint'), href: route('documents.archived')),
            new Stat(label: __('documents::dashboard.doc_storage'), value: self::size($bytes),
                hint: __('documents::dashboard.doc_storage_hint')),
        ];
    }

    /** ⭐ গত চৌদ্দ দিনে কত কাগজ উঠল আর কতবার নামানো হলো — অডিটের খাতা থেকে, দেখা যায় এমন কাগজের */
    private static function shelfActivity(Carbon $today): Series
    {
        $start = $today->copy()->subDays(13);
        $ids = self::shelfBase()->select('dms_documents.id');

        $uploaded = self::shelfBase()
            ->whereBetween('dms_documents.created_at', [$start->toDateString().' 00:00:00', $today->toDateString().' 23:59:59'])
            ->toBase()
            ->selectRaw('DATE(dms_documents.created_at) as d, COUNT(*) as n')
            ->groupByRaw('DATE(dms_documents.created_at)')
            ->pluck('n', 'd');

        $downloaded = DB::table('audit_trails')
            ->where('audit_trails.company_id', CompanyContext::id())
            ->where('audit_trails.auditable_type', Document::class)
            ->where('audit_trails.action', 'document_downloaded')
            ->whereIn('audit_trails.auditable_id', $ids)
            ->whereBetween('audit_trails.created_at', [$start->toDateString().' 00:00:00', $today->toDateString().' 23:59:59'])
            ->selectRaw('DATE(audit_trails.created_at) as d, COUNT(*) as n')
            ->groupByRaw('DATE(audit_trails.created_at)')
            ->pluck('n', 'd');

        $points = [];

        for ($day = $start->copy(); $day->lte($today); $day->addDay()) {
            $key = $day->toDateString();
            $points[] = [
                'label' => $day->locale(app()->getLocale())->translatedFormat('j M'),
                'first' => (string) ($uploaded[$key] ?? 0),
                'second' => (string) ($downloaded[$key] ?? 0),
            ];
        }

        return new Series(
            label: __('documents::dashboard.doc_activity'),
            points: $points,
            firstLabel: __('documents::dashboard.doc_uploaded'),
            secondLabel: __('documents::dashboard.doc_downloaded'),
            chart: 'line',
            range: DateRange::label($start, $today),
        );
    }

    /** ⭐ অবস্থা — অনুমোদিত, অপেক্ষায়, খসড়া, আর্কাইভ (পরিকল্পনা §৩) */
    private static function shelfStatus(): Breakdown
    {
        $groups = [
            'approved' => [DocumentCatalog::APPROVED, DocumentCatalog::PUBLISHED],
            'pending' => [DocumentCatalog::SUBMITTED, DocumentCatalog::UNDER_REVIEW, DocumentCatalog::CHANGES_REQUESTED],
            'draft' => [DocumentCatalog::DRAFT, DocumentCatalog::REJECTED, DocumentCatalog::EXPIRED],
            'archived' => [DocumentCatalog::ARCHIVED],
        ];

        $byStatus = self::shelfBase()->toBase()
            ->select('dms_documents.status')
            ->selectRaw('COUNT(*) as n')
            ->groupBy('dms_documents.status')
            ->pluck('n', 'status');

        $parts = [];

        foreach ($groups as $key => $statuses) {
            $parts[] = [
                'label' => __('documents::dashboard.doc_status_'.$key),
                'value' => (string) collect($statuses)->sum(fn ($s) => (int) ($byStatus[$s] ?? 0)),
            ];
        }

        return new Breakdown(
            label: __('documents::dashboard.doc_status'),
            parts: $parts,
            hint: __('documents::dashboard.doc_status_hint'),
            chart: 'donut',
        );
    }

    /** ⭐ সাম্প্রতিক কাগজ — নাম · ধরন · মালিক · ভার্সন · অবস্থা · বদল (পরিকল্পনা §৩) */
    private static function shelfRecent(): Listing
    {
        $choices = app(DocumentChoices::class);

        return new Listing(
            label: __('documents::dashboard.doc_recent'),
            columns: [
                ['key' => 'name', 'label' => __('documents::field.name'), 'render' => fn (Document $d) => $d->name],
                ['key' => 'type', 'label' => __('documents::field.doc_type'), 'width' => '8rem',
                    'render' => fn (Document $d) => $choices->typeName($d->doc_type)],
                ['key' => 'owner', 'label' => __('documents::field.owner'), 'width' => '9rem',
                    'render' => fn (Document $d) => $d->owner?->name ?? '—'],
                ['key' => 'version', 'label' => __('documents::field.version'), 'width' => '5rem',
                    'render' => fn (Document $d) => $d->currentVersion ? 'v'.$d->currentVersion->label() : '—'],
                ['key' => 'status', 'label' => __('documents::field.status'), 'width' => '8rem',
                    'render' => fn (Document $d) => __('documents::catalog.status.'.$d->status)],
                ['key' => 'updated', 'label' => __('documents::field.updated_at'), 'width' => '9rem',
                    'render' => fn (Document $d) => $d->updated_at?->locale(app()->getLocale())->translatedFormat('j M, H:i') ?? ''],
            ],
            rows: self::shelfBase()->with(['owner:id,name', 'currentVersion'])->latest('dms_documents.updated_at')->limit(8)->get(),
            empty: __('documents::message.none_yet'),
            href: route('documents.index'),
        );
    }

    /** ⭐ ছয় মাসে কত নথি জোড়া হলো আর কত কাগজ বেরোল (ছাপা, নামানো, পাঠানো) — পাশাপাশি স্তম্ভ */
    private static function monthly(Carbon $today): Series
    {
        $start = $today->copy()->startOfMonth()->subMonths(5);
        $from = $start->toDateString();
        $to = $today->toDateString();

        $uploaded = Attachment::query()
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, COUNT(*) as n")
            ->groupBy('ym')
            ->pluck('n', 'ym');

        $sent = app(DataScope::class)->inView(DB::table('doc_deliveries'), 'doc_deliveries.branch_id')
            ->where('company_id', CompanyContext::id())
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, COUNT(*) as n")
            ->groupBy('ym')
            ->pluck('n', 'ym');

        $points = [];
        for ($i = 0, $month = $start->copy(); $i < 6; $i++, $month->addMonth()) {
            $key = $month->format('Y-m');
            $points[] = [
                'label' => $month->locale(app()->getLocale())->translatedFormat('M'),
                'first' => (string) ($uploaded[$key] ?? 0),
                'second' => (string) ($sent[$key] ?? 0),
            ];
        }

        return new Series(
            label: __('documents::dashboard.monthly'),
            points: $points,
            firstLabel: __('documents::dashboard.uploaded'),
            secondLabel: __('documents::dashboard.sent'),
            chart: 'bars',
            range: DateRange::label($start, $today),
        );
    }

    /**
     * ⛔ অন্য কাজে জোড়া নথি — ডকুমেন্টের নিজের ফাইল বাদ (১১ অক্টোবর ২০২৬, documents রিভিউ ⚠️৭)।
     *
     * ⓘ এই তিন টালি ("সদ্য জোড়া", ধরন, মডিউল) ডকুমেন্ট মডিউলের আগের — বিল, ভাউচার, কর্মীর কাগজে জোড়া ফাইল গোনে। ডকুমেন্টের ফাইলও
     * এখন attachments-এ বসে, আর এই টালিগুলো দেয়াল দেখে না: "সংরক্ষিত" কাগজের আসল ফাইলের নাম যে-কারও ড্যাশবোর্ডে উঠত। ডকুমেন্টের
     * নিজের সংখ্যা উপরের টালিগুলোয়, দেয়াল মেনে।
     */
    private static function attachedElsewhere(): \Illuminate\Database\Eloquent\Builder
    {
        return Attachment::query()->where('source_module', '!=', \App\Modules\Documents\Services\DocumentLibrary::MODULE);
    }

    /** নথির ধরন — PDF, ছবি, হিসাবের খাতা (এক্সেল/CSV), লেখা (ওয়ার্ড), অন্যান্য; ডোনাট */
    private static function byKind(): Breakdown
    {
        $kinds = ['pdf' => 0, 'image' => 0, 'sheet' => 0, 'word' => 0, 'other' => 0];

        foreach (self::attachedElsewhere()->selectRaw('mime_type, COUNT(*) as n')->groupBy('mime_type')->pluck('n', 'mime_type') as $mime => $n) {
            $kinds[self::kindOf((string) $mime)] += (int) $n;
        }

        return new Breakdown(
            label: __('documents::dashboard.by_kind'),
            parts: array_map(fn (string $kind) => ['label' => __('documents::dashboard.kind_'.$kind), 'value' => (string) $kinds[$kind]], array_keys($kinds)),
            hint: __('documents::dashboard.by_kind_hint'),
            chart: 'donut',
        );
    }

    /** কোন কাজে কত নথি জোড়া — মডিউল ধরে, বড় ছয়টা; আড়াআড়ি দণ্ড */
    private static function byModule(): Breakdown
    {
        $rows = self::attachedElsewhere()
            ->selectRaw('source_module, COUNT(*) as n')
            ->groupBy('source_module')
            ->orderByDesc('n')
            ->limit(6)
            ->pluck('n', 'source_module');

        $parts = [];
        foreach ($rows as $module => $n) {
            $parts[] = ['label' => self::moduleName((string) $module), 'value' => (string) $n];
        }

        return new Breakdown(
            label: __('documents::dashboard.by_module'),
            parts: $parts === [] ? [['label' => __('documents::dashboard.none_yet'), 'value' => '0']] : $parts,
            hint: __('documents::dashboard.by_module_hint'),
            chart: 'hbars',
        );
    }

    /** সদ্য জোড়া আটটা নথি */
    private static function recent(): Listing
    {
        return new Listing(
            label: __('documents::dashboard.recent'),
            columns: [
                ['key' => 'name', 'label' => __('documents::dashboard.col_name'),
                    'render' => fn (Attachment $a) => $a->original_name],
                ['key' => 'module', 'label' => __('documents::dashboard.col_module'), 'width' => '9rem',
                    'render' => fn (Attachment $a) => self::moduleName((string) $a->source_module)],
                ['key' => 'size', 'label' => __('documents::dashboard.col_size'), 'width' => '7rem',
                    'render' => fn (Attachment $a) => self::size((string) $a->size_bytes)],
                ['key' => 'when', 'label' => __('documents::dashboard.col_when'), 'width' => '9rem',
                    'render' => fn (Attachment $a) => $a->created_at?->locale(app()->getLocale())->translatedFormat('j M, H:i') ?? ''],
            ],
            rows: self::attachedElsewhere()->latest('id')->limit(8)->get(),
            empty: __('documents::dashboard.none_yet'),
        );
    }

    /** @return \Illuminate\Database\Query\Builder ভাগ করা লিংক — কোম্পানির, হেডারে বাছা শাখার */
    private static function shares()
    {
        return app(DataScope::class)->inView(DB::table('doc_shares'), 'doc_shares.branch_id')
            ->where('company_id', CompanyContext::id());
    }

    private static function kindOf(string $mime): string
    {
        return match (true) {
            $mime === 'application/pdf' => 'pdf',
            str_starts_with($mime, 'image/') => 'image',
            str_contains($mime, 'spreadsheet') || str_contains($mime, 'excel') || $mime === 'text/csv' => 'sheet',
            str_contains($mime, 'word') || str_contains($mime, 'opendocument.text') => 'word',
            default => 'other',
        };
    }

    /** মডিউলের নাম, পর্দার ভাষায় — না থাকলে কোডটাই */
    private static function moduleName(string $code): string
    {
        $name = app(ModuleRegistry::class)->get($code)?->name ?? [];

        return (string) ($name[app()->getLocale()] ?? $name['en'] ?? $code);
    }

    /** বাইট থেকে KB/MB/GB — bcmath-এ, float নয় */
    private static function size(string $bytes): string
    {
        foreach ([['1073741824', 'GB'], ['1048576', 'MB'], ['1024', 'KB']] as [$unit, $word]) {
            if (bccomp($bytes, $unit, 0) >= 0) {
                $n = bcdiv($bytes, $unit, 1);

                return (str_ends_with($n, '.0') ? substr($n, 0, -2) : $n).' '.$word;
            }
        }

        return $bytes.' B';
    }
}
