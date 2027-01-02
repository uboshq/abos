<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Experiment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\Experiments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ D6 A/B (30 Dec 2026) — পরীক্ষার তালিকা আর ফল; বানানো (খসড়ায় বদলানো), চালু, থামানো ([[Experiments]])।
 * ⓘ দোকানের পাতার চেহারা, তাই বদলের চাবি দোকানেরটাই (commerce.shop.manage)।
 */
final class ExperimentController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Experiments $experiments) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.shop.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $shops = Storefront::query()->inViewedBranch()->orderBy('code')->get();
        $term = trim(PhoneInput::text($request, 'q', ''));
        $filters = Columns::set([
            Columns::is('state', (string) __('commerce::experiment.filter_state'), 'status', (array) __('commerce::experiment.status')),
            Columns::is('kind', (string) __('commerce::experiment.filter_kind'), 'kind', (array) __('commerce::experiment.kind')),
            $shops->count() > 1 ? Columns::is('shop', (string) __('commerce::experiment.shop'), 'storefront_id', $shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name_en])->all()) : null,
        ]);
        $list = Experiment::query()->whereIn('storefront_id', $shops->pluck('id'))->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', of: ['storefront_id'], by: 'created_by'));
        $filters->apply($list, $request);
        $rows = $list->with('storefront')
            ->tap(fn ($q) => HeaderSort::offer($q, 'created_at', null))->orderByRaw("CASE status WHEN 'running' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('commerce::experiment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'results' => $rows->getCollection()->mapWithKeys(fn (Experiment $e) => [$e->id => $this->experiments->results($e)])->all(),
            'shops' => $shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name_en])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'storefront_id' => ['required', 'integer', Rule::in(Storefront::query()->inViewedBranch()->pluck('id')->all())],
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(Experiment::KINDS)],
            'a_text' => ['nullable', 'string', 'max:200'],
            'b_text' => ['nullable', 'string', 'max:200'],
            'a_sort' => ['nullable', Rule::in(Experiment::SORTS)],
            'b_sort' => ['nullable', Rule::in(Experiment::SORTS)],
            'split_b' => ['required', 'integer', 'between:10,90'],
            'sample_size' => ['nullable', 'integer', 'between:'.Experiments::MIN_VISITORS.',100000'],
        ]);

        [$a, $b] = $data['kind'] === 'banner'
            ? [['text' => trim((string) ($data['a_text'] ?? ''))], ['text' => trim((string) ($data['b_text'] ?? ''))]]
            : [['sort' => $data['a_sort'] ?? 'picks'], ['sort' => $data['b_sort'] ?? 'picks']];

        // ⛔ দুই রূপ একই হলে পরীক্ষার মানে নেই
        if ($a === $b) {
            throw ValidationException::withMessages(['b_text' => __('commerce::experiment.refuse.same')]);
        }

        Experiment::query()->create([
            'company_id' => CompanyContext::id(),
            'storefront_id' => (int) $data['storefront_id'],
            'name' => $data['name'],
            'kind' => $data['kind'],
            'variant_a' => $a,
            'variant_b' => $b,
            'split_b' => (int) $data['split_b'],
            'sample_size' => (int) ($data['sample_size'] ?? Experiments::SAMPLE_DEFAULT),
            'status' => Experiment::DRAFT,
            'created_by' => $request->user()?->id,
        ]);

        return back()->with('saved', __('commerce::experiment.saved'));
    }

    public function act(Request $request, Experiment $experiment, string $action): RedirectResponse
    {
        abort_unless(Storefront::query()->inViewedBranch()->whereKey($experiment->storefront_id)->exists(), 404);
        $action === 'start' ? $this->experiments->start($experiment) : $this->experiments->stop($experiment);

        return back()->with('saved', __('commerce::experiment.done.'.$action));
    }
}
