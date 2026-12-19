<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\GiftCardIssuer;
use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\WebOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Beauty digital D5 (19 Dec 2026) - buying on the brand's site, signed in by phone ([[CustomerPortal]]).
 *
 * - an order is paid through a pay link ([[PayLinks::openForOrder()]], the company gateway); its receipt puts the money on the
 *   customer's account as an advance; then the order is fulfilled from that advance, once (row lock + state + the engine's key):
 *   - package, membership, wallet load: the one Prepaid engine (CRM's [[PrepaidEngine::issue()]]) - priced by its quote() when
 *     the order is placed, VAT on the sale day (the engine books it); a price changed in between stops (price_changed);
 *   - gift card: [[GiftCardIssuer::fromAdvance()]] (the gift card module; no VAT at sale - a multi-purpose voucher); the code
 *     and PIN go by SMS to the recipient (or the buyer), with the buyer's message.
 * - a failure to fulfil leaves the order paid with its reason; staff finish it or refund. Nothing is ever issued unpaid.
 */
final class WebOrders
{
    public const MAX_AMOUNT = '50000';

    public const SOURCE = 'bw_web_order';

    public function __construct(
        private readonly GiftCardIssuer $giftCards,
        private readonly OnlinePaymentGateways $gateways,
        private readonly PayLinks $links,
        private readonly PrepaidEngine $prepaid,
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
        return $this->amounts('beauty.web_gift_amounts', '1000,2000,5000');
    }

    /** @return list<string> the wallet loads the company offers online (setting, comma list; empty = none) */
    public function walletAmounts(): array
    {
        return $this->gateways->choices() === [] ? [] : $this->amounts('beauty.web_wallet_amounts', '1000,2000,5000');
    }

    /**
     * Packages and memberships on sale online at this branch, each with the engine's price (net, VAT, total).
     *
     * @return list<array{kind: string, plan: Model, quote: array{net: string, vat: string, total: string}}>
     */
    public function plans(int $branchId): array
    {
        if ($this->gateways->choices() === [] || ! (bool) $this->settings->get('beauty.web_sell_plans', true)) {
            return [];
        }

        $out = [];
        foreach ([Holding::PACKAGE => PackagePlan::query(), Holding::MEMBERSHIP => MembershipPlan::query()] as $kind => $query) {
            // ⓘ পরিকল্পনার পাতায় "অনলাইনে বেচা যায়" বন্ধ করলে দোকানে ওঠে না
            foreach ($query->where('is_active', true)->where('sell_online', true)->orderBy('price')->orderBy('name_en')->get() as $plan) {
                $quote = $this->quoteOrNull($kind, (int) $plan->id, $branchId, null);
                if ($quote !== null) {
                    $out[] = ['kind' => $kind, 'plan' => $plan, 'quote' => $quote];
                }
            }
        }

        return $out;
    }

    /**
     * A package / membership (by the plan's public id) or a wallet load (an offered amount); returns the pay link's token.
     */
    public function placePrepaid(int $customerId, int $branchId, string $kind, ?string $planPublicId, ?string $amount): string
    {
        if ($kind === Holding::WALLET) {
            if ($amount === null || ! in_array($amount, $this->walletAmounts(), true)) {
                throw ValidationException::withMessages(['amount' => __('beauty::shop.refuse.amount')]);
            }
            $planId = null;
            $label = __('beauty::shop.wallet_label', ['amount' => $amount]);
        } else {
            $plan = collect($this->plans($branchId))->first(fn (array $p) => $p['kind'] === $kind && (string) $p['plan']->public_id === (string) $planPublicId);
            if ($plan === null) {
                throw ValidationException::withMessages(['plan' => __('beauty::shop.refuse.plan')]);
            }
            $planId = (int) $plan['plan']->id;
            $label = __('beauty::shop.kind.'.$kind).' · '.$this->planName($plan['plan']);
        }

        $quote = $this->quoteOrNull($kind, $planId, $branchId, $amount, $customerId);
        if ($quote === null) {
            throw ValidationException::withMessages(['plan' => __('beauty::shop.refuse.plan')]);
        }

        return $this->place($customerId, $branchId, $kind, $planId, $label, $quote, null, null, null);
    }

    /**
     * A gift card order; returns the pay link's token (shown once).
     */
    public function placeGiftCard(int $customerId, int $branchId, string $amount, ?string $recipientName, ?string $recipientPhone, ?string $message): string
    {
        if (! $this->giftCardsOn() || ! in_array($amount, $this->giftAmounts(), true)) {
            throw ValidationException::withMessages(['amount' => __('beauty::shop.refuse.amount')]);
        }

        $sum = bcadd($amount, '0', 4);

        return $this->place($customerId, $branchId, WebOrder::GIFT_CARD, null, __('beauty::shop.gift_card_label', ['amount' => $amount]),
            ['net' => $sum, 'vat' => '0', 'total' => $sum], $recipientName, $recipientPhone, $message);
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

                $fresh->kind === WebOrder::GIFT_CARD ? $this->giveGiftCard($fresh) : $this->givePrepaid($fresh);
            });
        } catch (Throwable $e) {
            report($e);
            $reason = $e instanceof PrepaidRefused ? 'prepaid: '.$e->reason : 'fulfil: '.$e->getMessage();
            WebOrder::query()->whereKey($order->id)->whereNull('fulfilled_at')->update(['failed_reason' => mb_substr($reason, 0, 255)]);
        }

        return $order->fresh() ?? $order;
    }

    public function planName(Model $plan): string
    {
        $bn = (string) ($plan->getAttribute('name_bn') ?? '');

        return app()->getLocale() === 'bn' && $bn !== '' ? $bn : (string) $plan->getAttribute('name_en');
    }

    private function givePrepaid(WebOrder $order): void
    {
        // the engine's own key makes a second call return the first holding (two IPNs, a retry by staff)
        // ⭐ সদস্যপদের নবায়ন হলে নতুন মেয়াদ পুরোনোটার পরের দিন থেকে ([[MembershipRenewals::startFor()]]); নইলে আজ
        $renewals = app(\App\Modules\Beauty\Services\MembershipRenewals::class);
        $renewal = $order->kind === WebOrder::MEMBERSHIP ? $renewals->forOrder($order) : null;
        // ⛔ এর মধ্যে নতুন মেয়াদ বসে গেছে (ডেস্কে কেনা) — দ্বিতীয় মেয়াদ নয়; অর্ডারে "ফেরত দিন", ডেস্কের "আটকে আছে" তালিকায়
        if ($renewal !== null && $renewals->refundDue($order, $renewal)) {
            $order->update(['failed_reason' => \App\Modules\Beauty\Services\MembershipRenewals::REFUND_DUE]);

            return;
        }
        $start = $renewal !== null ? $renewals->startFor($order) : null;
        // ⓘ নবায়ন: গ্রাহক যে দাম দেখে দিলেন সেই দামে (মাঝে পরিকল্পনার দাম বদলালেও) — অর্ডারের quote
        $paid = $renewal !== null ? ['net' => (string) $order->net, 'vat' => (string) $order->vat, 'total' => (string) $order->total] : null;
        $holdingId = $this->prepaid->issue((string) $order->kind, $order->plan_id !== null ? (int) $order->plan_id : null, (int) $order->customer_id,
            (int) $order->branch_id, bcadd((string) $order->total, '0', 4), self::SOURCE, (int) $order->id, 'bwweb:'.$order->id, null, $start, $paid);
        if ($start !== null) {
            $renewals->renewed($order, $holdingId);
        }

        $order->update(['state' => WebOrder::FULFILLED, 'holding_id' => $holdingId, 'fulfilled_at' => now(), 'failed_reason' => null]);
    }

    private function giveGiftCard(WebOrder $order): void
    {
        $days = (int) $this->settings->get('beauty.web_gift_days', 365);
        $card = $this->giftCards->fromAdvance((int) $order->customer_id, bcadd((string) $order->total, '0', 2),
            $days > 0 ? CarbonImmutable::today()->addDays($days)->toDateString() : null, 'web order '.$order->public_id);

        $order->update(['state' => WebOrder::FULFILLED, 'gift_card_id' => $card['card_id'], 'fulfilled_at' => now(), 'failed_reason' => null]);

        $to = $order->recipient_phone ?: (string) DB::table('customers')->where('company_id', $order->company_id)->where('id', $order->customer_id)->value('phone');
        $this->sms->queue($to, __('beauty::shop.sms_gift_card', [
            'amount' => bcadd((string) $order->total, '0', 2), 'code' => $card['code'], 'pin' => $card['pin'],
            'message' => (string) ($order->message ?? ''),
        ]), 'beauty_web_gift_card', (int) $order->id);
    }

    /** @param array{net: string, vat: string, total: string} $quote */
    private function place(int $customerId, int $branchId, string $kind, ?int $planId, string $label, array $quote,
        ?string $recipientName, ?string $recipientPhone, ?string $message): string
    {
        return DB::transaction(function () use ($customerId, $branchId, $kind, $planId, $label, $quote, $recipientName, $recipientPhone, $message): string {
            $order = WebOrder::query()->create([
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'kind' => $kind,
                'plan_id' => $planId,
                'label' => mb_substr($label, 0, 160),
                'net' => $quote['net'],
                'vat' => $quote['vat'],
                'total' => $quote['total'],
                'recipient_name' => $this->clip($recipientName, 120),
                'recipient_phone' => $this->clip($recipientPhone, 20),
                'message' => $this->clip($message, 200),
                'state' => WebOrder::OPEN,
            ]);

            [, $token] = $this->links->openForOrder($order);

            return $token;
        });
    }

    /** @return ?array{net: string, vat: string, total: string} */
    private function quoteOrNull(string $kind, ?int $planId, int $branchId, ?string $amount, ?int $customerId = null): ?array
    {
        try {
            // ⓘ গ্রাহক জানা থাকলে তাঁর দাম (প্রথম সদস্যপদে ভর্তি ফি) — টাকা আসার পরে বিক্রিও একই দাম কষে
            $q = $this->prepaid->quote($kind, $planId, $branchId, $amount, $customerId);

            return ['net' => (string) $q['net'], 'vat' => (string) $q['vat'], 'total' => (string) $q['total']];
        } catch (PrepaidRefused) {
            return null;
        }
    }

    /** @return list<string> */
    private function amounts(string $key, string $fallback): array
    {
        $amounts = array_map('trim', explode(',', (string) $this->settings->get($key, $fallback)));

        return array_values(array_filter($amounts, fn (string $a) => is_numeric($a) && bccomp($a, '0', 2) > 0 && bccomp($a, self::MAX_AMOUNT, 2) <= 0));
    }

    private function clip(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
