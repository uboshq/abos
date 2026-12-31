<?php

declare(strict_types=1);

namespace App\Modules\Governance\Http\Controllers;

use App\Core\Concerns\FiltersByDate;
use App\Core\Concerns\SortsLists;
use App\Core\Engines\Audit\TimeMachine;
use App\Core\ListFilter\Standard;
use App\Core\Module\ModuleRegistry;
use App\Core\Security\FieldSecurity;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * অডিট ট্রেইল — শুধু পড়া।
 *
 * ── ছাঁকনিগুলো কেন এই চারটা ─────────────────────────────────────────
 * মানুষ অডিটে আসে চারটা প্রশ্নের একটা নিয়ে: "কে করেছে" (ব্যবহারকারী),
 * "কবে" (তারিখ), "কী ধরনের কাজ" (বাতিল? সম্পাদনা?), আর "কোন কাগজে"
 * (নম্বর ধরে খোঁজা)। পাঁচ নম্বর কোনো প্রশ্ন এখনো ওঠেনি, তাই পঞ্চম
 * ছাঁকনিও নেই।
 */
class AuditController extends Controller implements HasMiddleware
{
    use FiltersByDate;
    use SortsLists;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ModuleRegistry $registry,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:governance.audit.view')];
    }

    public function index(Request $request): View
    {
        $query = AuditTrail::query()
            ->with(['user', 'changes'])
            ->when($request->query('user'), fn (Builder $q, $id) => $q->where('user_id', (int) $id))
            ->when($request->query('action'), fn (Builder $q, $a) => $q->where('action', $a))
            /* ⛔ পড়া যায় না এমন তারিখ ছাঁকনি নয় — আগে ৫০০ দিত ([[FiltersByDate::readDate()]]) */
            ->when($this->readDate($request->query('from')),
                fn (Builder $q, string $d) => $q->whereDate('created_at', '>=', $d))
            ->when($this->readDate($request->query('to')),
                fn (Builder $q, string $d) => $q->whereDate('created_at', '<=', $d))
            /*
             * ⚠️ MariaDB/MySQL-এ LIKE-এর পালানোর অক্ষর `\` — ec, Governance লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬।
             * আগে `App\Modules\Sales\%` বসত: `\M`→`M`, আর `\%` হয়ে যেত আক্ষরিক `%`, তাই কোনো সারিই মিলত না।
             * ⓘ এখন প্রতিটা `\` দ্বিগুণ, আর শেষের `%` সত্যিই "বাকি যা-ই হোক"।
             */
            ->when($request->query('module'), fn (Builder $q, $code) => $q->where(
                'auditable_type', 'like',
                str_replace('\\', '\\\\', 'App\\Modules\\'.str_replace('_', '', ucwords((string) $code, '_')).'\\').'%'))
            ->when($request->query('q'), function (Builder $q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $term)).'%';

                $q->where(fn (Builder $inner) => $inner
                    ->where('document_no', 'like', $like)
                    ->orWhere('label', 'like', $like));
            })
            ->tap(Standard::on(branch: 'branch_id'));

        $sort = $this->applySort($query, $request, $this->sorts());

        return view('governance::audit.index', [
            'menu' => $this->menu->forUser($request->user()),
            'trails' => $query->paginate(60)->withQueryString(),
            'sortOptions' => $this->sortLabels(),
            'sort' => $sort,
            /*
             * ছাঁকনির কাজের তালিকা খাতা থেকেই আসে, স্থির তালিকা থেকে নয়।
             *
             * ── কেন `AuditTrail::ACTIONS` যথেষ্ট ছিল না ─────────────────
             * ওই ধ্রুবকটায় আটটা সাধারণ কাজ আছে — তৈরি, সম্পাদনা, বাতিল।
             * কিন্তু মডিউলরা নিজেদের কাজ লেখে: `roles_changed`,
             * `password_set`, `portal_enabled`। সারিগুলো তালিকায় দেখাত,
             * অথচ ছেঁকে বের করা যেত না — আর ঠিক ওগুলোই খোঁজা হয়।
             * "কে কার পাসওয়ার্ড বদলেছিল" প্রশ্নে তখন ছয় হাজার সারি
             * হাতে ঘেঁটে দেখতে হত।
             *
             * কোরের তালিকায় নাম যোগ করাই সহজ ছিল, কিন্তু তাতে কোর
             * মডিউলের শব্দ চিনে ফেলত (§১৯.৭) — আর পরের মডিউলটা আবার
             * ভুলে যেত। ব্যবহারকারীর ছাঁকনিটা ঠিক এই যুক্তিতেই খাতা
             * থেকে আসে (নিচে)।
             */
            'actions' => AuditTrail::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action')
                ->all(),
            'modules' => $this->moduleOptions(),

            /*
             * ছাঁকনির ব্যবহারকারীর তালিকা অডিট থেকেই আসে, সব
             * ব্যবহারকারী থেকে নয়।
             *
             * যিনি কখনো কিছু বদলাননি তাকে তালিকায় রাখলে বেছে নিয়ে
             * খালি ফলাফল পেতে হত — আর মানুষ ভাবত ছাঁকনিটা নষ্ট।
             */
            'users' => User::query()
                // ⛔ ছাঁকনির ড্রপডাউন — অন্য কোম্পানির নাম এখানে বসত (৬ সেপ্টেম্বর ২০২৬)
                ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
                ->whereIn('id', AuditTrail::query()->select('user_id')->distinct())
                ->orderBy('name')
                ->get(),
            /* ⓘ তারিখ ঘরে ফেরে কেবল পড়া-যাওয়া অবস্থায় — কাঁচা মান (`?from[]=x`) ঘরটা ভাঙত */
            'filters' => [
                ...$request->only(['user', 'action', 'module', 'q']),
                'from' => $this->readDate($request->query('from')),
                'to' => $this->readDate($request->query('to')),
            ],
        ]);
    }

    public function show(Request $request, int $trail): View
    {
        $entry = AuditTrail::query()->with(['changes', 'user', 'branch'])->findOrFail($trail);

        return view('governance::audit.show', [
            'menu' => $this->menu->forUser($request->user()),
            'trail' => $entry,

            /*
             * রেকর্ডটা এখনো আছে কি না।
             *
             * মুছে গিয়ে থাকলে null — আর পর্দায় সেটা লেখা থাকে। না
             * লিখলে "রেকর্ডে যান" বোতামটা চাপার পর কিছুই হত না।
             */
            'record' => $entry->auditable(),
        ]);
    }

    /**
     * এই রেকর্ডের পুরো ইতিহাস — নতুন আগে।
     */
    public function record(Request $request, int $trail): View
    {
        $entry = AuditTrail::query()->findOrFail($trail);

        /*
         * ⭐ আগের-পরের মানে খোঁজা — কন্ট্রোল প্যানেলের পরিকল্পনা, মালিকের অনুমোদিত, ২১ অক্টোবর ২০২৬, দফা ১৩।
         * ⛔ ঢাকা ঘরের মানে খোঁজা হয় না ([[FieldSecurity]]): নইলে "25000" লিখে মিল এলেই বেতনটা জানা হয়ে যেত — সারির মান ঢাকা থাকলেও।
         */
        $term = trim(PhoneInput::text($request, 'q', ''));
        $hidden = collect([
            ...array_keys(FieldSecurity::all()[$entry->auditable_type] ?? []),
            ...array_keys(FieldSecurity::sectionGuarded()[$entry->auditable_type] ?? []),
        ])->reject(fn (string $field) => FieldSecurity::visible($entry->auditable_type, $field))->values()->all();

        $history = AuditTrail::query()
            ->forRecord($entry->auditable_type, $entry->auditable_id)
            ->when($term !== '', function (Builder $q) use ($term, $hidden) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

                $q->whereHas('changes', fn (Builder $c) => $c->whereNotIn('field', $hidden)
                    ->where(fn (Builder $any) => $any->where('field', 'like', $like)->orWhere('old_value', 'like', $like)->orWhere('new_value', 'like', $like)));
            })
            ->with(['changes', 'user'])
            ->orderByDesc('id')
            ->paginate(60)
            ->withQueryString();

        return view('governance::audit.record', [
            'term' => $term,
            'menu' => $this->menu->forUser($request->user()),
            'trail' => $entry,
            'history' => $history,
            'record' => $entry->auditable(),
        ]);
    }

    /**
     * সময়যন্ত্র — "ওইদিন এই কাগজটা কেমন ছিল"।
     *
     * ── কেন তারিখটা এখানে বাঁধা হয় ──────────────────────────────────
     * `?on=` যা খুশি হতে পারে — মানুষের হাতে লেখা, বুকমার্ক করা, বা
     * পুরনো একটা লিংক। পার্স করতে না পারলে **আজকের দিন** ধরা হয়, আর
     * সেটাই নিরাপদ ডিফল্ট: আজকের অবস্থা দেখানো কোনো মিথ্যা বলে না।
     *
     * ── আর দিনের শেষ মুহূর্ত কেন ────────────────────────────────────
     * "১৫ জুন কেমন ছিল" প্রশ্নের স্বাভাবিক অর্থ *"১৫ জুন দিনটা শেষে"*,
     * দিনের প্রথম সেকেন্ডে নয়। মধ্যরাত ধরলে ওইদিনের প্রতিটা পরিবর্তন
     * বাদ পড়ত, আর উত্তরটা হত আগের দিনের — নীরবে, একদিন ভুল।
     */
    public function at(Request $request, int $trail, TimeMachine $machine): View
    {
        $entry = AuditTrail::query()->findOrFail($trail);

        $on = $this->momentAsked($request);

        return view('governance::audit.at', [
            'menu' => $this->menu->forUser($request->user()),
            'trail' => $entry,
            'record' => $entry->auditable(),
            'on' => $on,
            'state' => $machine->at($entry->auditable_type, $entry->auditable_id, $on),
        ]);
    }

    /**
     * কোন মুহূর্তটা জানতে চাওয়া হয়েছে।
     */
    private function momentAsked(Request $request): Carbon
    {
        $asked = PhoneInput::text($request, 'on', '');

        if ($asked === '') {
            return Carbon::now();
        }

        try {
            return Carbon::parse($asked)->endOfDay();
        } catch (\Throwable) {
            return Carbon::now();
        }
    }

    /**
     * ছাঁকনির মডিউল তালিকা — রেজিস্ট্রি থেকে, হাতে লেখা নয়।
     *
     * @return array<string, string>
     */
    /**
     * নতুন আগে — অডিট পড়া হয় "এইমাত্র কে কী করল" জানতে।
     *
     * পুরনো আগে দিয়ে সাজানো লাগে অন্য সময়: কোনো একটা কাগজের পুরো
     * ইতিহাস শুরু থেকে পড়তে হলে।
     *
     * @return array<string, \Closure>
     */
    private function sorts(): array
    {
        return [
            'latest' => fn ($q) => $q->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('id'),
        ];
    }

    /** @return array<string, string> */
    private function sortLabels(): array
    {
        return [
            'latest' => __('governance::sort.latest'),
            'oldest' => __('governance::sort.oldest'),
        ];
    }

    private function moduleOptions(): array
    {
        $options = [];

        foreach ($this->registry->all() as $module) {
            $options[$module->code] = $module->label();
        }

        return $options;
    }
}
