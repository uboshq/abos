<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\Inventory\Models\Product;
use App\Modules\Purchase\Http\Requests\DirectPurchaseRules;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ফোনের কেনার কাউন্টার — দোকানে মাল এলে ফোনে বিল (মালিক, ২০ ডিসেম্বর ২০২৬: "মোবাইল অ্যাপের নিজস্ব পর্দা")।
 *
 * <p>⛔ নিজের কোনো নিয়ম নেই: যাচাই ওয়েবের একই [[DirectPurchaseRules::store()]], টাকার খাতের পাহারা [[MoneyAccountRule]], বিল
 *   পাকায় [[DirectPurchaseService::complete()]] — অনুমোদন, মজুদ, খাতা, IMEI সব সেখানে। বিলটা রিটেইলের "সরাসরি ক্রয়"-এর
 *   তালিকায় যায় (`entry_channel` = store_counter, ওয়েবের দোকান-কাউন্টারের মতো)। ⓘ বাইরে কেবল public_id।
 */
final class PurchaseCounterApiController extends Controller
{
    public function __construct(private readonly DirectPurchaseService $purchases) {}

    public function setup(): JsonResponse
    {
        $accounts = app(DirectPurchaseController::class)->moneyAccounts();

        return response()->json([
            'suppliers' => Supplier::query()->inViewedBranch()->active()->forPurchasing()->orderBy('name_en')->limit(2000)->get()
                ->map(fn (Supplier $s) => ['id' => (string) $s->public_id, 'name' => $s->name()])->values(),
            'moneyAccounts' => $accounts->map(fn (Account $a) => [
                'id' => (string) $a->public_id,
                'name' => $a->name(),
                'cash' => $a->isCash(),
            ])->values(),
            'serialProducts' => Product::query()->where('track_serial', true)->get(['public_id', 'serial_kind'])
                ->map(fn (Product $p) => ['id' => (string) $p->public_id, 'kind' => $p->usesSerialOnly() ? 'serial' : 'imei'])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $in = $request->validate([
            'supplier' => ['required', 'uuid'],
            'bill_no' => ['nullable', 'string', 'max:32'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.product' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'numeric'],
            'lines.*.rate' => ['required', 'numeric'],
            'lines.*.sales_price' => ['required', 'numeric'],
            'lines.*.serials' => ['nullable', 'array', 'max:5000'],
            'lines.*.serials.*' => ['string', 'max:80'],
            'paid_now' => ['nullable', 'numeric', 'min:0'],
            'paid_from' => ['nullable', 'uuid'],
        ]);

        $products = Product::query()->whereIn('public_id', array_column($in['lines'], 'product'))->get(['id', 'public_id', 'track_serial', 'serial_kind'])->keyBy('public_id');
        $lines = [];
        foreach ($in['lines'] as $i => $line) {
            $product = $products->get($line['product']);
            if ($product === null) {
                throw ValidationException::withMessages(["lines.$i.product" => __('validation.exists', ['attribute' => 'product'])]);
            }
            $serials = array_values(array_filter(array_map('trim', (array) ($line['serials'] ?? [])), fn ($s) => $s !== ''));
            $lines[] = [
                'product_id' => (int) $product->id,
                'qty' => (string) $line['qty'],
                'rate' => (string) $line['rate'],
                'sales_price' => (string) $line['sales_price'],
                // ⓘ ওয়েবের পর্দার মতোই এক ঘরে, লাইনে লাইনে
                ...($serials === [] ? [] : ['serials' => implode("\n", $serials), 'serial_kind' => $product->usesSerialOnly() ? 'serial' : 'imei']),
            ];
        }

        $paid = (string) ($in['paid_now'] ?? '0');
        $data = [
            'supplier_id' => $this->supplierInReach((string) $in['supplier'], $request),
            'bill_no' => $in['bill_no'] ?? null,
            'payment_term' => bccomp($paid, '0', 4) > 0 ? 'cash' : 'credit',
            'paid_now' => $paid,
            'paid_from_account_id' => filled($in['paid_from'] ?? null) ? Account::query()->where('public_id', $in['paid_from'])->value('id') : null,
            'lines' => $lines,
        ];

        // ⛔ ওয়েবের হুবহু নিয়ম — সরবরাহকারী এই কোম্পানির, দর/বিক্রয়মূল্য শূন্যের বেশি, নম্বর ঠিক
        $data = Validator::make($data, DirectPurchaseRules::store((int) CompanyContext::id(), $data), DirectPurchaseRules::messages())->validate();
        if (filled($data['paid_from_account_id'] ?? null)) {
            app(MoneyAccountRule::class)->assert((int) $data['paid_from_account_id'], field: 'paid_from');
        }
        $data['document_no'] = $data['bill_no'] ?? null;
        $data['entry_channel'] = 'store_counter';

        try {
            $result = $this->purchases->complete($data, $data['lines']);
        } catch (HeldForApproval $held) {
            return response()->json([
                'held' => true,
                'no' => (string) $held->document->getAttribute('document_no'),
                'message' => collect($held->errors())->flatten()->first(),
            ], 202);
        }

        $bill = $result['bill'];

        return response()->json([
            'held' => false,
            'id' => (string) $bill->public_id,
            'no' => (string) $bill->document_no,
            'total' => (string) $bill->total,
        ], 201);
    }

    /** ⓘ one supplier by key — the phone's person must reach its branch (a branchless supplier is reached by all) */
    private function supplierInReach(string $publicId, Request $request): ?int
    {
        $found = Supplier::findByPublicId($publicId);

        return $found !== null && app(\App\Core\Services\DataScope::class)->allows($request->user(), \App\Models\UserDataScope::BRANCH,
            $found->branch_id === null ? null : (int) $found->branch_id) ? (int) $found->id : null;
    }
}
