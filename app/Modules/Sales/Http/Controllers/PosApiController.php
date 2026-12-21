<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Accounts\Models\CashCount;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Services\CounterDesk;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ফোনের কাউন্টার — দোকানে ফোন হাতে বিক্রি (মালিক, ২০ ডিসেম্বর ২০২৬: "মোবাইল অ্যাপের নিজস্ব পর্দা নিজে করে ফেলো")।
 *
 * <p>⛔ নিজের কোনো হিসাব নেই: বিল পাকায় ওয়েবের একই [[PosService::checkout()]] — দাম ছাড়া সারি, IMEI, ঋণসীমা, টিল, খাতা,
 *   মজুদ সব পাহারা সেখানেই। ফোন কেবল সোজা বিক্রি পাঠায়: পণ্য, পরিমাণ, দর, IMEI, গ্রাহক (না দিলে হাঁটা গ্রাহক) আর টাকা
 *   (নগদ বা কোনো পদ্ধতিতে, ভাগ করে)। গিফট কার্ড, পয়েন্ট, বদলের ফোন, কিস্তি — ওয়েবের কাউন্টারে।
 * <p>⛔ কাউন্টার খোলা থাকলেই বিক্রি — Managio-র ওয়েব কাউন্টারের একই নিয়ম ([[PosController::index()]]): খোলা না থাকলে
 *   দিনশেষের নগদ গোনা মেলে না। ⓘ ক্রমিক আইডি বাইরে যায় না — কেবল public_id।
 */
final class PosApiController extends Controller
{
    public function __construct(
        private readonly PosService $pos,
        private readonly ShiftService $shifts,
        private readonly CounterDesk $desk,
    ) {}

    /**
     * ⭐ দিন শেষের হিসাব — নিজের খোলা কাউন্টারের এখনকার অবস্থা (মালিক, ২০ ডিসেম্বর ২০২৬)।
     *
     * <p>⛔ না-দেখে গোনা ওয়েবের মতোই: ড্রয়ারে কত থাকার কথা তা কেবল তত্ত্বাবধায়ক দেখেন ([[CounterDesk::SUPERVISE]],
     *   ওয়েবের X-এর একই নিয়ম), ক্যাশিয়ার দেখেন গোনার পরে। ⓘ পড়া কেবল — X-এর গোনা বাড়ে না ([[ShiftService::figures()]])।
     */
    public function day(Request $request): JsonResponse
    {
        $shift = $this->shifts->openFor((int) $request->user()->id);
        if ($shift === null) {
            return response()->json(['open' => false, 'notes' => CashCount::DENOMINATIONS]);
        }

        $figures = $this->shifts->figures($shift);
        $full = (bool) $request->user()?->can(CounterDesk::SUPERVISE);

        return response()->json([
            'open' => true,
            'till' => (string) ($shift->till?->name() ?? ''),
            'since' => $shift->opened_at?->format('d-m-Y H:i'),
            'bills' => (int) $figures['bills'],
            'notes' => CashCount::DENOMINATIONS,
            'full' => $full,
            ...($full ? [
                'opening' => (string) $figures['opening'],
                'cashIn' => (string) $figures['cash_in'],
                'cashOut' => (string) $figures['cash_out'],
                'expected' => (string) $figures['expected'],
            ] : []),
        ]);
    }

    /** কাউন্টার বন্ধ (Z) — নোট গুনে; ওয়েবের একই [[CounterDesk::close()]], নিজের খোলা শিফটেই। গোনার পরে পার্থক্য। */
    public function closeDay(Request $request): JsonResponse
    {
        $data = $request->validate([
            'notes' => ['required', 'array'],
            'notes.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'narration' => ['nullable', 'string', 'max:500'],
        ]);

        $shift = $this->shifts->openFor((int) $request->user()->id);
        if ($shift === null) {
            throw ValidationException::withMessages(['shift' => __('sales::counter.phone_shift_closed')]);
        }

        $closed = $this->desk->close($shift, $data['notes'], $data['narration'] ?? null);
        $figures = $this->shifts->figures($closed);

        return response()->json([
            'counted' => (string) $figures['counted'],
            'expected' => (string) $figures['expected'],
            'difference' => (string) $figures['difference'],
            'bills' => (int) $figures['bills'],
        ]);
    }

    /** কাউন্টারের যা লাগে — টাকা নেওয়ার পদ্ধতি, IMEI লাগে এমন পণ্য, কাউন্টার খোলা কি না */
    public function setup(Request $request): JsonResponse
    {
        $shift = $this->shifts->openFor((int) $request->user()->id);

        return response()->json([
            'shiftOpen' => $shift !== null,
            'methods' => PaymentMethod::query()->active()->orderBy('code')
                ->get(['id', 'public_id', 'code', 'name_en', 'name_bn', 'kind', 'needs_reference'])
                ->map(fn (PaymentMethod $m) => [
                    'id' => (string) $m->public_id,
                    'name' => app()->getLocale() === 'bn' && filled($m->name_bn) ? (string) $m->name_bn : (string) $m->name_en,
                    'kind' => (string) $m->kind,
                    'needsReference' => (bool) $m->needs_reference,
                ])->values(),
            'serialProducts' => Product::query()->where('track_serial', true)->pluck('public_id')->map(fn ($id) => (string) $id)->values(),
            'topProducts' => $this->topProducts(),
        ]);
    }

    /**
     * ⭐ বেশি বিক্রির পণ্য — ফোনের কাউন্টারের উপরের ছোট বোতাম (মালিক, ২০ ডিসেম্বর ২০২৬, নমুনা ২)।
     *
     * <p>এই শাখার গত ৩০ দিনের পাকা বিলে পরিমাণে সবচেয়ে বেশি ৮টা; ⓘ কেবল public_id — দাম, নাম ফোনের নিজের পণ্য-খাতা থেকে।
     *
     * @return list<string>
     */
    private function topProducts(): array
    {
        $ids = SalesInvoiceLine::query()
            ->whereNotNull('product_id')
            ->whereHas('invoice', fn ($q) => $q
                ->where('branch_id', CompanyContext::branchId())
                ->whereIn('status', DocumentStatus::POSTED)
                ->where('trx_date', '>=', now()->subDays(30)->toDateString()))
            ->groupBy('product_id')
            ->orderByRaw('SUM(qty) DESC')
            ->limit(8)
            ->pluck('product_id')
            ->all();

        if ($ids === []) {
            return [];
        }

        $public = Product::query()->whereIn('id', $ids)->pluck('public_id', 'id');

        return array_values(array_filter(array_map(fn ($id) => isset($public[$id]) ? (string) $public[$id] : null, $ids)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.rate' => ['required', 'numeric', 'gt:0'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.serials' => ['nullable', 'array', 'max:500'],
            'lines.*.serials.*' => ['string', 'max:80'],
            'payments' => ['required', 'array', 'min:1', 'max:5'],
            'payments.*.method' => ['nullable', 'uuid'],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        if ($this->shifts->openFor((int) $request->user()->id) === null) {
            throw ValidationException::withMessages(['shift' => __('sales::counter.phone_shift_closed')]);
        }

        $products = Product::query()->whereIn('public_id', array_column($data['lines'], 'product'))->pluck('id', 'public_id');
        $lines = [];
        foreach ($data['lines'] as $i => $line) {
            $id = $products[$line['product']] ?? null;
            if ($id === null) {
                throw ValidationException::withMessages(["lines.$i.product" => __('validation.exists', ['attribute' => 'product'])]);
            }
            $lines[] = [
                'product_id' => (int) $id,
                'qty' => (string) $line['qty'],
                'rate' => (string) $line['rate'],
                'discount' => (string) ($line['discount'] ?? '0'),
                'serials' => array_values((array) ($line['serials'] ?? [])),
            ];
        }

        $methods = PaymentMethod::query()->active()
            ->whereIn('public_id', array_filter(array_column($data['payments'], 'method')))->pluck('id', 'public_id');
        $payments = [];
        foreach ($data['payments'] as $i => $row) {
            $method = filled($row['method'] ?? null) ? ($methods[$row['method']] ?? null) : null;
            if (filled($row['method'] ?? null) && $method === null) {
                throw ValidationException::withMessages(["payments.$i.method" => __('validation.exists', ['attribute' => 'method'])]);
            }
            $payments[] = ['payment_method_id' => $method === null ? null : (int) $method, 'amount' => (string) $row['amount'], 'reference' => $row['reference'] ?? null];
        }

        $customerId = null;
        if (filled($data['customer'] ?? null)) {
            // ⓘ one customer by key — the phone's person must reach their branch (the walk-in, branchless, is reached by all)
            $found = Customer::findByPublicId((string) $data['customer']);
            $customerId = $found !== null && app(\App\Core\Services\DataScope::class)->allows($request->user(), \App\Models\UserDataScope::BRANCH,
                $found->branch_id === null ? null : (int) $found->branch_id) ? (int) $found->id : null;
            if ($customerId === null) {
                throw ValidationException::withMessages(['customer' => __('validation.exists', ['attribute' => 'customer'])]);
            }
        }

        $paid = '0';
        foreach ($payments as $row) {
            $paid = bcadd($paid, $row['amount'], 4);
        }

        $result = $this->pos->checkout([
            'customer_id' => $customerId === null ? null : (int) $customerId,
            'paid' => $paid,
            'payments' => count($payments) > 1 || $payments[0]['payment_method_id'] !== null ? $payments : null,
            'idempotency_key' => $data['idempotency_key'] ?? null,
            'rounding_amount' => '0',
            'lines' => $lines,
        ], $lines);

        $invoice = $result['invoice'];

        return response()->json([
            'id' => (string) $invoice->public_id,
            'no' => (string) $invoice->document_no,
            'total' => (string) $invoice->total,
            'paid' => $paid,
            'change' => (string) $result['change'],
        ], 201);
    }
}
