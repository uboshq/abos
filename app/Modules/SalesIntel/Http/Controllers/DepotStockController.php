<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\StockCount;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ ডিপোর মজুদ দেখা — পরিকল্পনার গ-৫-এর বাকি অর্ধেক (নমুনা v6-এর পর্দা ২৪: "ডিপোর মজুদ · দেখবেন: NSM · দিনশেষে পণ্য ধরে কত আছে")।
 *
 * ⓘ মজুদ আসে বাইরের সফটওয়্যার থেকে (`POST /ext/stock`, [[StockCounts]])। এতদিন জমা হত, কিন্তু কোথাও দেখা যেত না।
 * ⓘ ডিফল্টে প্রতিটা ডিপোর শেষ পাঠানো দিনের ছবি (ডিপো ধরে আলাদা দিন হতে পারে — "কবে" কলামে লেখা); `on` দিলে কেবল সেই দিনের।
 * ⓘ পরিমাণ এককে (পিস/প্যাক) — আলাদা পণ্যের পরিমাণ যোগ করা অর্থহীন, তাই মোটে কেবল সারির গোনা।
 * ⓘ চাবি `sales_intel.report` — অন্য রিপোর্টের মতোই (NSM, RSM, AM)।
 */
final class DepotStockController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.report')];
    }

    public function index(Request $request): View
    {
        $on = self::day($request->query('on'));
        $term = trim(PhoneInput::text($request, 'q')) ?: null;

        $query = StockCount::query()
            ->join('si_distributors', 'si_distributors.id', '=', 'si_stock_counts.distributor_id')
            ->join('inv_products', 'inv_products.id', '=', 'si_stock_counts.product_id')
            ->select('si_stock_counts.*', 'si_distributors.name as distributor_name', 'si_distributors.code as distributor_code',
                'inv_products.code as product_code', 'inv_products.name_en as product_en', 'inv_products.name_bn as product_bn');

        if ($on !== null) {
            $query->whereDate('si_stock_counts.as_of', $on->toDateString());
        } else {
            // ⓘ প্রতিটা ডিপোর শেষ দিন — একই কোম্পানির ঘরের ভিতরে (StockCount-এর কোম্পানির দেয়াল উপ-প্রশ্নেও)
            $latest = StockCount::query()->selectRaw('distributor_id, MAX(as_of) as last_as_of')->groupBy('distributor_id');
            $query->joinSub($latest, 'last_day', fn ($j) => $j->on('last_day.distributor_id', '=', 'si_stock_counts.distributor_id')
                ->on('last_day.last_as_of', '=', 'si_stock_counts.as_of'));
        }

        $query->when($term, fn ($q) => $q->where(fn ($w) => $w->where('si_distributors.name', 'like', "%{$term}%")
            ->orWhere('si_distributors.code', 'like', "%{$term}%")
            ->orWhere('inv_products.code', 'like', "%{$term}%")
            ->orWhere('inv_products.name_en', 'like', "%{$term}%")
            ->orWhere('inv_products.name_bn', 'like', "%{$term}%")));

        // ⭐ ছাঁকনি — দিনটা আগের চাবিতেই (`on`), সাথে ডিপো
        $filters = Columns::set([
            Facets::day('on', (string) __('sales_intel::stock.pick_day')),
            Columns::is('dealer', (string) __('sales_intel::field.distributor'), 'si_stock_counts.distributor_id',
                Distributor::query()->orderBy('code')->get()->mapWithKeys(fn (Distributor $d) => [$d->id => $d->code.' · '.$d->name])->all()),
        ]);
        $whole = clone $query;
        $filters->apply($query, $request);

        $rows = $query->orderBy('si_distributors.name')->orderBy('inv_products.code')->orderBy('si_stock_counts.id')
            ->paginate(PerPage::of())->withQueryString();

        return view('sales_intel::stock.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'on' => $on,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $term,
        ]);
    }

    /** ⓘ ভুল বা ভবিষ্যতের তারিখ = কোনো তারিখ নয় (শেষ দিনের ছবি) — পাতা কখনো ভাঙে না */
    public static function day(mixed $value): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            $day = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
        if (! $day instanceof Carbon || $day->format('Y-m-d') !== $value || $day->isAfter(now()->startOfDay())) {
            return null;
        }

        return $day;
    }
}
