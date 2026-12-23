<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\Actor;
use App\Core\Support\DocumentStatus;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Restaurant\Models\OnlineChannel;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ অনলাইন অর্ডার সংযোগ — Foodpanda / Pathao Food / নিজের ওয়েব: চ্যানেলের খাতা, কমিশন %, কার নামে বিক্রি হয়।
 * ⓘ প্রতিটা চ্যানেলের পাশে গত ৩০ দিনের বিক্রি (চ্যানেলের গ্রাহক-খাতা ধরে, নিশ্চিত বিল) আর আনুমানিক কমিশন —
 *   মালিক দেখেন কোন চ্যানেল কত খায়। ⛔ কমিশনের দাখিলা এখানে নিজে বসে না (চ্যানেলের বিল আসলে খরচ হিসেবে)।
 * ⓘ চ্যানেলের API দিয়ে অর্ডার নিজে আসা পরের ধাপ — বাংলাদেশে Foodpanda/Pathao খোলা API দেয় না; আজ অর্ডার ট্যাবলেট থেকে কাউন্টারে তোলা হয়।
 */
class OnlineChannelController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.online.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        // ⭐ ABOS-এর তালিকার ছাঁচ — ধরন আর চালু ধরে গোনা ছাঁকনি ([[Panel::of()]])
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Modules\Restaurant\Support\RestaurantLists::choice('kind', __('restaurant::screen.on_kind'), collect(OnlineChannel::KINDS)->mapWithKeys(fn ($k) => [$k => __('restaurant::screen.on_kind_is.'.$k)])->all(), 'kind', 'blue', '◆'),
            \App\Modules\Restaurant\Support\RestaurantLists::yesNo('active', __('restaurant::screen.on_active'), 'is_active'),
        ]);
        $base = fn () => OnlineChannel::query()->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.$q.'%'));
        $listing = $base()->with('customer');
        $set->apply($listing, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($listing, $request, ['name' => fn ($w) => $w->orderByDesc('is_active')->orderBy('name'), 'recent' => fn ($w) => $w->orderByDesc('id')]);
        $channels = $listing->get();
        $ids = $channels->pluck('customer_id')->filter()->unique()->all();
        $sales = $this->netSales($ids, now()->subDays(30)->toDateString());

        return view('restaurant::online.index', ['menu' => $this->menu->forUser($request->user()), 'channels' => $channels, 'sales' => $sales,
            'sort' => $sort, 'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request)]);
    }

    /**
     * Each channel's last 30 days at NET sales - VAT out, returns out (CO, 19 Dec 2026: the platform's commission is on net
     * sales, IFRS 15). Per bill: lines' amount less their VAT, plus the bill's rounding, less its bill discount (the
     * [[\App\Modules\Sales\Reports\LineNetSale]] basis); less the posted returns (their line amount is already VAT-free).
     * The rows keep the shape the page reads: `bills` and `amount` per customer.
     *
     * @param  list<int>  $customerIds
     * @return \Illuminate\Support\Collection<int, object{bills: int, amount: string}>
     */
    private function netSales(array $customerIds, string $since): \Illuminate\Support\Collection
    {
        if ($customerIds === []) {
            return collect();
        }

        $bills = SalesInvoice::query()->whereIn('customer_id', $customerIds)->whereNull('cancelled_at')
            ->whereIn('status', DocumentStatus::POSTED)->where('trx_date', '>=', $since)
            ->get(['id', 'customer_id', 'rounding_amount', 'bill_discount']);
        $lines = $bills->isEmpty() ? collect() : SalesInvoiceLine::query()->whereIn('sales_invoice_id', $bills->pluck('id'))
            ->groupBy('sales_invoice_id')->selectRaw('sales_invoice_id, SUM(amount - tax) as net')->pluck('net', 'sales_invoice_id');

        $returns = SalesReturn::query()->whereIn('customer_id', $customerIds)->whereIn('status', DocumentStatus::POSTED)
            ->where('trx_date', '>=', $since)->get(['id', 'customer_id']);
        $returned = $returns->isEmpty() ? collect() : SalesReturnLine::query()->whereIn('sales_return_id', $returns->pluck('id'))
            ->groupBy('sales_return_id')->selectRaw('sales_return_id, SUM(amount) as back')->pluck('back', 'sales_return_id');

        $out = [];
        foreach ($bills as $bill) {
            $row = $out[(int) $bill->customer_id] ??= (object) ['bills' => 0, 'amount' => '0'];
            $net = bcsub(bcadd((string) ($lines[$bill->id] ?? '0'), (string) ($bill->rounding_amount ?? '0'), 4), (string) ($bill->bill_discount ?? '0'), 4);
            $row->bills++;
            $row->amount = bcadd($row->amount, $net, 4);
        }
        foreach ($returns as $return) {
            $row = $out[(int) $return->customer_id] ??= (object) ['bills' => 0, 'amount' => '0'];
            $row->amount = bcsub($row->amount, bcadd((string) ($returned[$return->id] ?? '0'), '0', 4), 4);
        }

        return collect($out);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new OnlineChannel(['kind' => 'foodpanda', 'is_active' => true, 'commission_pct' => 0]));
    }

    public function store(Request $request): RedirectResponse
    {
        OnlineChannel::query()->create([...$this->validated($request), 'created_by' => Actor::userId()]);

        return redirect()->route('restaurant.online.index')->with('saved', __('restaurant::message.saved'));
    }

    public function edit(Request $request, OnlineChannel $channel): View
    {
        return $this->form($request, $channel);
    }

    public function update(Request $request, OnlineChannel $channel): RedirectResponse
    {
        $channel->update($this->validated($request));

        return redirect()->route('restaurant.online.index')->with('saved', __('restaurant::message.saved'));
    }

    private function form(Request $request, OnlineChannel $channel): View
    {
        return view('restaurant::online.form', [
            'menu' => $this->menu->forUser($request->user()),
            'channel' => $channel,
            'customers' => Customer::query()->inViewedBranch()->where('is_active', true)->orderBy('name_en')->limit(2000)->get()
                ->map(fn (Customer $c) => ['id' => $c->id, 'label' => $c->name(), 'hint' => (string) $c->phone, 'find' => mb_strtolower($c->name().' '.$c->code)])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(OnlineChannel::KINDS)],
            'name' => ['required', 'string', 'max:120'],
            'store_ref' => ['nullable', 'string', 'max:80'],
            'commission_pct' => ['required', 'numeric', 'min:0', 'max:60'],
            'customer_id' => ['nullable', 'integer', Rule::in(Customer::query()->inViewedBranch()->pluck('id')->all())],
            'prep_minutes' => ['nullable', 'integer', 'min:1', 'max:240'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [...$data, 'is_active' => $request->boolean('is_active')];
    }
}
