<?php

declare(strict_types=1);

namespace App\Modules\Commerce\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Commerce\Models\OnlinePayment;

/**
 * The buyer's browser coming back from the gateway (/api/commerce/pay/{tran}/return; 20 Dec 2026, excuses): the key is the
 * payment's own transaction id. [[TokenDoor]] then asks the company open and Commerce on and licensed - 404 for all alike;
 * [[PaymentReturnController]] still asks the gateway's server whether the money came (a returning browser proves nothing).
 */
final class PaymentReturnDoor implements OpensByToken
{
    public function module(): string
    {
        return 'commerce';
    }

    public function tokenParameter(): string
    {
        return 'tran';
    }

    public function shape(): string
    {
        return '/^C[0-9]{6}[A-Z0-9]{13,14}$/';
    }

    public function reason(): string
    {
        return 'The buyer comes back from the payment gateway - only that one payment is checked with the gateway\'s own server, '
            .'then the buyer is sent to the order\'s pay page';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $payment = OnlinePayment::acrossAllCompanies()->where('tran_id', $token)->first();

        return $payment === null ? null : new TokenDoorKey((int) $payment->company_id, null, $payment);
    }
}
