<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Core\Support\CompanyContext;
use App\Modules\Sales\Events\DeliveryOrderSupervisorApproved;
use App\Modules\Sales\Models\DeliveryOrder;
use App\Modules\Sales\Services\DeliveryOrderAccounts;
use App\Modules\Sales\Services\DeliveryOrderStock;
use App\Modules\Sales\Support\DeliveryOrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ সুপারভাইজারের শেষ অনুমোদন — মাল আটকানো, তারপর হিসাবের যাচাই। বিক্রয়ের কাজের ধারা, ধাপ গ + ঘ (৩ অক্টোবর ২০২৬)।
 *
 * ⓘ ক্রম ইচ্ছাকৃত: আগে মাল ২৪ ঘণ্টার কড়া আটকানো ([[DeliveryOrderStock::holdForSupervisor()]]) — টাকা না কুলোলেও
 * মালিকের নিয়মে মাল আটকে থাকে, ঘড়ি চলে। তারপর হিসাব ([[DeliveryOrderAccounts::check()]]); কুলোলে আটকানোটা বিল
 * পর্যন্ত কড়া হয়ে যায়।
 */
final class HoldAndCheckTheDeliveryOrder
{
    public function __construct(
        private readonly DeliveryOrderStock $stock,
        private readonly DeliveryOrderAccounts $accounts,
    ) {}

    public function handle(DeliveryOrderSupervisorApproved $event): void
    {
        /*
         * ⛔ খোঁজা সব শাখা জুড়ে, কাজ DO-র নিজের শাখায় (fe, ১৩ অক্টোবর ২০২৬; [[ADealerWritesTheDeliveryOrderAndTheSupervisorSignsItTest]])।
         * ⚠️ আগে সুপারভাইজারের হেডারে অন্য শাখা থাকলে DO "নেই" — মাল ধরা হত না, হিসাবের যাচাইও না, আর কোনো খবরও না।
         */
        $id = (int) ($event->payload['delivery_order_id'] ?? 0);

        DB::transaction(function () use ($id): void {
            /*
             * ⛔ লক নিয়ে আবার পড়া, আর কেবল "সুপারভাইজার অনুমোদিত" হলে — সংকেত আসে লেনদেন পাকা হওয়ার পরে (afterCommit), ততক্ষণে
             * DO বিল বা বাতিল হয়ে গেলে আগে শ্রোতা আবার মাল আটকাত (abos-64-এর ডেমোতে ধরা; CO, ২০ ডিসেম্বর ২০২৬;
             * [[TheDeliveryOrderHoldListenerChecksTheStatusTest]])। ⓘ লকটা কাজ শেষ পর্যন্ত থাকে — মাঝখানে অন্য কেউ DO এগোতে পারে না।
             */
            $order = DeliveryOrder::acrossBranches()->lockForUpdate()->find($id);

            if ($order === null || $order->status !== DeliveryOrderStatus::SUPERVISOR_APPROVED) {
                return;
            }

            CompanyContext::inBranch($order->branch_id === null ? null : (int) $order->branch_id, function () use ($order): void {
                $this->stock->holdForSupervisor($order);
                $this->accounts->check($order);
            });
        });
    }
}
