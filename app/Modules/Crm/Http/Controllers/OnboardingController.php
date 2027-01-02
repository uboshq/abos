<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Crm\Models\Onboarding;
use App\Modules\Crm\Services\Onboardings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ চালু করার সারি — প্রতিটা নতুন দোকান এক কার্ডে, পাঁচ ধাপে; একই ধাপে বেশি দিন থাকলে লাল (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক)।
 * ⓘ দেখা আর এগোনো যাচাইয়ের সবটা দেখার চাবিতে (`crm.visit.view_all` — ম্যানেজার), মাঠের যাচাইকারী নয়।
 */
final class OnboardingController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Onboardings $onboardings) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.visit.view_all')];
    }

    public function index(Request $request): View
    {
        $term = trim(PhoneInput::text($request, 'q', ''));
        $steps = [];
        foreach (array_keys(Onboarding::STEPS) as $step) {
            $steps[(string) $step] = (string) __('crm::onboarding.step_'.$step);
        }
        $filters = Columns::set([
            Columns::is('step', (string) __('crm::onboarding.filter_step'), 'step', $steps),
            Columns::between(__('core.list_filter.date'), 'agreed_at'),
        ]);
        $list = Onboarding::query()->when($term !== '', fn ($q) => $q->where('shop_name', 'like', '%'.$term.'%'));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, by: 'created_by'));
        $filters->apply($list, $request);
        $rows = $list->with('visit:id,public_id,document_no,phone,whatsapp,offered_price')
            ->tap(fn ($q) => HeaderSort::offer($q, 'agreed_at', null))->orderByRaw('CASE WHEN step >= ? THEN 1 ELSE 0 END', [Onboarding::LAST])->orderBy('agreed_at')->paginate(PerPage::of())->withQueryString();
        $stuck = $this->onboardings->stuckDays();

        // ⓘ উপরের যোগফল গোটা সারির — পাতার নয় (তালিকা এখন পাতায় ভাগ; TheListThatGrowsForeverAndThePageThatNeverEndsTest)।
        //   "লাল" = চালু নয় আর এখনকার ধাপের তারিখ থেকে আজ stuck দিন বা বেশি ([[Onboarding::daysInStep()]]-এর একই নিয়ম)
        $since = 'COALESCE(CASE LEAST(GREATEST(step, 1), '.Onboarding::LAST.')';
        foreach (Onboarding::STEPS as $step => $column) {
            $since .= " WHEN {$step} THEN {$column}";
        }
        $since .= ' END, agreed_at)';
        $live = fn ($q) => $q->where('step', '>=', Onboarding::LAST)->whereNotNull('live_at');

        return view('crm::onboarding.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'stuck' => $stuck,
            'sums' => [
                'all' => Onboarding::query()->count(),
                'live' => Onboarding::query()->where($live)->count(),
                'red' => Onboarding::query()->whereNot($live)->whereRaw("DATE({$since}) <= ?", [now()->startOfDay()->subDays($stuck)->toDateString()])->count(),
            ],
        ]);
    }

    public function next(Request $request, string $onboarding): RedirectResponse
    {
        $row = Onboarding::query()->where('public_id', $onboarding)->firstOrFail();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500'], 'from' => ['nullable', 'integer', 'min:1', 'max:'.Onboarding::LAST]]);
        $row = $this->onboardings->advance($row, $data['note'] ?? null, isset($data['from']) ? (int) $data['from'] : null);

        return redirect()->route('crm.onboarding.index')->with('status', __('crm::onboarding.moved', ['shop' => $row->shop_name, 'step' => __('crm::onboarding.step_'.$row->step)]));
    }
}
