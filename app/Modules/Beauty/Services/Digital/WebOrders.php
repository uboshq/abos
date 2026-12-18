<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\GiftCardIssuer;
use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Modules\Beauty\Models\WebOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Beauty digital D5 (19 Dec 2026) - buying on the brand's site, signed in by phone ([[CustomerPortal]]).
 *
 * - an order is paid through a pay link ([[PayLinks::openForOrder()]], the company gateway); its receipt puts the money on the
 *   customer's account as an advance; then the order is fulfilled from that advance, once (row lock + state):
 *   - gift card: [[GiftCardIssuer::fromAdvance()]] (the gift card module; no VAT at sale - a multi-purpose voucher); the code
 *     and PIN go by SMS to the recipient (or the buyer), with the buyer's message;
 *   - package, membership, wallet top-up: the Prepaid engine's issue (VAT at sale) - offered once CRM's PrepaidEngine::issue()
 *     and quote() are in (CO, 19 Dec: the engine is CRM's).
 * - a failure to fulfil leaves the order paid with its reason; staff finish it or refund. Nothing is ever issued unpaid.
 */
final class WebOrders
{
    public const MAX_GIFT = '50000';

    public function __construct(
        private readonly GiftCardIssuer $giftCards,
        private readonly OnlinePaymentGateways $gateways,
        private readonly PayLinks $links,
        private readonly SettingsService $settings,
        private readonly SmsOutboxService $sms,
    ) {}

    public function giftCardsOn(): bool
    {
        return $this->giftCards->isAvailable() && $this->gateways->choices() !== [] && $this->giftAmounts() !== [];
    }

    /** @return list<string> the gift card amounts the company offers online (setting, comma list; empty = none) */
    public function giftAmounts(): array
    {
        $amounts = array_map('trim', explode(',', (string) $this->settings->get('beauty.web_gift_amounts', '1000,2000,5000')));

        return array_values(array_filter($amounts, fn (string $a) => is_numeric($a) && bccomp($a, '0', 2) > 0 && bccomp($a, self::MAX_GIFT, 2) <= 0));
    }

    /**
     * A gift card order; returns the pay link's token (shown once).
     */
    public function placeGiftCard(int $customerId, int $branchId, string $amount, ?string $recipientName, ?string $recipientPhone, ?string $message): string
    {
        if (! $this->giftCardsOn() || ! in_array($amount, $this->giftAmounts(), true)) {
            throw ValidationException::withMessages(['amount' => __('beauty::shop.refuse.amount')]);
        }

        return DB::transaction(function () use ($customerId, $branchId, $amount, $recipientName, $recipientPhone, $message): string {
            $order = WebOrder::query()->create([
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'kind' => WebOrder::GIFT_CARD,
                'plan_id' => null,
                'label' => mb_substr(__('beauty::shop.gift_card_label', ['amount' => $amount]), 0, 160),
                'net' => $amount,
                'vat' => '0',
                'total' => $amount,
                'recipient_name' => $this->clip($recipientName, 120),
                'recipient_phone' => $this->clip($recipientPhone, 20),
                'message' => $this->clip($message, 200),
                'state' => WebOrder::OPEN,
            ]);

            [, $token] = $this->links->openForOrder($order);

            return $token;
        });
    }

    /** Fulfil a paid order from the customer's advance, once; a failure stays on the order with its reason */
    public function fulfil(WebOrder $order): WebOrder
    {
        try {
            DB::transaction(function () use ($order): void {
                $fresh = WebOrder::query()->lockForUpdate()->findOrFail($order->id);

                if ($fresh->state !== WebOrder::PAID || $fresh->fulfilled_at !== null) {
                    return;
                }

                if ($fresh->kind !== WebOrder::GIFT_CARD) {
                    throw ValidationException::withMessages(['order' => 'prepaid issue not available yet']);
                }

                $days = (int) $this->settings->get('beauty.web_gift_days', 365);
                $card = $this->giftCards->fromAdvance((int) $fresh->customer_id, (string) bcadd((string) $fresh->total, '0', 2),
                    $days > 0 ? CarbonImmutable::today()->addDays($days)->toDateString() : null, 'web order '.$fresh->public_id);

                $fresh->update(['state' => WebOrder::FULFILLED, 'gift_card_id' => $card['card_id'], 'fulfilled_at' => now(), 'failed_reason' => null]);

                $to = $fresh->recipient_phone ?: (string) DB::table('customers')->where('id', $fresh->customer_id)->value('phone');
                $this->sms->queue($to, __('beauty::shop.sms_gift_card', [
                    'amount' => bcadd((string) $fresh->total, '0', 2), 'code' => $card['code'], 'pin' => $card['pin'],
                    'message' => (string) ($fresh->message ?? ''),
                ]), 'beauty_web_gift_card', (int) $fresh->id);
            });
        } catch (Throwable $e) {
            report($e);
            WebOrder::query()->whereKey($order->id)->whereNull('fulfilled_at')->update(['failed_reason' => mb_substr('fulfil: '.$e->getMessage(), 0, 255)]);
        }

        return $order->fresh() ?? $order;
    }

    private function clip(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
