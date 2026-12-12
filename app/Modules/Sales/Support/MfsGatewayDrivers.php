<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Modules\Sales\Contracts\MfsGatewayDriver;
use App\Modules\Sales\Models\MfsPayment;
use InvalidArgumentException;

/**
 * ⭐ MFS চেকআউটের পথগুলো — নাম থেকে পথ ([[MfsGatewayDriver]])।
 *
 * ⓘ আজ দুটো:
 *   · `manual` — জোড়া নেই; গ্রাহক নিজের ফোনে পে-বিল করেন, ক্যাশিয়ার তাঁর ফোনের TrxID লেখেন (আগের পথ)।
 *   · `signed_callback` — প্রদানকারী বা মাঝের সংযোগ চেকআউট দেখায় আর ফল সই-করা বার্তায় পাঠায় ([[MfsPaymentService::report()]]);
 *     চুক্তি বিজ্ঞপ্তির ফেরত-খবরের হুবহু ([[\App\Core\Notifications\ProviderCallbacks::signed()]])।
 * ⓘ বিকাশ/নগদের নিজের API এলে এখানে নতুন একটা পথ — বাকি কিছু বদলায় না।
 */
final class MfsGatewayDrivers
{
    public const MANUAL = 'manual';

    public const SIGNED_CALLBACK = 'signed_callback';

    /** @return list<string> */
    public function keys(): array
    {
        return [self::MANUAL, self::SIGNED_CALLBACK];
    }

    public function for(string $key): MfsGatewayDriver
    {
        return match ($key) {
            self::MANUAL => new class implements MfsGatewayDriver
            {
                public function key(): string
                {
                    return MfsGatewayDrivers::MANUAL;
                }

                public function create(MfsPayment $payment): array
                {
                    return ['url' => null, 'qr' => null];
                }

                public function verify(MfsPayment $payment): string
                {
                    return (string) $payment->status;
                }

                public function allowsByHand(MfsPayment $payment): bool
                {
                    return true;
                }
            },
            self::SIGNED_CALLBACK => new class implements MfsGatewayDriver
            {
                public function key(): string
                {
                    return MfsGatewayDrivers::SIGNED_CALLBACK;
                }

                /** ⓘ সংযোগটা এই লেখা থেকে চেকআউট বানায় — কোন চেকআউট, কত, কোন বিল */
                public function create(MfsPayment $payment): array
                {
                    return ['url' => null, 'qr' => 'ABOS-MFS|'.$payment->public_id.'|'.bcadd((string) $payment->amount, '0', 2).'|'.$payment->bill_no];
                }

                // ⓘ ফল ঠেলে আসে ([[MfsPaymentService::report()]]) — খাতায় যা আছে সেটাই প্রদানকারীর শেষ কথা
                public function verify(MfsPayment $payment): string
                {
                    return (string) $payment->status;
                }

                /*
                 * ⛔ জোড়া পথে TrxID হাতে কখনো নয় — কার্ড মেশিনের চেয়ে কড়া (সমন্বয়কারীর ok, ১২ ডিসেম্বর ২০২৬)। কার্ডে চুপ মেশিনে
                 *   অন্য জনের PIN দিয়ে হাতে লেখা যায় ([[CardChargeService::byHand()]]); এখানে নয়, কারণ প্রদানকারী টাকাটা দেখেনি।
                 * ⓘ জোড়া পথ চুপ হয়ে গেলে: চেকআউটটা বাতিল, গ্রাহক আবার পে-বিল করেন হাতের পথে (`manual`), ক্যাশিয়ার TrxID লেখেন।
                 */
                public function allowsByHand(MfsPayment $payment): bool
                {
                    return false;
                }
            },
            default => throw new InvalidArgumentException('sales::mfs_gateway.unknown_driver'),
        };
    }
}
