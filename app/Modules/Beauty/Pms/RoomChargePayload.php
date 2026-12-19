<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Pms;

/** PMS-এ যা যায় — একটা রুমের চার্জ; `key` প্রতিটা চেষ্টায় একই (idempotent) */
final class RoomChargePayload
{
    public function __construct(
        public readonly string $key,
        public readonly string $room,
        public readonly string $guest,
        public readonly string $amount,
        public readonly string $currency,
        public readonly string $billNo,
        public readonly string $outlet,
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return ['key' => $this->key, 'room' => $this->room, 'guest' => $this->guest, 'amount' => $this->amount,
            'currency' => $this->currency, 'bill_no' => $this->billNo, 'outlet' => $this->outlet];
    }
}
