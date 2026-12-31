<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesReturnService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * অনলাইন ফেরত (RMA) — D5ক (21 Dec 2026)।
 *
 * ⓘ ধাপ: ক্রেতা বা কর্মী চান ([[request()]]) → দোকান মানে বা ফেরায় → মাল এলে [[receive()]] — বিক্রয় ফেরতের খসড়া।
 * ⛔ এক ইঞ্জিন: মাল গুদামে ফেরা, খাতা, ভ্যাট, সই — সব [[SalesReturnService]]-এর নিজের পথে (খসড়া থেকে বিক্রয় ফেরতের পর্দায় নিশ্চিত)।
 *    টাকা ফেরত অনলাইন টাকার ফেরতের পথে ([[OnlinePayments::refund()]]) — এখানে টাকা নড়ে না।
 * ⭐ কিট (E3 ফাঁক): "পুরো কিট ফেরত" — অর্ডারে রাখা কিটের উপাদানে ভাঙে ([[kitRoom()]]), তারপর একই পরিমাণের সীমা;
 *    কিটে ছাড় নেই, তাই উপাদানের নিজের দামে ফেরত ঠিক — আলাদা টাকার নিয়ম লাগে না।
 * ⛔ সীমা: হাতে পৌঁছানোর পর কোম্পানির বেছে নেওয়া দিনের মধ্যে (`commerce.return_days`), আর অর্ডারের পরিমাণের বেশি নয়
 *    (আগের অনুরোধ — ফেরানো ছাড়া — বাদ দিয়ে)।
 */
final class OnlineReturns
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly SalesReturnService $salesReturns,
    ) {}

    /** ⓘ ফেরত চাওয়া যায় কি — হাতে দেওয়া, কুরিয়ারে গেলে পৌঁছেছে, আর দিনের সীমার ভিতরে */
    public function returnable(OnlineOrder $order): bool
    {
        if ($order->status !== OnlineOrderStatus::HANDED_OVER) {
            return false;
        }

        $shipment = Shipment::query()->where('online_order_id', $order->id)->latest('id')->first();

        if ($shipment !== null && ! $shipment->status->reachedBuyer()) {
            return false;
        }

        $from = $shipment?->delivered_at ?? $order->handed_over_at;
        $days = (int) $this->settings->get('commerce.return_days', 7);

        return $from !== null && $days > 0 && $from->copy()->addDays($days)->endOfDay()->isFuture();
    }

    /**
     * Gap 81: which of these orders can still be returned — the same rule as [[returnable()]], one query for all
     * (the buyer's account lists up to 50 orders).
     *
     * @param  iterable<OnlineOrder>  $orders
     * @return list<int>
     */
    public function returnableIds(iterable $orders): array
    {
        $handed = collect($orders)->filter(fn (OnlineOrder $o) => $o->status === OnlineOrderStatus::HANDED_OVER)->keyBy('id');
        $days = (int) $this->settings->get('commerce.return_days', 7);

        if ($handed->isEmpty() || $days <= 0) {
            return [];
        }

        $latest = Shipment::query()->whereIn('online_order_id', $handed->keys()->all())->orderBy('id')->get()->keyBy('online_order_id');
        $out = [];

        foreach ($handed as $id => $order) {
            $shipment = $latest->get($id);

            if ($shipment !== null && ! $shipment->status->reachedBuyer()) {
                continue;
            }

            $from = $shipment?->delivered_at ?? $order->handed_over_at;

            if ($from !== null && $from->copy()->addDays($days)->endOfDay()->isFuture()) {
                $out[] = (int) $id;
            }
        }

        return $out;
    }

    /**
     * ⓘ প্রতিটা পণ্যে আর কত ফেরত চাওয়া যায় — অর্ডারের পরিমাণ − আগের অনুরোধ (ফেরানো বাদ)।
     *
     * @return array<int, string> product_id => qty
     */
    public function room(OnlineOrder $order): array
    {
        $room = [];

        foreach ($order->salesOrder()->firstOrFail()->lines()->get(['product_id', 'ordered_qty']) as $line) {
            $room[(int) $line->product_id] = bcadd($room[(int) $line->product_id] ?? '0', (string) $line->ordered_qty, 4);
        }

        foreach (OnlineReturn::query()->where('online_order_id', $order->id)->where('status', '!=', OnlineReturn::REJECTED)->get() as $row) {
            foreach ($row->lines as $line) {
                $id = (int) $line['product_id'];
                $room[$id] = bcsub($room[$id] ?? '0', (string) $line['qty'], 4);
            }
        }

        return array_filter($room, fn (string $q) => bccomp($q, '0', 4) > 0);
    }

    /**
     * ⭐ E3 ফাঁক — অর্ডারের কোন কিট পুরোটা আর কয়টা ফেরত চাওয়া যায়: প্রতিটা উপাদানের বাকি ফেরতযোগ্য ÷ কিটে তার পরিমাণ, সবচেয়ে কম; কিটের সংখ্যার বেশি নয়।
     *
     * @return array<int, array{name: string, max: int}> bundle_id => …
     */
    public function kitRoom(OnlineOrder $order): array
    {
        $kits = (array) ($order->kits ?? []);

        if ($kits === []) {
            return [];
        }

        $room = $this->room($order);
        $out = [];

        foreach ($kits as $kit) {
            $max = (int) ($kit['qty'] ?? 0);

            foreach ((array) ($kit['parts'] ?? []) as $productId => $partQty) {
                $max = bccomp((string) $partQty, '0', 4) > 0 ? min($max, (int) bcdiv($room[(int) $productId] ?? '0', (string) $partQty, 0)) : 0;
            }

            if ($max >= 1 && ($kit['parts'] ?? []) !== []) {
                $out[(int) $kit['id']] = ['name' => (string) ($kit['name'] ?? ''), 'max' => $max];
            }
        }

        return $out;
    }

    /**
     * @param  list<array{product_id?: mixed, qty?: mixed}>  $lines
     * @param  array<int|string, mixed>  $kits  bundle_id => পুরো কিটের সংখ্যা (অর্ডারে রাখা কিটই কেবল)
     */
    public function request(OnlineOrder $order, array $lines, string $reason, string $askedBy, array $kits = []): OnlineReturn
    {
        return DB::transaction(function () use ($order, $lines, $reason, $askedBy, $kits) {
            // ⓘ একই অর্ডারে দুই অনুরোধ একসাথে — পরিমাণের সীমা একবারই গোনা হয়
            $order = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $this->returnable($order)) {
                throw ValidationException::withMessages(['lines' => __('commerce::return.refuse.not_returnable')]);
            }

            // ⓘ পুরো কিট → উপাদানের লাইন (কিটে যা ছিল ঠিক ততটা); তারপর নিচের একই সীমা
            $kitNames = [];

            foreach ($kits as $kitId => $n) {
                $n = trim((string) $n);

                if ($n === '' || $n === '0') {
                    continue;
                }

                $kit = collect((array) ($order->kits ?? []))->firstWhere('id', (int) $kitId);

                if ($kit === null || preg_match('/^\d+$/', $n) !== 1 || (int) $n > (int) ($kit['qty'] ?? 0)) {
                    throw ValidationException::withMessages(['lines' => __('commerce::return.refuse.kit')]);
                }

                foreach ((array) ($kit['parts'] ?? []) as $productId => $partQty) {
                    $lines[] = ['product_id' => (int) $productId, 'qty' => bcmul((string) $partQty, $n, 4)];
                }

                $kitNames[] = $kit['name'].' × '.$n;
            }

            $reason = $kitNames === [] ? $reason : trim($reason).' ('.__('commerce::return.kit_note', ['kits' => implode(', ', $kitNames)]).')';

            $room = $this->room($order);
            $clean = [];

            foreach ($lines as $line) {
                $id = (int) ($line['product_id'] ?? 0);
                $qty = trim((string) ($line['qty'] ?? ''));

                if ($id <= 0 || $qty === '' || ! is_numeric($qty) || bccomp($qty, '0', 4) <= 0) {
                    continue;
                }

                $asked = bcadd($clean[$id] ?? '0', $qty, 4);

                if (bccomp($asked, $room[$id] ?? '0', 4) > 0) {
                    throw ValidationException::withMessages(['lines' => __('commerce::return.refuse.too_many')]);
                }

                $clean[$id] = $asked;
            }

            if ($clean === []) {
                throw ValidationException::withMessages(['lines' => __('commerce::return.refuse.no_lines')]);
            }

            return OnlineReturn::query()->create([
                'company_id' => CompanyContext::id(),
                'online_order_id' => $order->id,
                'status' => OnlineReturn::REQUESTED,
                'lines' => array_map(fn (int $id, string $qty) => ['product_id' => $id, 'qty' => $qty], array_keys($clean), array_values($clean)),
                'reason' => mb_substr(trim($reason), 0, 500),
                'asked_by' => $askedBy === 'staff' ? 'staff' : 'buyer',
            ]);
        });
    }

    public function decide(OnlineReturn $row, bool $approve, ?string $answer): OnlineReturn
    {
        return DB::transaction(function () use ($row, $approve, $answer) {
            $fresh = OnlineReturn::query()->lockForUpdate()->findOrFail($row->id);

            if ($fresh->status !== OnlineReturn::REQUESTED) {
                throw ValidationException::withMessages(['status' => __('commerce::return.refuse.wrong_step')]);
            }

            $fresh->update([
                'status' => $approve ? OnlineReturn::APPROVED : OnlineReturn::REJECTED,
                'answer' => $answer !== null ? mb_substr(trim($answer), 0, 500) : null,
                'decided_by' => auth()->id(),
                'decided_at' => now(),
            ]);

            return $fresh;
        });
    }

    /**
     * ⓘ মাল এসেছে — বিক্রয় ফেরতের খসড়া, অর্ডারের বিলে বাঁধা (বিলের সারি, লট আর ভ্যাট বিক্রয়ের নিজের নিয়মে)।
     */
    public function receive(OnlineReturn $row, int $invoiceId, int $reasonCodeId): OnlineReturn
    {
        return DB::transaction(function () use ($row, $invoiceId, $reasonCodeId) {
            $fresh = OnlineReturn::query()->lockForUpdate()->findOrFail($row->id);

            if ($fresh->status !== OnlineReturn::APPROVED) {
                throw ValidationException::withMessages(['status' => __('commerce::return.refuse.wrong_step')]);
            }

            $order = OnlineOrder::query()->with('salesOrder')->findOrFail($fresh->online_order_id);

            if (! $this->billsOf($order)->contains('id', $invoiceId)) {
                throw ValidationException::withMessages(['sales_invoice_id' => __('commerce::return.refuse.not_its_bill')]);
            }

            $return = $this->salesReturns->create([
                'customer_id' => $order->customer_id,
                'warehouse_id' => $order->warehouse_id,
                'sales_invoice_id' => $invoiceId,
                'reason_code_id' => $reasonCodeId,
                'reason_note' => $fresh->reason,
                'narration' => __('commerce::return.narration', ['no' => $order->salesOrder?->document_no, 'rma' => 'RMA-'.$fresh->id]),
            ], array_map(fn (array $l) => ['product_id' => (int) $l['product_id'], 'qty' => (string) $l['qty']], $fresh->lines));

            $fresh->update(['status' => OnlineReturn::RECEIVED, 'sales_return_id' => $return->id, 'received_at' => now()]);

            return $fresh;
        });
    }

    /**
     * ⭐ ফেরতের টাকা — একবারই (CO, 17 Dec 2026)। ⓘ মাল এসে বিক্রয় ফেরত খাতায় বসার পরে (নিশ্চিত), অঙ্ক = বিক্রয় ফেরতের মোট,
     *    অর্ডারের অনলাইন টাকা থেকে, অনলাইন টাকার ফেরতের পথে ([[OnlinePayments::refund()]] — সই, গেটওয়ে, খাতা সব সেখানে)।
     * ⛔ দুই ক্লিক একসাথে — তালা; জোড়া বসে গেলে আর নয়। ক্যাশ অন ডেলিভারির টাকা অনলাইনে ফেরে না (হিসাবের পরিশোধে)।
     */
    public function refund(OnlineReturn $row, ?string $manualRef): OnlineRefund
    {
        $lock = Cache::lock('commerce.rma.refund.'.$row->id, 180);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['refund' => __('commerce::return.refuse.busy')]);
        }

        try {
            $fresh = OnlineReturn::query()->with('salesReturn')->findOrFail($row->id);

            // ⓘ প্রত্যাখ্যাত ফেরতে টাকা যায়নি — আবার চাওয়া যায়
            if ($fresh->online_refund_id !== null && $fresh->refund?->status !== OnlineRefund::REJECTED) {
                throw ValidationException::withMessages(['refund' => __('commerce::return.refuse.already_refunded')]);
            }

            $sr = $fresh->salesReturn;

            if ($fresh->status !== OnlineReturn::RECEIVED || $sr === null || ! in_array($sr->status, DocumentStatus::POSTED, true)) {
                throw ValidationException::withMessages(['refund' => __('commerce::return.refuse.not_in_books')]);
            }

            $amount = (string) $sr->total;
            $payment = OnlinePayment::query()->where('online_order_id', $fresh->online_order_id)->where('status', PaymentStatus::PAID->value)
                ->whereRaw('amount - refunded_amount >= ?', [$amount])->latest('id')->first();

            if ($payment === null) {
                throw ValidationException::withMessages(['refund' => __('commerce::return.refuse.no_online_payment')]);
            }

            $refund = app(OnlinePayments::class)->refund($payment, $amount, 'RMA-'.$fresh->id, $manualRef);
            $fresh->update(['online_refund_id' => $refund->id]);

            return $refund;
        } finally {
            $lock->release();
        }
    }

    /**
     * ⓘ অর্ডারের বিক্রয় আদেশের খাতায় বসা বিলগুলো (চালানের সারি ধরে)।
     *
     * @return Collection<int, SalesInvoice>
     */
    public function billsOf(OnlineOrder $order): Collection
    {
        return SalesInvoice::query()
            ->whereIn('status', DocumentStatus::POSTED)
            ->whereHas('lines.challanLine.challan', fn ($q) => $q->where('sales_order_id', $order->sales_order_id))
            ->orderBy('id')->get(['id', 'document_no', 'total']);
    }
}
