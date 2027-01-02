<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Services\OnlineReturns;
use App\Modules\MasterData\Models\ReasonCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * অনলাইন ফেরত (RMA) — D5ক (21 Dec 2026)। দেখা `commerce.view`; চাওয়া, মানা/ফেরানো, মাল নেওয়া `commerce.return.manage`।
 */
final class ReturnController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly OnlineReturns $returns) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.return.manage', except: ['index', 'refund']),
            // ⓘ টাকা বাইরে যায় — অনলাইন টাকা ফেরতের একই আলাদা চাবি
            new Middleware('can:commerce.payment.refund', only: ['refund']),
        ];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([OnlineReturn::REQUESTED, OnlineReturn::APPROVED, OnlineReturn::RECEIVED, OnlineReturn::REJECTED])],
        ]);

        $rows = OnlineReturn::query()->with(['order.salesOrder', 'salesReturn', 'refund'])->whereIn('online_order_id', OnlineOrder::viewedIds())
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->latest('id')
            ->tap(Standard::on(dates: 'created_at', find: ['order.salesOrder', 'salesReturn']))->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        $products = \App\Modules\Inventory\Models\Product::query()
            ->whereKey($rows->getCollection()->flatMap(fn (OnlineReturn $r) => array_column($r->lines, 'product_id'))->unique()->all())
            ->get()->keyBy('id');

        return view('commerce::return.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'products' => $products,
            'filters' => $filters,
            'reasons' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->active()->orderBy('id')->get()
                ->mapWithKeys(fn (ReasonCode $r) => [$r->id => $r->name()])->all(),
            // ⓘ কেবল মানা অনুরোধে লাগে — মাল নেওয়ার সময় কোন বিলে বাঁধা
            'bills' => $rows->getCollection()->filter(fn (OnlineReturn $r) => $r->status === OnlineReturn::APPROVED && $r->order !== null)
                ->mapWithKeys(fn (OnlineReturn $r) => [$r->id => $this->returns->billsOf($r->order)
                    ->mapWithKeys(fn ($b) => [$b->id => $b->document_no.' · '.Money::format($b->total, 2)])->all()])->all(),
        ]);
    }

    /** ⓘ কর্মী ক্রেতার হয়ে চান (ফোনে বললে) — একই সীমা */
    public function store(Request $request, OnlineOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            // ⭐ পুরো কিট ফেরত (E3 ফাঁক)
            'kit' => ['nullable', 'array', 'max:20'],
            'kit.*' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $row = $this->returns->request($order, $this->lines($data['qty'] ?? []), $data['reason'], 'staff', $data['kit'] ?? []);

        return back()->with('saved', __('commerce::return.asked', ['no' => 'RMA-'.$row->id]));
    }

    public function decide(Request $request, OnlineReturn $return): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'answer' => [$request->input('decision') === 'reject' ? 'required' : 'nullable', 'string', 'max:500'],
        ]);

        $this->returns->decide($return, $data['decision'] === 'approve', $data['answer'] ?? null);

        return back()->with('saved', __('commerce::return.decided.'.$data['decision']));
    }

    public function receive(Request $request, OnlineReturn $return): RedirectResponse
    {
        $data = $request->validate([
            'sales_invoice_id' => ['required', 'integer'],
            'reason_code_id' => ['required', 'integer'],
        ]);

        $row = $this->returns->receive($return, (int) $data['sales_invoice_id'], (int) $data['reason_code_id']);

        return back()->with('saved', __('commerce::return.received', ['no' => $row->salesReturn?->document_no]));
    }

    /** ⭐ ফেরতের টাকা, একবারই ([[OnlineReturns::refund()]]) */
    public function refund(Request $request, OnlineReturn $return): RedirectResponse
    {
        $data = $request->validate(['refund_ref' => ['nullable', 'string', 'max:120']]);
        $refund = $this->returns->refund($return, $data['refund_ref'] ?? null);

        return back()->with('saved', $refund->needsPortalNumber() ? $refund->waitingWords()
            : __('commerce::return.refunded', ['amount' => Money::format($refund->amount, 2)]));
    }

    /**
     * @param  array<int|string, mixed>  $qty  product_id => qty
     * @return list<array{product_id: int, qty: string}>
     */
    public static function lines(array $qty): array
    {
        $out = [];

        foreach ($qty as $productId => $value) {
            $out[] = ['product_id' => (int) $productId, 'qty' => trim((string) $value)];
        }

        return $out;
    }
}
