<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Modules\Sales\Contracts\CardTerminalDriver;
use App\Modules\Sales\Models\CardCharge;
use InvalidArgumentException;

/**
 * ⭐ কার্ড মেশিনের পথগুলো — নাম থেকে পথ ([[CardTerminalDriver]])।
 *
 * ⓘ আজ দুটো:
 *   · `manual` — মেশিন জোড়া নেই; গ্রাহক কার্ড দেন, ক্যাশিয়ার স্লিপ থেকে অনুমোদন নম্বর আর কার্ডের শেষ ৪ অঙ্ক লেখেন।
 *   · `signed_callback` — কাউন্টারের ছোট সংযোগ-প্রোগ্রাম (তার/নেট), Android মেশিনের অ্যাপ, বা ব্যাংকের ক্লাউড: পরের চার্জটা
 *     সই-করা অনুরোধে টেনে নেয়, ফল সই-করা বার্তায় পাঠায় ([[CardChargeService::next()]], [[CardChargeService::report()]])।
 * ⓘ ব্যাংকের নিজের নিয়ম (বার্তার ছাঁচ) এলে এখানে নতুন একটা পথ যোগ হয় — বাকি কিছু বদলায় না।
 */
final class CardTerminalDrivers
{
    public const MANUAL = 'manual';

    public const SIGNED_CALLBACK = 'signed_callback';

    /** জোড়া মেশিন কত সেকেন্ড চুপ থাকলে হাতে লেখা চলে */
    public const SILENT_SECONDS = 120;

    /** @return list<string> */
    public function keys(): array
    {
        return [self::MANUAL, self::SIGNED_CALLBACK];
    }

    public function for(string $key): CardTerminalDriver
    {
        return match ($key) {
            self::MANUAL => new class implements CardTerminalDriver
            {
                public function key(): string
                {
                    return CardTerminalDrivers::MANUAL;
                }

                public function send(CardCharge $charge): void {}

                public function allowsByHand(CardCharge $charge): bool
                {
                    return true;
                }
            },
            self::SIGNED_CALLBACK => new class implements CardTerminalDriver
            {
                public function key(): string
                {
                    return CardTerminalDrivers::SIGNED_CALLBACK;
                }

                // ⓘ মেশিন নিজেই টেনে নেয় ([[CardChargeService::next()]]) — এখান থেকে কিছু ঠেলা লাগে না
                public function send(CardCharge $charge): void {}

                public function allowsByHand(CardCharge $charge): bool
                {
                    return $charge->created_at !== null
                        && $charge->created_at->lte(now()->subSeconds(CardTerminalDrivers::SILENT_SECONDS));
                }
            },
            default => throw new InvalidArgumentException('card_machine.unknown_driver'),
        };
    }
}
