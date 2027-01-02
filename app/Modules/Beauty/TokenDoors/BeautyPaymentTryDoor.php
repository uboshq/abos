<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Services\Digital\PayLinks;

/**
 * Beauty D3 - one gateway try's door ([[\App\Http\Middleware\TokenDoor]]): the key is our random tran_id (B + date + 14
 * random letters). Behind it: the gateway's return and IPN (proof is the gateway itself, [[PayLinks::complete()]]) and the
 * result page (only paid or not).
 */
final class BeautyPaymentTryDoor implements OpensByToken
{
    public function module(): string
    {
        return 'beauty';
    }

    public function tokenParameter(): string
    {
        return 'tran';
    }

    public function shape(): string
    {
        return '/^B[0-9]{6}[A-Z0-9]{13,14}$/';
    }

    public function reason(): string
    {
        return 'Beauty gateway try - the gateway returns or tells us (IPN) by our random tran_id; never the browser word, verified at the gateway and booked once; the result page shows only paid or not';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $payment = app(PayLinks::class)->forTran($token);
        $branch = $payment === null ? null : PayLink::acrossAllCompanies()->whereKey($payment->pay_link_id)->value('branch_id');

        return $payment === null || $branch === null ? null : new TokenDoorKey((int) $payment->company_id, (int) $branch, $payment);
    }
}
