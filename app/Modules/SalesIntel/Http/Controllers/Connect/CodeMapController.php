<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\CodeMap;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Services\Connect\CodeBook;
use App\Modules\SalesIntel\Services\Connect\CodeSheet;
use App\Modules\SalesIntel\Services\Connect\WaitingEntries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ কোড মেলানো — নমুনা v6-এর পর্দা ২৫ (মালিক, ৭ ডিসেম্বর ২০২৬: অন্য কোম্পানির সফটওয়্যার থেকে সংযোগ)।
 *
 * ⓘ একটা চাবি বাছা থাকে (একটা বাইরের সফটওয়্যার); ট্যাব — ডিস্ট্রিবিউটর, SR, দোকান, পণ্য, আর "অপেক্ষার এন্ট্রি"।
 * ⓘ চাবি বানানো/বাতিলের একই মানুষ (`sales_intel.settings.manage`) — নতুন অনুমতি যোগ হয়নি।
 * ⛔ পাকা করার পরেই অপেক্ষার এন্ট্রিগুলো আবার দেখা হয় ([[WaitingEntries::retry()]]) — সব কোড চেনা হলে পুরোটা ঢোকে।
 */
final class CodeMapController implements HasMiddleware
{
    public const TABS = ['distributor', 'sr', 'outlet', 'product', 'waiting'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CodeBook $codes,
        private readonly WaitingEntries $waiting,
        private readonly CodeSheet $sheets,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.settings.manage')];
    }

    public function index(Request $request): View
    {
        $keys = ApiKey::query()->whereNull('revoked_at')->orderBy('name')->get(['id', 'name', 'last_four', 'distributor_id']);
        $key = $keys->firstWhere('id', (int) $request->query('key')) ?? $keys->first();
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'sr';

        $counts = $key === null ? collect() : CodeMap::query()->where('api_key_id', $key->id)->groupBy('kind')
            ->select('kind', DB::raw('count(*) as total'), DB::raw('sum(case when our_id is not null then 1 else 0 end) as mapped'),
                DB::raw('sum(case when our_id is null and suggested_id is not null then 1 else 0 end) as suggested'))
            ->get()->keyBy('kind');
        $waitingCount = $key === null ? 0 : WaitingEntry::query()->where('api_key_id', $key->id)->where('status', 'waiting')->count();

        $term = trim(PhoneInput::text($request, 'q')) ?: null;
        $rows = null;
        $choices = [];
        // ⭐ ছাঁকনি — কোডের ট্যাবে অবস্থা; অপেক্ষার ট্যাবে অবস্থা, ধরন আর তারিখ (মালিক, ৩০ ডিসেম্বর ২০২৬)
        $filters = $tab === 'waiting'
            ? Columns::set([
                Columns::is('state', (string) __('sales_intel::connect.codes.w_status'), 'status', self::words('sales_intel::connect.codes.w_state', ['waiting', 'landed', 'dropped'])),
                Columns::between((string) __('sales_intel::connect.codes.w_date'), 'entry_date'),
            ])
            : Columns::set([new ChoiceFacet('state', (string) __('sales_intel::field.status'), [
                'mapped' => ['label' => (string) __('sales_intel::connect.codes.state.mapped'), 'apply' => fn (Builder $q) => $q->whereNotNull('our_id')],
                'suggested' => ['label' => (string) __('sales_intel::connect.codes.state.suggested'), 'apply' => fn (Builder $q) => $q->whereNull('our_id')->whereNotNull('suggested_id')],
                'manual' => ['label' => (string) __('sales_intel::connect.codes.state.manual'), 'apply' => fn (Builder $q) => $q->whereNull('our_id')->whereNull('suggested_id')],
            ])]);
        $whole = $tab === 'waiting'
            ? WaitingEntry::query()->where('api_key_id', $key?->id)->when($term, fn ($q, $t) => $q->where('idempotency_key', 'like', "%{$t}%"))
            : CodeMap::query()->where('api_key_id', $key?->id)->where('kind', $tab)
                ->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('their_code', 'like', "%{$t}%")->orWhere('hint_name', 'like', "%{$t}%")));
        $list = clone $whole;
        $filters->apply($list, $request);
        if ($key !== null && $tab !== 'waiting') {
            // ⓘ মূল ক্রম: যা বাকি আগে (হাতে বাছুন, তারপর প্রস্তাব, শেষে মেলানো); বারের ক্রম বাছলে সেটা
            $rows = $list->orderByRaw('our_id is not null')->orderByRaw('suggested_id is null')->orderBy('their_code')
                ->when($request->filled('sort'), fn ($q) => ListSort::apply($q, $request, ['code' => ['their_code', 'asc'], 'newest' => ['id', 'desc']]))
                ->paginate(PerPage::of())->withQueryString();
            $choices = $this->choices($key, $tab);
        }
        $waitingRows = $key !== null && $tab === 'waiting'
            ? $list->orderByRaw("status <> 'waiting'")->latest('id')
                ->when($request->filled('sort'), fn ($q) => ListSort::apply($q, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']]))
                ->paginate(PerPage::of())->withQueryString()
            : null;

        return view('sales_intel::connect.codes.index', [
            'menu' => $this->menu->forUser($request->user()),
            'keys' => $keys,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'key' => $key,
            'tab' => $tab,
            'counts' => $counts,
            'waitingCount' => $waitingCount,
            'rows' => $rows,
            'choices' => $choices,
            'waitingRows' => $waitingRows,
            'q' => $term,
        ]);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private static function words(string $lang, array $keys): array
    {
        return array_combine($keys, array_map(fn (string $k): string => (string) __($lang.'.'.$k), $keys));
    }

    public function map(Request $request, CodeMap $code): RedirectResponse
    {
        $data = $request->validate(['our_id' => ['required', 'integer']]);
        abort_if($code->isMapped(), 409);
        $this->codes->map($code, (int) $data['our_id'], (int) $request->user()->id);
        $done = $this->waiting->retry($code->key);

        return $this->back($code->key, $code->kind)->with('saved', __('sales_intel::connect.codes.mapped', [
            'code' => $code->their_code, 'landed' => $done['landed'], 'waiting' => $done['waiting'],
        ]));
    }

    /** "প্রস্তাবগুলো পাকা" — এই চাবির এই ট্যাবের প্রস্তাবিত সব সারি, একবারে */
    public function accept(Request $request, ApiKey $key): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(CodeMap::KINDS)]]);
        $rows = CodeMap::query()->where('api_key_id', $key->id)->where('kind', $data['kind'])
            ->whereNull('our_id')->whereNotNull('suggested_id')->get();
        DB::transaction(function () use ($rows, $request): void {
            foreach ($rows as $row) {
                $this->codes->map($row, (int) $row->suggested_id, (int) $request->user()->id);
            }
        });
        $done = $this->waiting->retry($key);

        return $this->back($key, $data['kind'])->with('saved', __('sales_intel::connect.codes.accepted', [
            'n' => $rows->count(), 'landed' => $done['landed'], 'waiting' => $done['waiting'],
        ]));
    }

    public function drop(Request $request, WaitingEntry $entry): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->waiting->drop($entry, $data['reason'], (int) $request->user()->id);

        return $this->back($entry->key, 'waiting')->with('saved', __('sales_intel::connect.codes.dropped'));
    }

    /** ⭐ কোড Excel-এ মেলানো (পর্দা ২৫ "⤓ Excel-এ মেলান") — এই চাবির এক রকমের সব কোড, CSV ([[CodeSheet]]) */
    public function sheet(ApiKey $key, string $kind): StreamedResponse
    {
        abort_unless(in_array($kind, CodeMap::KINDS, true), 404);
        $csv = $this->sheets->export($key, $kind);

        return response()->streamDownload(fn () => print ($csv), 'abos-si-codes-'.$key->id.'-'.$kind.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ভরা শিট তোলা — একটা ভুল সারিতে কিছুই বসে না; বসলে অপেক্ষার এন্ট্রিগুলো আবার দেখা হয় */
    public function upload(Request $request, ApiKey $key): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(CodeMap::KINDS)],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $done = $this->sheets->import($key, (string) $data['kind'], (string) $file->getRealPath(), (int) $request->user()->id);
        $retry = $done['mapped'] > 0 ? $this->waiting->retry($key) : ['landed' => 0, 'waiting' => 0];

        return $this->back($key, (string) $data['kind'])->with('saved', __('sales_intel::connect.codes.sheet.done', $done + $retry));
    }

    /** @return array<int, string> আমাদের যে সারিগুলোর মধ্যে বাছা যায় — "কোড · নাম" */
    private function choices(ApiKey $key, string $kind): array
    {
        return $this->codes->candidates($key, $kind)->orderBy('code')->limit(5000)->get()
            ->mapWithKeys(fn (Model $m) => [(int) $m->getKey() => $m->getAttribute('code').' · '.self::nameOf($m)])
            ->all();
    }

    /**
     * ⛔ পণ্যের `name` কলাম নেই, আছে `name()` মেথড — তখন `getAttribute('name')` মেথডটাকে সম্পর্ক ভেবে ডাকে আর LogicException ছোড়ে
     *   ("Product::name must return a relationship instance"): কোড মেলানোর পণ্যের ট্যাব ৫০০ দিত (ডেমো gate, ১০ ডিসেম্বর ২০২৬, abos-82)।
     *   তাই আগে কলাম, তারপর মডেলের নিজের নামের মেথড, শেষে name_bn/name_en।
     */
    private static function nameOf(Model $m): string
    {
        if (array_key_exists('name', $m->getAttributes())) {
            return (string) $m->getAttribute('name');
        }

        if (method_exists($m, 'name')) {
            return (string) $m->name();
        }

        return (string) ($m->getAttribute('name_bn') ?? $m->getAttribute('name_en') ?? '');
    }

    private function back(ApiKey $key, string $tab): RedirectResponse
    {
        return redirect()->route('sales_intel.connect.codes', ['key' => $key->id, 'tab' => $tab]);
    }
}
