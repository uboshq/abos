<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Contracts\GiftCardIssuer;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Modules\Customer\Models\Customer;

/**
 * The POS gift cards lent to other modules ([[GiftCardIssuer]], Beauty online gift card sale, 19 Dec 2026): the store-credit
 * path of [[GiftCardService::credit()]] - only from the customer's own advance, one card row, one move, one voucher.
 */
final class PosGiftCardIssuer implements GiftCardIssuer
{
    public function __construct(
        private readonly GiftCardService $cards,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function isAvailable(): bool
    {
        $module = $this->modules->get('pos');

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module);
    }

    public function fromAdvance(int $customerId, string $amount, ?string $expiresOn, string $note): array
    {
        $card = $this->cards->credit(Customer::query()->findOrFail($customerId), $amount, $expiresOn, $note);

        return ['card_id' => (int) $card->id, 'code' => (string) $card->code, 'pin' => $this->cards->issuePin($card)];
    }
}
