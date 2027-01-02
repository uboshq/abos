<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\EntryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * আদায় ও জমা — নমুনা v3-এর পর্দা ৯ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ট্যাব: সব · মেলানোর অপেক্ষায় · মিলেছে · মেলেনি; নিচে মোট আর প্রতিটা অবস্থার যোগফল।
 * ⓘ SR-এর লেখা "দাবি" — Finance (`sales_intel.collection.match`) ব্যাংকের বিবরণী দেখে মেলালে তবেই গোনা ([[EntryService::match()]])।
 * ⓘ তিন দিনের বেশি "মেলানোর অপেক্ষায়" থাকলে লাল — "মেলেনি · N দিন" নমুনার মতো।
 */
final class CollectionController implements HasMiddleware
{
    public const TABS = ['all', 'claimed', 'matched', 'unmatched'];

    public const LATE_AFTER_DAYS = 3;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly EntryService $entries,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales_intel.view', only: ['index']),
            new Middleware('can:sales_intel.entry.create', only: ['store']),
            new Middleware('can:sales_intel.collection.match', only: ['match']),
        ];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'all';
        $base = Entry::query()->where('kind', 'collection')->where('status', '!=', 'rejected')
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$term}%")
                ->orWhereHas('distributor', fn ($d) => $d->where('name', 'like', "%{$term}%"))));

        // ⭐ ছাঁকনি ট্যাবের আগে — ট্যাবের গোনা আর যোগ যা দেখা যাচ্ছে তারই
        $distributors = Distributor::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn (Distributor $d) => [$d->id => $d->code.' · '.$d->name])->all();
        $filters = Columns::set([
            Columns::between(__('core.list_filter.date'), 'entry_date'),
            Columns::is('way', (string) __('sales_intel::field.method'), 'method', (array) __('sales_intel::message.method')),
            Columns::is('dealer', (string) __('sales_intel::field.distributor'), 'distributor_id', $distributors),
        ]);
        $whole = (clone $base)->when($tab !== 'all', fn ($q) => $q->where('match_status', $tab));
        $filters = $filters->plus(Standard::facets(clone $whole, picks: ['status' => [__('core.list_filter.status'), 'status', 'sales_intel::message.status.']], by: 'created_by'));
        $filters->apply($base, $request);

        $sum = fn (?string $status) => (string) (clone $base)->when($status, fn ($q) => $q->where('match_status', $status))->sum('net_amount');
        $count = fn (?string $status) => (clone $base)->when($status, fn ($q) => $q->where('match_status', $status))->count();

        return view('sales_intel::collection.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'rows' => (clone $base)->with('distributor')->when($tab !== 'all', fn ($q) => $q->where('match_status', $tab))
                ->tap(fn ($q) => HeaderSort::offer($q, 'entry_date', null))->latest('entry_date')->latest('id')->paginate(PerPage::of())->withQueryString(),
            'counts' => ['all' => $count(null), 'claimed' => $count('claimed'), 'matched' => $count('matched'), 'unmatched' => $count('unmatched')],
            'sums' => ['all' => $sum(null), 'claimed' => $sum('claimed'), 'matched' => $sum('matched'), 'unmatched' => $sum('unmatched')],
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'distributors' => $distributors,
            'srs' => TeamMember::query()->where('position', 'sr')->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (TeamMember $m) => [$m->id => $m->name.' ('.$m->code.')'])->all(),
        ]);
    }

    /** নতুন জমা — লেখা আর জমা একসাথে (SR দাবি করেন; যাচাই আর মেলানো পরে) */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'distributor_id' => ['required', 'integer'],
            'sr_member_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999999999'],
            'method' => ['required', 'in:'.implode(',', EntryService::METHODS)],
            'reference' => ['nullable', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:120'],
        ]);

        $distributor = Distributor::query()->where('is_active', true)->findOrFail((int) $data['distributor_id']);
        $sr = ! empty($data['sr_member_id']) ? TeamMember::query()->where('position', 'sr')->findOrFail((int) $data['sr_member_id']) : null;

        $entry = $this->entries->save([
            'kind' => 'collection', 'mode' => 'value', 'entry_date' => (string) $data['entry_date'],
            'distributor_id' => $distributor->id, 'sr_member_id' => $sr?->id, 'source' => 'sr',
            'gross' => (string) $data['amount'], 'method' => $data['method'],
            'reference' => $data['reference'] ?? null, 'bank_name' => $data['bank_name'] ?? null,
        ], $request->user());
        $this->entries->submit($entry, $request->user());

        return redirect()->route('sales_intel.collections.index')->with('saved', __('sales_intel::message.collection_saved'));
    }

    public function match(Request $request, Entry $entry): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:matched,unmatched'], 'decision_note' => ['nullable', 'string', 'max:1000']]);

        $this->entries->match($entry, $request->user(), $data['outcome'] === 'matched', $data['decision_note'] ?? null);

        return back()->with('saved', __('sales_intel::message.match.'.$data['outcome']));
    }
}
