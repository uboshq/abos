<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\OnlineGiftCards;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ D5ঘ (23 Dec 2026) — অনলাইন অর্ডারে গিফট কার্ড আর স্টোর ক্রেডিট।
 *
 * ── ⛔ এক ইঞ্জিন ────────────────────────────────────────────────
 * - কার্ড, ব্যালান্স, মেয়াদ, "স্টোর ক্রেডিট কেবল নিজের", আর খাতা — সব কাউন্টারের [[OnlineGiftCards]] (কাউন্টারের GiftCardService)-এ।
 *   খরচে: ডেবিট ২১৫১ দায় / ক্রেডিট ক্রেতার পাওনা (অগ্রিম) — পরে বিল হলে সেই অগ্রিমে শোধ, বিক্রয়ের নিজের নিয়মে।
 * - এখানে কেবল অর্ডারের সাথে বাঁধন ([[OrderGiftCard]]) আর বাকির হিসাব ([[OnlinePayments::due()]])।
 *
 * ⛔ চলে কেবল খুচরা বিক্রি (pos) আর হিসাব+বিক্রয় চালু থাকলে — কার্ড সেখানেই তৈরি, খাতা সেখানেই।
 * ⛔ বাকির বেশি নয়; বন্ধ বা বাতিল অর্ডারে নয়; এক অর্ডারে তালা দিয়ে — একসাথে দুই অনুরোধে দুবার নয়।
 * ⓘ বাতিল অর্ডারের টাকা কার্ডে ফেরত কর্মী দেন ([[restore()]]) — অগ্রিম তখনো থাকলে, একবারই।
 */
final class OrderGiftCards
{
    public function __construct(
        private readonly OnlineGiftCards $cards,
        private readonly OnlinePayments $payments,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function isOn(): bool
    {
        $pos = $this->modules->get('pos');

        return $pos !== null && $this->cards->isAvailable() && $this->switches->moduleIsOn($this->settings, $pos) && $this->payments->booksAreOn();
    }

    public function apply(OnlineOrder $order, string $code, ?string $amount = null, ?string $pin = null): OrderGiftCard
    {
        if (! $this->isOn()) {
            throw ValidationException::withMessages(['gift_card.code' => __('commerce::payment.refuse.gift_off')]);
        }

        // ⛔ কার্ডের গোপন কোড, লেনদেনের আগে — কাউন্টারের মতোই ([[OnlineGiftCards::assertPin()]])
        $this->cards->assertPin($code, $pin);

        return DB::transaction(function () use ($order, $code, $amount): OrderGiftCard {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            $due = $this->payments->due($fresh);

            if (! $fresh->status->isOpen() || bccomp($due, '0', 4) <= 0) {
                throw ValidationException::withMessages(['gift_card.code' => __('commerce::payment.refuse.nothing_due')]);
            }

            $balance = $this->cards->balanceOf($code);
            // ⓘ অঙ্ক না দিলে: বাকি আর কার্ডের ব্যালান্সের যেটা কম (না-পাওয়া কার্ডের ভুল ইঞ্জিন নিজে দেয়)
            $want = filled($amount) ? trim((string) $amount) : ($balance === null ? $due : (bccomp($balance, $due, 4) < 0 ? $balance : $due));
            $want = bcadd($want, '0', 2);

            if (bccomp($want, bcadd($due, '0', 2), 2) > 0) {
                throw ValidationException::withMessages(['gift_card.amount' => __('commerce::payment.refuse.gift_over_due', ['due' => Money::format($due, 2)])]);
            }

            $customer = Customer::query()->findOrFail($fresh->customer_id);
            $so = SalesOrder::acrossBranches()->find($fresh->sales_order_id);
            $nth = OrderGiftCard::query()->where('online_order_id', $fresh->id)->count() + 1;

            $move = $this->cards->redeemForOrder($code, $want, $customer, (int) ($so?->branch_id ?? $customer->branch_id),
                (string) ($so?->document_no ?? '#'.$fresh->id), 'order:'.$fresh->id.':'.$nth);

            $row = OrderGiftCard::query()->create([
                'company_id' => $fresh->company_id,
                'online_order_id' => $fresh->id,
                'gift_card_id' => $move['card_id'],
                'spend_move_id' => $move['move_id'],
                'amount' => $move['amount'],
                'created_by' => auth()->id(),
            ]);

            if (bccomp($this->payments->due($fresh), '0', 4) <= 0) {
                $fresh->update(['payment_state' => 'paid']);
            }

            return $row;
        });
    }

    /** ⭐ বাতিল অর্ডারের কার্ডের টাকা কার্ডে ফেরত — একবারই, অগ্রিম তখনো থাকলে ([[OnlineGiftCards::restoreForOrder()]]) */
    public function restore(OrderGiftCard $row): OrderGiftCard
    {
        return DB::transaction(function () use ($row): OrderGiftCard {
            $fresh = OrderGiftCard::query()->lockForUpdate()->findOrFail($row->id);
            $order = OnlineOrder::query()->lockForUpdate()->findOrFail($fresh->online_order_id);

            if ($fresh->restore_move_id !== null) {
                throw ValidationException::withMessages(['gift_card.code' => __('pos::gift.already_restored')]);
            }

            if ($order->status !== OnlineOrderStatus::CANCELLED) {
                throw ValidationException::withMessages(['gift_card.code' => __('commerce::payment.refuse.gift_restore_open')]);
            }

            $customer = Customer::query()->findOrFail($order->customer_id);
            $so = SalesOrder::acrossBranches()->find($order->sales_order_id);

            $moveId = $this->cards->restoreForOrder((int) $fresh->spend_move_id, $customer, (int) ($so?->branch_id ?? $customer->branch_id), 'restore:'.$fresh->id);
            $fresh->forceFill(['restore_move_id' => $moveId])->save();

            return $fresh;
        });
    }
}
