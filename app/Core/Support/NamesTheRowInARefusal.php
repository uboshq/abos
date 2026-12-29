<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Facades\Validator as Validators;
use Illuminate\Validation\Validator;

/**
 * ⭐ সারির ঘরে ভুল হলে নাম আর সারি — "পরিমাণ (সারি 3) দিতেই হবে", "lines.2.qty দিতেই হবে" নয়।
 *
 * ⛔ Laravel ঘরের নাম খোঁজে পুরো ঠিকানায় (`lines.*.qty`), তাই `qty`-র বাংলা নাম থাকলেও সারির ঘরে কাঁচা ঠিকানা আসত, আর দশ
 * সারির বিলে কোনটা ভুল তা মানুষকে গুনে বের করতে হত (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭; ২৯ ডিসেম্বর ২০২৬)। ⓘ পুরো ঠিকানায় নাম লেখা
 * থাকলে সেটাই চলে — এটা কেবল তখন, যখন নাম মেলেনি।
 */
final class NamesTheRowInARefusal
{
    public static function listen(): void
    {
        Validators::resolver(static function (Translator $translator, array $data, array $rules, array $messages, array $attributes): Validator {
            $validator = new Validator($translator, $data, $rules, $messages, $attributes);
            $validator->setImplicitAttributesFormatter(static fn (string $attribute): string => self::of($attribute));

            return $validator;
        });
    }

    public static function of(string $attribute): string
    {
        $row = null;
        $field = null;

        // ⓘ শেষ থেকে — `lines.2.serials.0` হলে ঘর `serials`, সারি 1; সংখ্যাগুলোর মধ্যে ঘরের সবচেয়ে কাছেরটা
        foreach (array_reverse(explode('.', $attribute)) as $part) {
            if (ctype_digit($part)) {
                $row ??= (int) $part + 1;
            } elseif ($field === null) {
                $field = $part;
            }

            if ($field !== null && $row !== null) {
                break;
            }
        }

        $names = trans('validation.attributes');
        $name = is_array($names) && is_string($names[$field] ?? null) ? $names[$field] : str_replace('_', ' ', (string) $field);

        return $row === null ? $name : __('validation.field_in_row', ['name' => $name, 'row' => $row]);
    }
}
