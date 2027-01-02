<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\CounterSaleSources;
use App\Modules\Sales\Support\SalesOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ডিপোর যাচাই — হিসাবে অনুমোদিত DO-র তালিকা (বিক্রয়ের কাজের ধারা, ২ অক্টোবর ২০২৬, ধাপ ঙ)।
 *
 * ⭐ কাউন্টারের লোক বা ম্যানেজার সতর্কবার্তা দেখেন (মজুদ কম "অর্ডার কমান", দর লটের সাথে মেলে না, পরিমাণ বদলানো,
 * সীমার কাছে, লটের মেয়াদ — abos-86-এর `accounts_warnings`), তারপর "যাচাই করে বিক্রয়ে খুলুন" — সরাসরি বিক্রয়ের পাতা,
 * সারি আগে থেকে ভরা ([[DirectSaleController::create()]] `?source=do`)।
 *
 * ⓘ DeliveryOrder (abos-2c) আসার আগেও পাতাটা চলে — `class_exists`, আর তখন খালি তালিকায় কারণটা লেখা; মডেল এলে নিজে
 * থেকেই ভরে। ⛔ কোম্পানি আর শাখার দেয়াল মডেলের নিজের স্কোপে। চাবি কাউন্টারেরই — যিনি বেচেন তিনিই যাচাই করেন।
 */
final class DepotCheckController extends Controller implements HasMiddleware
{
    use GrandTotals;

    /** নাম লেখা, `use` নয় — ক্লাস দুইটা না থাকলেও এই ফাইল চলে */
    private const DELIVERY_ORDER = 'App\\Modules\\Sales\\Models\\DeliveryOrder';

    private const STATUS = 'App\\Modules\\Sales\\Support\\DeliveryOrderStatus';

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.challan.create')];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $ready = class_exists(self::DELIVERY_ORDER) && class_exists(self::STATUS);
        // ⭐ ছাঁকনি — তারিখ আর ডিপো, দুই তালিকাতেই একই (মালিকের অডিট, ২৫ নভেম্বর ২০২৬)
        $filters = Columns::set([
            Columns::between(__('sales::counter_source.column.date'), 'trx_date'),
            Columns::is('depot', __('sales::filter.depot'), 'branch_id',
                Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()),
        ]);
        $query = self::deliveryOrders($q);
        $held = self::heldOrders($q);

        /*
         * ⛔ দুই তালিকা দুই টেবিলের — প্রতিটার ঘর নিজের কলামে বসে (এক সেট দুটোতে বসালে অন্য টেবিলের কলাম খুঁজে পাতা ভাঙত)।
         * ⓘ চাবির নাম এক, তাই একবার বাছলে দুই তালিকাই ছাঁকা হয়। অবস্থার ঘর কেবল DO-র; সেটা বাছলে আদেশের তালিকা খালি।
         */
        $common = ['of' => ['customer_id', 'warehouse_id'], 'by' => 'created_by', 'money' => 'total'];
        $heldFilters = $filters->plus(Standard::facets(self::heldOrders($q), ...$common));
        $doFilters = $query === null ? null
            : $filters->plus(Standard::facets($query, ...$common, picks: ['status' => [__('core.list_filter.status'), 'status', 'sales::delivery_order.status.']]));
        // ⓘ প্যানেলের নাম আর গোনা যে তালিকায় সারি আছে তার — খোলা DO না থাকলে আদেশের
        $byOrders = $query === null || $doFilters === null || (clone $query)->doesntExist();
        $doFilters?->apply($query, $request);

        $heldFilters->apply($held, $request);
        $held->when(! $byOrders && $request->filled('status'), fn ($w) => $w->whereRaw('1 = 0'));

        return view('sales::depot_check.index', [
            'menu' => $this->menu->forUser($request->user()),
            'orders' => $query === null
                ? new LengthAwarePaginator([], 0, 50)
                : (clone $query)->with(['customer.location.parent', 'customer.branch', 'lines'])->tap(fn ($q) => ListSort::apply($q, $request, ['oldest' => ['id', 'asc'], 'newest' => ['id', 'desc']]))->paginate(PerPage::of())->withQueryString(),
            // ⓘ সর্বমোট — গোটা ছাঁকা তালিকার, সব পাতার ([[GrandTotals]])
            'grand' => $query === null ? [] : $this->grandTotals($query, ['total' => 't.total']),
            'ready' => $ready,
            'filters' => $byOrders || $doFilters === null
                ? Panel::of($heldFilters, fn () => self::heldOrders($q), $request)
                : Panel::of($doFilters, fn () => self::deliveryOrders($q) ?? self::heldOrders($q), $request),

            /*
             * ⭐ বিক্রয় আদেশও — নতুন ধারার সংরক্ষিত আদেশ, যার চালান এখনো পুরো হয়নি (নকশা "DO বিক্রয় আদেশে মেশানো", ধাপ ৬)।
             * ⓘ খোলা DO নিজের নম্বরে শেষ হয়, তাই দুই তালিকা পাশাপাশি; আংশিক চালানের পরে আদেশ আবার এখানে আসে।
             */
            'salesOrders' => $held
                ->paginate(PerPage::of(), pageName: 'orders_page')
                ->withQueryString(),
        ]);
    }

    /**
     * ডিপোর যাচাইয়ের অপেক্ষায় DO — হিসাবের অনুমোদন পেয়েছে বা যাচাই চলছে; নম্বর বা দোকানের নাম/কোডে খোঁজা।
     * ⓘ ওয়েবের পাতা আর ফোনের দরজা ([[SalesDeskApiController::depotCheck()]]) এক প্রশ্নেই পড়ে। DO মডিউল না থাকলে `null`।
     */
    public static function deliveryOrders(string $q): ?Builder
    {
        $model = self::DELIVERY_ORDER;

        if (! class_exists($model) || ! class_exists(self::STATUS)) {
            return null;
        }

        return $model::query()
            ->whereIn('status', [constant(self::STATUS.'::ACCOUNTS_APPROVED'), constant(self::STATUS.'::DEPOT_CHECK')])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('document_no', 'like', '%'.$q.'%')
                // ⭐ গ্রাহকের নিজের খোঁজার নিয়ম — নাম, মোবাইল, ঠিকানা, পয়েন্ট (মালিক, ২৩ নভেম্বর ২০২৬; [[PartySearch]])
                ->orWhereHas('customer', fn ($c) => $c->search($q))));
    }

    /**
     * ⭐ বিক্রয় আদেশও — নতুন ধারার সংরক্ষিত আদেশ, যার চালান এখনো পুরো হয়নি (নকশা "DO বিক্রয় আদেশে মেশানো", ধাপ ৬)।
     * ⓘ খোলা DO নিজের নম্বরে শেষ হয়, তাই দুই তালিকা পাশাপাশি; আংশিক চালানের পরে আদেশ আবার এখানে আসে।
     */
    public static function heldOrders(string $q): Builder
    {
        return SalesOrder::query()
            ->where('status', SalesOrderStatus::CONFIRMED)
            ->where('hold_mode', SalesOrderStatus::HOLD_HOLDS)
            ->where('delivery_status', '<>', SalesOrderStatus::FULL)
            ->when($q !== '', fn ($query) => $query->search($q))
            ->with(['customer', 'lines'])
            ->orderBy('id');
    }

    /**
     * ⭐ "যাচাই করে বিক্রয়ে খুলুন" — POST, কারণ এটা অবস্থা বদলায় (সমন্বয়ক, ৩ অক্টোবর ২০২৬: GET কিছু বদলায় না)।
     *
     * ⓘ উৎস খোঁজা (⛔ না পেলে ৪০৪ — দেয়াল মডেলের নিজের স্কোপে) → এক লেনদেনে, তালা দিয়ে: "খোলার মতো?" আর ডিপো
     * যাচাইয়ে তোলা ([[CounterSaleSource::enterDepotCheck()]]) → সরাসরি বিক্রয়ের পাতা, সারি ভরা। খোলার মতো না হলে
     * তালিকায় ফেরে, কারণসহ।
     */
    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'max:16'],
            'source_id' => ['required', 'integer', 'min:1'],
        ]);

        $source = app(CounterSaleSources::class)->find($data['source'], (int) $data['source_id']);

        abort_if($source === null, 404);

        try {
            DB::transaction(function () use ($source): void {
                $source->assertReadyForCounter();
                $source->enterDepotCheck();
            });
        } catch (ValidationException $e) {
            return redirect()->route('sales.direct.depot_check')->withErrors($e->errors());
        }

        return redirect()->route('sales.direct.create', ['source' => $data['source'], 'source_id' => (int) $data['source_id']]);
    }

    /**
     * সতর্কবার্তার এক লাইন — abos-86-এর ধরন ধরে ({kind, line_id, …}); অচেনা ধরন হলে নামটাই।
     *
     * @param  array<string, mixed>  $warning
     */
    public static function warningText(array $warning): string
    {
        $kind = (string) ($warning['kind'] ?? '');
        $known = ['stock_short', 'rate_vs_lot', 'qty_changed', 'limit_near', 'lot_expiring'];
        $values = array_map(
            fn ($v) => is_scalar($v) ? (string) $v : '',
            array_filter($warning, fn ($k) => $k !== 'kind', ARRAY_FILTER_USE_KEY),
        );

        return in_array($kind, $known, true)
            ? __('sales::counter_source.warning.'.$kind, $values)
            : __('sales::counter_source.warning.other', ['kind' => $kind]);
    }
}
