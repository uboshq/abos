<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\Actor;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৯ (১৯ ডিসেম্বর ২০২৬) — গ্রাহকের মতামতের পাতা (CSAT, ১–৫ তারা): গড়, খুশি (৪–৫) আর অখুশি (১–২)-র ভাগ,
 *   খুশি% − অখুশি% (NPS-এর ধাঁচে), আর অখুশি গ্রাহকদের ফোন-ফেরতের তালিকা — কে, কবে, কী হলো (ServiceTitan/Zendesk detractor follow-up)।
 *   ⓘ [[UnhappyCustomer]] তখনই খবর দেয়; এই পাতা দেখায় কেউ ধরল কিনা। হেডারের শাখা মানে।
 */
final class CsatController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.report.view', only: ['index', 'follow']),
            // ⓘ কাজটা হাতে দেওয়া — বন্ধ কাজে update নেই (Mac sv21: ৪০৩ চুপচাপ); দেখার চাবি আর মতামতের পাতার চাবিই যথেষ্ট
            new Middleware('can:view,job', only: ['follow']),
        ];
    }

    public function index(Request $request): View
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'open' => ['nullable', 'boolean']]);
        $to = $request->filled('to') ? Carbon::parse(PhoneInput::moment($request->query('to')) ?? 'now')->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse(PhoneInput::moment($request->query('from')) ?? 'now')->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->greaterThan($to) || $from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(29)->startOfDay();
        }
        $rated = fn () => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereNotNull('csat_score')->whereBetween('csat_at', [$from, $to]);
        $count = $rated()->count();
        $happy = $rated()->where('csat_score', '>=', 4)->count();
        // ⓘ রিভিউ (abos-64): অখুশির একটাই নিয়ম — ফোন-ফেরতের তালিকা আর অখুশি% দুটোই সেটিং থেকে
        $below = max(1, (int) app(SettingsService::class)->get('service.csat.alert_below', 2));
        $unhappy = $rated()->where('csat_score', '<=', $below)->count();
        // ⭐ ফাঁক ১৬৭ — শেষ ১২ মাসের ধারা (পাতার সময়সীমা যাই হোক): মাসে কতজন, গড় তারা, খুশি% − অখুশি%
        $start = now()->startOfMonth()->subMonths(11);
        $byMonth = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereNotNull('csat_score')->where('csat_at', '>=', $start)
            ->get(['id', 'csat_score', 'csat_at'])->groupBy(fn (JobCard $j) => $j->csat_at->format('Y-m'));
        $trend = collect(range(0, 11))->map(function (int $i) use ($start, $byMonth, $below): array {
            $month = $start->copy()->addMonths($i);
            $g = $byMonth->get($month->format('Y-m'), collect());
            $n = $g->count();

            return ['month' => $month, 'count' => $n, 'avg' => $n === 0 ? null : round($g->avg('csat_score'), 2),
                'score' => $n === 0 ? null : round(($g->where('csat_score', '>=', 4)->count() - $g->where('csat_score', '<=', $below)->count()) * 100 / $n, 1)];
        })->reverse()->values();

        return view('service::report.csat', [
            'menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'count' => $count, 'trend' => $trend,
            'avg' => $count === 0 ? null : round((int) $rated()->sum('csat_score') / $count, 2),
            'happyPct' => $count === 0 ? null : round($happy * 100 / $count, 1),
            'unhappyPct' => $count === 0 ? null : round($unhappy * 100 / $count, 1),
            'score' => $count === 0 ? null : round(($happy - $unhappy) * 100 / $count, 1),
            'rows' => $rated()->where('csat_score', '<=', $below)
                ->when($request->boolean('open'), fn ($q) => $q->whereNull('csat_followed_at'))
                ->with(['technician.user', 'csatFollower'])->orderByRaw('csat_followed_at is not null')->orderByDesc('csat_at')->paginate(PerPage::of())->withQueryString(), // ⓘ sv24a
        ]);
    }

    /** ⓘ ফোন-ফেরতের ফল লেখা — একবারই নয়, পরে বদলানো যায় (শেষ কথাটা থাকে), অডিটে আগেরটাও */
    public function follow(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:300']]);
        abort_if($job->csat_score === null, 404);
        $job->forceFill(['csat_followed_at' => now(), 'csat_followed_by' => Actor::userId(), 'csat_follow_note' => trim($data['note'])])->save();

        return back()->with('saved', __('service::message.csat_followed'));
    }
}
