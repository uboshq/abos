<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\HeaderSort;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Services\CardSettlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * অনলাইনে নেওয়া টাকা — তালিকা আর গেটওয়ের settlement-এর সাথে মিলানো (D3-২, 17 Dec 2026)।
 *
 * ⓘ তালিকা: প্রতিটা চেষ্টা, ফেরত, খাতায় উঠেছে কি না, আর গেটওয়ে ধরে মোট — হিসাব বন্ধ থাকলে এটাই কমার্সের আদায়ের খাতা।
 * ⛔ এক ইঞ্জিন: মিলানো আর settlement কাগজ কাউন্টারের কার্ডের হুবহু ([[CardSettlements::match()]], [[CardSettlements::submit()]]) —
 *    গেটওয়ের রিপোর্টের লাইন (লেনদেনের নম্বর, অঙ্ক) পেস্ট করলে মেলে; মেলা রসিদগুলো এক কাগজে, সইয়ে clearing থেকে ব্যাংকে।
 */
final class PaymentController extends Controller implements HasMiddleware
{
    use GrandTotals;

    /** ⓘ এক পেস্টে সর্বোচ্চ লাইন — কাগজের নিজের সীমার সমান */
    private const MAX_PASTE = CardSettlements::MAX_LINES;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view', only: ['index']),
            new Middleware('can:commerce.payment.reconcile', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'gateway' => ['nullable', Rule::in(OnlinePayments::DRIVERS)],
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = OnlinePayment::query()->whereIn('online_order_id', OnlineOrder::viewedIds())
            ->when($filters['gateway'] ?? null, fn ($q, $g) => $q->where('gateway', $g))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            // ⓘ মোটের আগে — উপরের মোট আর নিচের তালিকা একই খোঁজার
            ->tap(fn ($q) => FindBox::offer($q, ['tran_id', 'gateway_ref', 'order.salesOrder']));

        // ⓘ গেটওয়ে ধরে মোট — পাওয়া (ফেরতসহ), ফেরত, নিট, আর খাতায় না-ওঠা কয়টা
        $totals = (clone $query)->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
            ->selectRaw('gateway, COUNT(*) as n, SUM(amount) as taken, SUM(refunded_amount) as back, SUM(CASE WHEN receipt_voucher_id IS NULL THEN 1 ELSE 0 END) as not_booked')
            ->groupBy('gateway')->orderBy('gateway')->get();

        // ⭐ সর্বমোট — গোটা ছাঁকা তালিকার নেওয়া টাকা (সফল বা পরে ফেরত হওয়া চেষ্টা) আর ফেরত ([[GrandTotals]]; ba1 লাল, CO 20 Dec 2026)
        $grand = $this->grandTotals(clone $query, [
            'amount' => "CASE WHEN t.status IN ('".PaymentStatus::PAID->value."', '".PaymentStatus::REFUNDED->value."') THEN t.amount ELSE 0 END",
            'refunded' => 'COALESCE(t.refunded_amount, 0)',
        ]);

        return view('commerce::payment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => $filters,
            'totals' => $totals,
            'grand' => $grand,
            'payments' => $query->with('order.salesOrder')->latest('id')->tap(fn ($q) => HeaderSort::offer($q, 'created_at', 'amount'))->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'canReconcile' => $request->user()?->can('commerce.payment.reconcile') ?? false,
        ]);
    }

    /** ⓘ ধাপ ১ — পদ্ধতি বাছাই আর গেটওয়ের রিপোর্ট পেস্ট; ধাপ ২ — মিলের ফল ([[compare()]]) */
    public function settle(Request $request): View
    {
        return view('commerce::payment.settle', [
            'menu' => $this->menu->forUser($request->user()),
            'methods' => $this->methods()->mapWithKeys(fn (PaymentMethod $m) => [$m->id => $m->code.' · '.$m->name()])->all(),
            'result' => null,
            'refunds' => collect(),
            'method' => null,
            'lines' => [],
        ]);
    }

    public function compare(Request $request, CardSettlements $settlements): View
    {
        $data = $request->validate([
            'payment_method_id' => ['required', 'integer', Rule::in($this->methods()->pluck('id')->all())],
            'report' => ['required', 'string', 'max:200000'],
        ]);

        $method = PaymentMethod::query()->findOrFail($data['payment_method_id']);
        $lines = $this->lines((string) $data['report']);
        $result = $settlements->match($method, $lines);

        return view('commerce::payment.settle', [
            'menu' => $this->menu->forUser($request->user()),
            'methods' => $this->methods()->mapWithKeys(fn (PaymentMethod $m) => [$m->id => $m->code.' · '.$m->name()])->all(),
            'result' => $result,
            // ⭐ গ্যাপ ৬৮ — মেলা রসিদের টাকায় গেটওয়ের লেখা ফি যোগ করে আগে থেকে বসানো (বদলানো যায়)
            'expectedFee' => $this->expectedFee(array_map(fn (array $r) => (int) $r['receipt']->id, $result['matched'])),
            // ⭐ এই দিনের ফেরত — গেটওয়ে কেটে রেখেছে, কাগজে নিট থেকে বাদ (CO-র সিদ্ধান্ত ক, 17 Dec 2026)
            'refunds' => $settlements->waitingRefunds($method),
            'method' => $method,
            'lines' => $lines,
            'report' => $data['report'],
        ]);
    }

    /**
     * ⭐ গ্যাপ ৬৮ — এই রসিদগুলোর অনলাইন টাকায় লেখা গেটওয়ের ফির যোগফল, আর কয়টায় ফি জানা।
     * ⓘ কাউন্টারের কার্ড রসিদে লেখা ফি নেই — ওগুলো শূন্য ধরে, কর্মী নিজে যোগ করেন।
     *
     * @param  list<int>  $receiptIds
     * @return array{0:string,1:int}
     */
    private function expectedFee(array $receiptIds): array
    {
        $rows = $receiptIds === [] ? collect() : OnlinePayment::query()->whereIn('receipt_voucher_id', $receiptIds)->whereNotNull('gateway_fee')->get(['gateway_fee']);
        $sum = $rows->reduce(fn (string $carry, OnlinePayment $p) => bcadd($carry, (string) $p->gateway_fee, 4), '0');

        return [Money::round($sum, 2), $rows->count()];
    }

    /** ⓘ ধাপ ৩ — মেলা রসিদগুলো এক settlement কাগজে; সই বা সরাসরি খাতায় — কাউন্টারের কার্ডের একই নিয়মে */
    public function submit(Request $request, CardSettlements $settlements): RedirectResponse
    {
        $data = $request->validate([
            'payment_method_id' => ['required', 'integer', Rule::in($this->methods()->pluck('id')->all())],
            'receipts' => ['required', 'array', 'max:'.self::MAX_PASTE],
            'receipts.*' => ['integer'],
            'refunds' => ['nullable', 'array', 'max:'.self::MAX_PASTE],
            'refunds.*' => ['integer'],
            'fee' => ['nullable', 'numeric', 'min:0'],
            'bank_date' => ['required', 'date'],
            'bank_reference' => ['nullable', 'string', 'max:80'],
        ]);

        $fee = Money::round((string) ($data['fee'] ?? '0'), 2);
        $doc = $settlements->submit(PaymentMethod::query()->findOrFail($data['payment_method_id']), $data['receipts'],
            $fee, (string) $data['bank_date'], $data['bank_reference'] ?? null, $request->user(), $data['refunds'] ?? []);

        // ⭐ গ্যাপ ৬৮ — লেখা ফি আর দেওয়া ফির ফারাক দেখানো (খাতায় দেওয়া ফি-ই যায়, সইয়ের পথ একই)
        [$expected, $known] = $this->expectedFee(array_map('intval', $data['receipts']));
        $variance = bcsub($fee, $expected, 2);
        $saved = __('commerce::payment.settled', ['no' => $doc->document_no]);
        if ($known > 0 && bccomp($variance, '0', 2) !== 0) {
            $saved .= ' '.__('commerce::payment.fee_variance', ['entered' => Money::format($fee, 2), 'expected' => Money::format($expected, 2), 'diff' => Money::format($variance, 2)]);
        }

        return redirect()->route('commerce.payment.index')->with('saved', $saved)->with('fee_variance', $known > 0 ? $variance : null);
    }

    /**
     * ⓘ গেটওয়ের রিপোর্টের লাইন: "লেনদেনের নম্বর, অঙ্ক[, তারিখ]" — কমা, ট্যাব বা সেমিকোলনে ভাগ; মাথার সারি (অঙ্ক নয়) বাদ।
     *
     * @return list<array{reference: string, amount: string, date: ?string}>
     */
    private function lines(string $report): array
    {
        $out = [];

        foreach (preg_split('/\R/', $report) ?: [] as $row) {
            $cells = array_map('trim', preg_split('/[,\t;]/', $row) ?: []);
            $amount = str_replace(',', '', $cells[1] ?? '');

            if (($cells[0] ?? '') === '' || ! is_numeric($amount)) {
                continue;
            }

            $out[] = ['reference' => mb_substr($cells[0], 0, 80), 'amount' => $amount, 'date' => $cells[2] ?? null];

            if (count($out) >= self::MAX_PASTE) {
                break;
            }
        }

        return $out;
    }

    /** ⓘ কেবল গেটওয়ে আর কুরিয়ারে (D4, COD) বাঁধা পদ্ধতি — কাউন্টারের কার্ড মেশিন এখানে নয় @return Collection<int, PaymentMethod> */
    private function methods(): Collection
    {
        $ids = PaymentGateway::query()->pluck('payment_method_id')
            ->merge(CourierAccount::query()->pluck('payment_method_id'))->unique()->values()->all();

        return PaymentMethod::query()->whereKey($ids)->orderBy('code')->get();
    }
}
