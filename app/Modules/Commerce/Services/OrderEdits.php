<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\SmsOutboxService;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Support\SalesOrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ১২ — পাঠানোর আগে অর্ডার বদল (Shopify-র "Edit order"-এর মতো): কোনো লাইনের পরিমাণ কমানো বা লাইনটা বাদ।
 *
 * ⛔ এক ইঞ্জিন: কমানো মানে বিক্রয় আদেশের "আর দেওয়া হবে না" ([[SalesOrderService::rejectRemainder()]]) — ধরা মাল ছাড়ে,
 *    কারণ লেখা থাকে, চালান/বিল কেবল বাকিটার। দাম বা ছাড় এখানে বদলায় না (ছাড়ে সই লাগে), নতুন লাইনও নয় — তার জন্য নতুন অর্ডার।
 * ⛔ কেবল অর্ডার "নেওয়া হয়েছে" অবস্থায় (তৈরি/হাতে দেওয়া/বাতিল নয়), আদেশ সংরক্ষিত, কুরিয়ারে পার্সেল নেই;
 *    অনলাইনে টাকা বা গিফট কার্ড পড়ে থাকলে নয় — তখন টাকা ফেরতের পথ ([[OnlinePayments]])। সব লাইন শূন্য হবে না — সেটা বাতিল।
 * ⓘ ক্রেতাকে একটা SMS; বাকি টাকা ([[OnlinePayments::due()]]) কমানো অংশ বাদ দিয়ে।
 */
final class OrderEdits
{
    public function __construct(
        private readonly SalesOrderService $orders,
        private readonly SmsOutboxService $sms,
    ) {}

    public function cut(OnlineOrder $order, int $lineId, string $qty, string $reason): SalesOrderLine
    {
        return DB::transaction(function () use ($order, $lineId, $qty, $reason): SalesOrderLine {
            /** @var OnlineOrder $order */
            $order = OnlineOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($order);

            $line = SalesOrderLine::query()->where('sales_order_id', $order->sales_order_id)->whereKey($lineId)->first();
            abort_if($line === null, 404);

            // ⛔ সব লাইন শূন্য হলে সেটা বাতিল, বদল নয়
            $open = '0';
            foreach (SalesOrderLine::query()->where('sales_order_id', $order->sales_order_id)->get() as $each) {
                $open = bcadd($open, $each->pendingQty(), 4);
            }
            if (is_numeric(trim($qty)) && bccomp($open, bcadd(trim($qty), '0', 4), 4) <= 0) {
                throw ValidationException::withMessages(['reject_qty' => __('commerce::order_edit.refuse.all_gone')]);
            }

            $fresh = $this->orders->rejectRemainder($line, $qty, $reason);

            if (filled($order->ship_phone)) {
                $shop = Storefront::acrossBranches()->withTrashed()->find($order->storefront_id);
                $no = (string) SalesOrder::query()->whereKey($order->sales_order_id)->value('document_no');
                DB::afterCommit(fn () => $this->sms->queue((string) $order->ship_phone,
                    __('commerce::order_edit.sms', ['shop' => $shop?->name() ?? '', 'no' => $no, 'due' => Money::format(app(OnlinePayments::class)->due($order->fresh()), 2)]),
                    'commerce_order_edited', $order->id));
            }

            return $fresh;
        });
    }

    /** ⓘ বদল চলে কি না — না চললে কেন (পর্দায় দেখানোর জন্য), চললে null */
    public function whyNot(OnlineOrder $order): ?string
    {
        try {
            $this->assertEditable($order);
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }

        return null;
    }

    private function assertEditable(OnlineOrder $order): void
    {
        $refuse = fn (string $key) => throw ValidationException::withMessages(['status' => __('commerce::order_edit.refuse.'.$key)]);

        if ($order->status !== OnlineOrderStatus::PLACED) {
            $refuse('not_open');
        }
        if (SalesOrder::query()->whereKey($order->sales_order_id)->value('status') !== SalesOrderStatus::CONFIRMED) {
            $refuse('not_confirmed');
        }
        if (Shipment::query()->where('online_order_id', $order->id)->exists()) {
            $refuse('shipped');
        }
        if (OnlinePayment::query()->where('online_order_id', $order->id)->where('status', PaymentStatus::PAID->value)->exists()
            || OrderGiftCard::query()->where('online_order_id', $order->id)->whereNull('restore_move_id')->exists()) {
            $refuse('paid');
        }
    }
}
