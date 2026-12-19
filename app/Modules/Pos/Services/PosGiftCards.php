<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Contracts\CounterGiftCards;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;

/** ⭐ [[CounterGiftCards]]-এর Pos বাস্তবায়ন — কাজ [[GiftCardService]]-এর; এখানে কেবল মডেলের ধরন মেলানো। */
final class PosGiftCards implements CounterGiftCards
{
    public function __construct(private readonly GiftCardService $cards) {}

    public function counterBalance(string $code, string $pin): array
    {
        $card = GiftCard::query()->where('code', trim($code))->first();

        if ($card === null) {
            return ['ok' => false, 'message' => __('pos::gift.not_found')];
        }

        // ⛔ গোপন কোড থাকা কার্ডে কোড না মিললে ব্যালান্সও দেখানো নয়
        // ⛔ কার্ডপ্রতি ৫ বার ভুলে ১৫ মিনিট তালা ([[GiftCardService::pinCheck()]])
        $said = $this->cards->pinCheck($card, $pin);
        if ($said !== GiftCardService::PIN_OK) {
            return ['ok' => false, 'message' => __($said === GiftCardService::PIN_LOCKED ? 'pos::gift.pin_locked' : 'pos::gift.pin_wrong')];
        }

        return [
            'ok' => $card->status === GiftCard::ACTIVE && ! $card->isExpired(),
            'balance' => (string) $card->balance,
            'kind' => $card->kind,
            'customer_id' => $card->customer_id,
            'message' => $card->isExpired() ? __('pos::gift.expired_cant') : ($card->status !== GiftCard::ACTIVE ? __('pos::gift.spent') : ''),
        ];
    }

    public function assertCanRedeem(string $code, string $amount, ?Model $customer, ?string $pin = null): void
    {
        $this->cards->assertCanRedeem($code, $amount, $customer instanceof Customer ? $customer : null, $pin);
    }

    public function redeem(string $code, string $amount, Model $customer, Model $invoice): void
    {
        assert($customer instanceof Customer && $invoice instanceof SalesInvoice);
        $this->cards->redeem($code, $amount, $customer, $invoice);
    }

    public function clawback(Model $invoice, string $ref, string $fraction): void
    {
        assert($invoice instanceof SalesInvoice);
        $this->cards->clawback($invoice, $ref, $fraction);
        // ⭐ এই বিলে বেচা গিফট কার্ড — বাতিল/ফেরতে কার্ড বন্ধ আর জাবেদা উল্টো ([[BillGiftCards::takeBack()]])
        app(BillGiftCards::class)->takeBack($invoice, $ref);
    }

    public function cashback(Model $customer, string $amount, Model $invoice, string $why = 'cashback'): void
    {
        assert($customer instanceof Customer && $invoice instanceof SalesInvoice);
        $this->cards->cashback($customer, $amount, $invoice, $why);
    }

    public function shortfall(string $ref): string
    {
        return GiftCardService::shortfallOf($ref);
    }

    public function cardProductId(): ?int
    {
        return app(BillGiftCards::class)->productId();
    }

    public function isCardProduct(int $productId): bool
    {
        return app(BillGiftCards::class)->isCardProduct($productId);
    }

    public function assertCardLines(array $lines): void
    {
        app(BillGiftCards::class)->assertLines($lines);
    }

    public function receiptCards(int $invoiceId): array
    {
        return app(BillGiftCards::class)->receiptCards($invoiceId);
    }
}
