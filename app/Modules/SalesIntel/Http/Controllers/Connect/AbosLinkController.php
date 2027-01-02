<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Services\EntryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ ডিস্ট্রিবিউটরের ABOS সংযোগ — নমুনা v4-এর পর্দা ২০ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ সংযোগ = ডিস্ট্রিবিউটরের নামে `abos` ধরনের চাবি ([[ApiKey]]); তাঁর ABOS প্রথম ডাক দিলেই "সংযুক্ত", তার আগে "তাঁর হ্যাঁ-র অপেক্ষায়"।
 *   চাবি বানানো আর বাতিল API-পাতার একই পথে ([[ApiKeyController]]) — দুই জায়গায় দুই নিয়ম নয়।
 * ⭐ দুই রকম তথ্য: একই দিন, একই ডিস্ট্রিবিউটর, একই ধরন — একটা ABOS থেকে, অন্যটা SR/অফিস থেকে, দুটোই "জমা"।
 *   ⛔ কোনোটা চুপচাপ মোছে না: Area Manager একটা বাছেন ([[pick()]]) — সেটা অনুমোদিত, অন্যটা কারণসহ "বাতিল", দুটোই ইতিহাসে।
 *   সিদ্ধান্ত [[EntryService::decide()]] দিয়েই — নিজের এন্ট্রি নয়, অনুমোদনের ছক থাকলে ইনবক্সে।
 * ⓘ পাতা খোলে সংযোগের (settings.manage) বা যাচাইয়ের (entry.approve) চাবিতে; বাছাই কেবল যাচাইয়ের চাবিতে।
 */
final class AbosLinkController
{
    public const TABS = ['linked', 'waiting', 'twice'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly EntryService $entries,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('sales_intel.settings.manage') || $user->can('sales_intel.entry.approve'), 403);
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'linked';

        // ⓘ সংযুক্ত = চাবিটা অন্তত একবার ব্যবহার হয়েছে; অপেক্ষায় = দেওয়া হয়েছে, তাঁর ABOS এখনো ডাকেনি। পাতায় ভাগ, গোনা ডাটাবেজে
        $base = ApiKey::query()->where('kind', 'abos')->whereNull('revoked_at');
        $counts = ['linked' => (clone $base)->whereNotNull('last_used_at')->count(), 'waiting' => (clone $base)->whereNull('last_used_at')->count()];
        // ⭐ ছাঁকনি — ডিস্ট্রিবিউটর আর শেষ কবে এসেছে (মালিক, ৩০ ডিসেম্বর ২০২৬); খোঁজা নাম বা কোডে
        $term = trim(PhoneInput::text($request, 'q'));
        $filters = Columns::set(array_values(array_filter([
            $tab === 'waiting' ? null : Columns::between((string) __('sales_intel::connect.field.last_arrived'), 'last_used_at'),
            Columns::is('distributor', (string) __('sales_intel::field.distributor'), 'distributor_id', Distributor::query()
                ->whereIn('id', (clone $base)->whereNotNull('distributor_id')->select('distributor_id'))->orderBy('name')
                ->get(['id', 'code', 'name'])->mapWithKeys(fn (Distributor $d) => [(int) $d->id => $d->code.' · '.$d->name])->all()),
        ])));
        $whole = (clone $base)->when($tab === 'waiting', fn ($q) => $q->whereNull('last_used_at'), fn ($q) => $q->whereNotNull('last_used_at'))
            ->when($term !== '', fn ($q) => $q->whereHas('distributor', fn ($d) => $d->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))));
        $list = clone $whole;
        $filters = $filters->plus(Standard::facets(clone $whole, picks: ['kind' => [__('core.list_filter.kind'), 'kind', 'sales_intel::message.entry_kind.']], by: 'created_by'));
        $filters->apply($list, $request);
        $keys = $list->with('distributor:id,code,name')->tap(fn ($q) => HeaderSort::offer($q, 'last_used_at', null))->orderBy('name')->paginate(PerPage::of())->withQueryString();
        $pairs = $this->pairs();

        $today = now()->startOfDay();
        $arrived = Entry::query()->where('source', 'abos')->where('created_at', '>=', $today)
            ->groupBy('distributor_id', 'kind')->select('distributor_id', 'kind', DB::raw('count(*) as n'))->get()->groupBy('distributor_id');
        // ⓘ যে পণ্যগুলো তাঁর ABOS থেকে কোডে মিলে ঢুকেছে (শেষ ৯০ দিন) — না মেলা কোড ঢোকেই না, ফেরানোয় গোনা
        $products = Entry::query()->where('source', 'abos')->where('entry_date', '>=', now()->subDays(90)->toDateString())
            ->with('lines:id,entry_id,product_id')->get(['id', 'distributor_id'])->groupBy('distributor_id')
            ->map(fn ($es) => $es->flatMap(fn (Entry $e) => $e->lines->pluck('product_id'))->unique()->count());
        $refused = ApiCall::query()->where('created_at', '>=', $today)->where('status', '>=', 400)
            ->groupBy('api_key_id')->select('api_key_id', DB::raw('count(*) as n'))->pluck('n', 'api_key_id');

        return view('sales_intel::connect.link.index', [
            'menu' => $this->menu->forUser($user),
            'tab' => $tab,
            'counts' => $counts + ['twice' => count($pairs)],
            'keys' => $keys,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'pairs' => $pairs,
            'arrived' => $arrived,
            'products' => $products,
            'refused' => $refused,
            'mayPick' => $user->can('sales_intel.entry.approve'),
            'mayLink' => $user->can('sales_intel.settings.manage'),
        ]);
    }

    /** একটা রাখা, অন্যটা কারণসহ বাদ — দুটোই এক লেনদেনে, নইলে একটা পাকা আর অন্যটা ঝুলে থাকত */
    /** ⓘ যেটা বাতিল হবে সেটা ঠিকানায় (`{drop}`), যেটা থাকবে সেটা ফর্মে (`keep`) */
    public function pick(Request $request, int $drop): RedirectResponse
    {
        abort_unless($request->user()->can('sales_intel.entry.approve'), 403);
        $data = $request->validate([
            'keep' => ['required', 'integer', Rule::notIn([$drop])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $keep = Entry::query()->findOrFail((int) $data['keep']);
        $drop = Entry::query()->findOrFail($drop);

        $samePair = $keep->distributor_id === $drop->distributor_id && $keep->kind === $drop->kind
            && $keep->entry_date->isSameDay($drop->entry_date)
            && (($keep->source === 'abos') xor ($drop->source === 'abos'));
        if (! $samePair) {
            throw ValidationException::withMessages(['keep' => __('sales_intel::connect.not_a_pair')]);
        }

        $reason = trim(__('sales_intel::connect.dropped_for', ['source' => __('sales_intel::connect.source.'.$keep->source)]).' '.($data['note'] ?? ''));
        DB::transaction(function () use ($keep, $drop, $request, $reason): void {
            $this->entries->decide($keep, $request->user(), 'approved');
            $this->entries->decide($drop, $request->user(), 'rejected', $reason);
        });

        return redirect()->route('sales_intel.connect.link', ['tab' => 'twice'])
            ->with('saved', __('sales_intel::connect.picked', ['source' => __('sales_intel::connect.source.'.$keep->source)]));
    }

    /**
     * জমা থাকা জোড়া — [ABOS-এরটা, অন্যটা]; একই দিনের একাধিক অন্য-উৎস থাকলে প্রতিটার সাথে আলাদা জোড়া।
     *
     * @return list<array{abos: Entry, other: Entry, rows: list<array{product: string, a: string, b: string}>}>
     */
    private function pairs(): array
    {
        $with = ['distributor:id,code,name', 'sr:id,code,name', 'lines.product:id,code,name_en,name_bn'];
        $abos = Entry::query()->where('status', 'submitted')->where('source', 'abos')->with($with)->orderBy('entry_date')->limit(100)->get();
        if ($abos->isEmpty()) {
            return [];
        }
        $others = Entry::query()->where('status', 'submitted')->where('source', '!=', 'abos')
            ->whereIn('distributor_id', $abos->pluck('distributor_id')->unique())
            ->whereIn('kind', $abos->pluck('kind')->unique())
            ->whereIn('entry_date', $abos->map(fn (Entry $e) => $e->entry_date->toDateString())->unique())
            ->with($with)->get()
            ->groupBy(fn (Entry $e) => $e->distributor_id.'|'.$e->kind.'|'.$e->entry_date->toDateString());

        $out = [];
        foreach ($abos as $a) {
            foreach ($others->get($a->distributor_id.'|'.$a->kind.'|'.$a->entry_date->toDateString(), []) as $o) {
                $out[] = ['abos' => $a, 'other' => $o, 'rows' => self::byProduct($o, $a)];
            }
        }

        return $out;
    }

    /** @return list<array{product: string, a: string, b: string}> পণ্য ধরে পরিমাণ — কেবল যেগুলো মেলে না */
    private static function byProduct(Entry $first, Entry $second): array
    {
        $sum = fn (Entry $e) => $e->lines->groupBy('product_id')->map(fn ($ls) => [
            'name' => (string) ($ls->first()->product->code ?? $ls->first()->product_id),
            'qty' => $ls->reduce(fn (string $c, $l) => bcadd($c, bcsub((string) $l->qty, (string) $l->qty_returned, 3), 3), '0'),
        ]);
        $a = $sum($first);
        $b = $sum($second);

        $rows = [];
        foreach ($a->keys()->merge($b->keys())->unique() as $pid) {
            $qa = $a->get($pid)['qty'] ?? '0';
            $qb = $b->get($pid)['qty'] ?? '0';
            if (bccomp($qa, $qb, 3) !== 0) {
                $rows[] = ['product' => $a->get($pid)['name'] ?? $b->get($pid)['name'], 'a' => $qa, 'b' => $qb];
            }
        }

        return $rows;
    }
}
