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
 * সারির বিলে কোনটা ভুল তা মানুষকে গুনে বের করতে হত (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭; ২৯ ডিসেম্বর ২০২৬)। ⓘ পর্দা নিজে
 * নাম দিলে সেটাই চলে।
 */
final class NamesTheRowInARefusal
{
    public static function listen(): void
    {
        Validators::resolver(static function (Translator $translator, array $data, array $rules, array $messages, array $attributes): Validator {
            $validator = new class($translator, $data, $rules, $messages, $attributes) extends Validator
            {
                /**
                 * ⛔ তালিকায় `lines.*.qty` লেখা থাকলে Laravel সেটাই ফেরত দিত — সারি ছাড়া, আর ঠিক সবচেয়ে চলতি তিনটা ঘর (পণ্য,
                 * পরিমাণ, দর) কোন সারির তা বলত না। এখন নামটা [[NamesTheRowInARefusal::of()]] নেয়, সারিসহ।
                 */
                protected function getAttributeFromTranslations($name): ?string
                {
                    if (preg_match('/(^|\.)(\d+|\*)(\.|$)/', (string) $name) !== 1) {
                        return parent::getAttributeFromTranslations($name);
                    }

                    // ⓘ `lines.*.qty` নিয়মের সারি পরে ফরম্যাটারে আসে, যাতে পর্দার নিজের দেওয়া নাম আগে পড়া হয়; সারি নম্বর হাতে লেখা নিয়ম এখানেই
                    return str_contains((string) $name, '*') || $this->getPrimaryAttribute($name) !== $name
                        ? null
                        : NamesTheRowInARefusal::of((string) $name);
                }
            };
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
        $names = is_array($names) ? $names : [];
        // ⓘ পুরো ঠিকানার নাম (`lines.*.qty`) আগে, তারপর কেবল ঘরের নাম
        $name = $names[(string) preg_replace('/\.\d+(?=\.|$)/', '.*', $attribute)] ?? $names[$field] ?? null;
        $name = is_string($name) ? $name : str_replace('_', ' ', (string) $field);

        return $row === null ? $name : __('validation.field_in_row', ['name' => $name, 'row' => $row]);
    }
}
