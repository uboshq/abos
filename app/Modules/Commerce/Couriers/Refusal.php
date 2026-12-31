<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Support\ConnectionCheck;
use Illuminate\Validation\ValidationException;

/** ⭐ কুরিয়ার পার্সেল নেয়নি — তার নিজের কারণ পর্দায় (আগে কেবল "নিল না" বলা হত; ৩১ ডিসেম্বর ২০২৬) */
final class Refusal
{
    /** @param array<string, mixed> $answer */
    public static function of(CourierAccount $account, array $answer): ValidationException
    {
        $why = self::words($account, $answer);

        return ValidationException::withMessages(['courier' => $why === ''
            ? __('commerce::shipment.refuse.courier_said_no')
            : __('commerce::shipment.refuse.courier_said_why', ['why' => $why])]);
    }

    /**
     * ⓘ তিন কুরিয়ারের তিন আকার: `{errors: {field: [..]}}`, `{message: ..}`, `{errors: ".."}` — বিস্তারিতটা আগে।
     *
     * @param  array<string, mixed>  $answer
     */
    public static function words(CourierAccount $account, array $answer): string
    {
        $said = [];

        foreach (['errors', 'error', 'message'] as $key) {
            $part = $answer[$key] ?? null;

            foreach (is_array($part) ? $part : [$part] as $one) {
                foreach (is_array($one) ? $one : [$one] as $text) {
                    if (is_string($text) && trim($text) !== '') {
                        $said[] = trim($text);
                    }
                }
            }

            if ($said !== []) {
                break;
            }
        }

        return ConnectionCheck::tidy(implode(' · ', array_unique($said)), array_values(array_map('strval', $account->credentials ?? [])));
    }
}
