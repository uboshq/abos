<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Retention;

use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Retention\BeautyRetentionSource;
use App\Modules\Beauty\Retention\LapsedGuests;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B4 — গ্রাহক ধরে রাখার পর্দা: মতামতের তালিকা (শাখার দেয়ালসহ) আর হারিয়ে যাওয়া গ্রাহক (৬০/৯০/১২০ দিন) এক ক্লিকে ডাকা।
 * ⓘ পাঠানো কেবল [[RetentionEngine]] দিয়ে — সম্মতি ছাড়া বিজ্ঞাপন নয়, একজনকে দিনে একবার।
 */
final class RetentionController extends Controller
{
    use SortsLists;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function reviews(Request $request): View
    {
        $data = $request->validate(['rating' => ['nullable', 'integer', 'between:1,5'], 'q' => ['nullable', 'string', 'max:100']]);
        $bad = $request->boolean('bad');
        $term = trim((string) ($data['q'] ?? ''));
        $base = Review::query()->answered()->when($bad, fn ($q) => $q->where('rating', '<=', Review::BAD_AT_MOST))
            ->when(isset($data['rating']), fn ($q) => $q->where('rating', (int) $data['rating']))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('comment', 'like', '%'.$term.'%')
                ->orWhereHas('customer', fn ($c) => $c->where(fn ($c) => $c->where('name_en', 'like', '%'.$term.'%')
                    ->orWhere('name_bn', 'like', '%'.$term.'%')->orWhere('phone', 'like', '%'.$term.'%')))));
        $query = (clone $base)->with([])
            ->tap(Standard::on(dates: 'created_at', branch: 'branch_id', of: ['customer_id']));
        $sort = $this->applySort($query, $request, [
            'latest' => fn ($q) => $q->orderByDesc('answered_at')->orderByDesc('id'),
            'worst' => fn ($q) => $q->orderBy('rating')->orderByDesc('answered_at'),
            'best' => fn ($q) => $q->orderByDesc('rating')->orderByDesc('answered_at'),
        ]);
        $rows = $query->paginate(PerPage::of())->withQueryString();

        return view('beauty::retention.reviews', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'bad' => $bad,
            'q' => $term,
            'sort' => $sort,
            'sortOptions' => ['latest' => __('beauty::retention.when'), 'worst' => __('beauty::list.crm.stars').' ↑', 'best' => __('beauty::list.crm.stars').' ↓'],
            'filters' => Facets::panel([
                Facets::flag('bad', __('beauty::list.crm.only_bad')),
                Facets::pick('rating', __('beauty::list.crm.stars'), [5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★']),
            ], $request),
            'average' => (clone $base)->avg('rating'),
            'asked' => Review::query()->count(),
            'names' => $rows->getCollection()->load('customer')->pluck('customer')->filter()->keyBy('id'),
        ]);
    }

    public function lapsed(Request $request, LapsedGuests $lapsed): View
    {
        $band = (int) $request->query('band', (string) LapsedGuests::BANDS[0]);
        $band = in_array($band, LapsedGuests::BANDS, true) ? $band : LapsedGuests::BANDS[0];

        // ⭐ ABOS তালিকার ছাঁচ — শাখার ছাঁকনি, নাম/ফোন খোঁজা, সাজানো (CO ২০ ডিসেম্বর ২০২৬)
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'branch_id' => ['nullable', 'integer']]);
        $term = trim((string) ($data['q'] ?? ''));
        $query = $lapsed->query($band)
            ->tap(Standard::on(dates: 'created_at'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('customers.name_en', 'like', '%'.$term.'%')
                ->orWhere('customers.name_bn', 'like', '%'.$term.'%')->orWhere('customers.phone', 'like', '%'.$term.'%')))
            ->when(isset($data['branch_id']), fn ($q) => $q->where('customers.branch_id', (int) $data['branch_id']));
        $sort = $this->applySort($query, $request, [
            'oldest' => fn ($q) => $q->reorder()->orderBy('last_visit')->orderBy('customers.id'),
            'recent' => fn ($q) => $q->reorder()->orderByDesc('last_visit')->orderBy('customers.id'),
            'name' => fn ($q) => $q->reorder()->orderBy('customers.name_en')->orderBy('customers.id'),
        ]);

        return view('beauty::retention.lapsed', [
            'menu' => $this->menu->forUser($request->user()),
            'band' => $band,
            'rows' => $query->paginate(PerPage::of())->withQueryString(),
            'q' => $term,
            'sort' => $sort,
            'sortOptions' => ['oldest' => __('beauty::retention.last_visit').' ↑', 'recent' => __('beauty::retention.last_visit').' ↓', 'name' => __('beauty::guest.name')],
            'filters' => Facets::panel([
                Facets::branch(Branch::query()->where('company_id', CompanyContext::id())->orderBy('name_en')->get(), __('beauty::list.crm.all_branches')),
            ], $request),
        ]);
    }

    public function call(Request $request, LapsedGuests $lapsed, BeautyRetentionSource $source, RetentionEngine $engine): RedirectResponse
    {
        $data = $request->validate([
            'band' => ['required', 'integer', Rule::in(LapsedGuests::BANDS)],
            'body' => ['required', 'string', 'max:300'],
        ]);
        $ids = $lapsed->query((int) $data['band'])->limit(LapsedGuests::MAX_SEND)->pluck('customers.id')->map(fn ($id) => (int) $id)->all();
        $tally = $engine->sendAll($source->lapsedNudges($ids, trim($data['body']), CarbonImmutable::today()));

        return back()->with('status', __('beauty::retention.called', [
            'sent' => $tally['sent'] ?? 0, 'no_consent' => $tally['no_consent'] ?? 0,
            'no_phone' => $tally['no_phone'] ?? 0, 'already' => $tally['already'] ?? 0,
        ]));
    }
}
