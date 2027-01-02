<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\EntryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Area Manager-এর দৈনিক যাচাই — নমুনা v2-এর পর্দা ৪ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ট্যাব: অপেক্ষায় · কে দেয়নি (আজ সেকেন্ডারি জমা দেননি এমন চালু SR) · শেষ হয়েছে।
 * ⓘ "দুই জায়গা থেকে এসেছে" ট্যাব ABOS-সংযোগের ধাপে (পরিকল্পনা §১০) — তার আগে উৎস কেবল SR/অফিস।
 * ⛔ সিদ্ধান্ত [[EntryService::decide()]] দিয়ে — নিজের এন্ট্রি নয়, ফেরত/বাতিলে কারণ; একসাথে অনেকটায় কেবল "অনুমোদন"।
 */
final class ReviewController implements HasMiddleware
{
    public const TABS = ['waiting', 'missing', 'done'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly EntryService $entries,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.entry.approve')];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'waiting';
        $date = $this->date($request);

        $base = Entry::query()->with(['distributor', 'sr'])
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', PhoneInput::text($request, 'kind')));

        $waiting = (clone $base)->where('status', 'submitted')->orderBy('submitted_at')
            ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'sales_intel::message.status.']], by: 'created_by', find: ['reference', 'distributor', 'sr']));
        $done = (clone $base)->whereIn('status', ['approved', 'returned', 'rejected'])->whereDate('entry_date', $date)->latest('decided_at');

        $reported = Entry::query()->where('kind', 'secondary')->whereDate('entry_date', $date)->where('status', '!=', 'draft')->whereNotNull('sr_member_id')->pluck('sr_member_id');
        $missing = TeamMember::query()->where('position', 'sr')->where('is_active', true)->whereNotIn('id', $reported)->with('boss')->orderBy('name');

        return view('sales_intel::review.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'date' => $date,
            'counts' => ['waiting' => (clone $waiting)->count(), 'missing' => (clone $missing)->count(), 'done' => (clone $done)->count()],
            'rows' => match ($tab) {
                'missing' => $missing->paginate(PerPage::of())->withQueryString(),
                'done' => $done->paginate(PerPage::of())->withQueryString(),
                default => $waiting->paginate(PerPage::of())->withQueryString(),
            },
            // ⭐ ছাঁকনি — দিন আর ধরন আগের চাবিতেই (`date`, `kind`), এখন প্যানেলে
            'filters' => Facets::panel([
                Facets::day('date', (string) __('sales_intel::field.date'), $date->toDateString()),
                Facets::pick('kind', (string) __('sales_intel::field.kind'), collect(Entry::KINDS)->mapWithKeys(fn (string $k) => [$k => (string) __('sales_intel::message.entry_kind.'.$k)])->all(), (string) __('sales_intel::message.all_kinds')),
            ], $request),
            'waitingTotal' => (string) (clone $waiting)->sum('net_amount'),
        ]);
    }

    public function decide(Request $request, Entry $entry): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:approved,returned,rejected'],
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->entries->decide($entry, $request->user(), $data['outcome'], $data['decision_note'] ?? null);

        return back()->with('saved', __('sales_intel::message.decided.'.$data['outcome']));
    }

    /** একসাথে অনেকটা — কেবল অনুমোদন; একটাও না মিললে কোনোটাই নয় (সব বা কিছুই না) */
    public function approveMany(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']])['ids'];
        $picked = Entry::query()->whereKey($ids)->get();

        if ($picked->count() !== count(array_unique($ids))) {
            abort(404);
        }

        \DB::transaction(function () use ($picked, $request): void {
            foreach ($picked as $entry) {
                $this->entries->decide($entry, $request->user(), 'approved');
            }
        });

        return back()->with('saved', __('sales_intel::message.approved_many', ['count' => $picked->count()]));
    }

    private function date(Request $request): Carbon
    {
        try {
            return $request->filled('date') ? Carbon::parse(PhoneInput::moment($request->query('date')) ?? 'now')->startOfDay() : Carbon::today();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['date' => __('validation.date', ['attribute' => 'date'])]);
        }
    }
}
