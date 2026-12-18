<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;

/**
 * ⭐ সার্ভিসের ফাঁক ৫৯ (১৯ ডিসেম্বর ২০২৬) — গ্রাহক-SMS-এর লেখা কোম্পানি নিজে বদলায় (bn / en আলাদা)।
 *   ⓘ রাখা হয় একটা json সেটিংয়ে `service.sms.templates` = {"bn": {চাবি: লেখা}, "en": {...}}; খালি = ভাষার ফাইলের লেখা।
 *   ⓘ চাবির তালিকা ভাষার ফাইল থেকেই (নতুন SMS যোগ হলে নিজে থেকে আসে); কোন :ঘর চলে, তাও ফাইলের লেখা থেকে।
 *   ⛔ অচেনা :ঘর রাখা যায় না — নইলে গ্রাহক ":fee" লেখাটাই পেতেন।
 */
final class SmsTemplates
{
    public const SETTING = 'service.sms.templates';

    public const LOCALES = ['bn', 'en'];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return list<string> */
    public function keys(): array
    {
        return array_values(array_filter(array_keys((array) trans('service::sms', [], 'en')), 'is_string'));
    }

    /** @return list<string> এই চাবির লেখায় যে :ঘরগুলো চলে (দুই ভাষার আসল লেখা মিলিয়ে) */
    public function placeholders(string $key): array
    {
        $found = [];
        foreach (self::LOCALES as $locale) {
            $text = trans('service::sms.'.$key, [], $locale);
            if (is_string($text)) {
                preg_match_all('/:([a-z_]+)/', $text, $m);
                $found = [...$found, ...$m[1]];
            }
        }

        return array_values(array_unique($found));
    }

    /** @return array<string, array<string, string>> ভাষা → চাবি → কোম্পানির লেখা */
    public function custom(): array
    {
        $raw = $this->settings->get(self::SETTING);
        $data = is_array($raw) ? $raw : (is_string($raw) && $raw !== '' ? (array) json_decode($raw, true) : []);
        $out = [];
        foreach (self::LOCALES as $locale) {
            foreach ((array) ($data[$locale] ?? []) as $key => $text) {
                if (is_string($key) && is_string($text) && trim($text) !== '') {
                    $out[$locale][$key] = $text;
                }
            }
        }

        return $out;
    }

    /**
     * ⓘ পাঠানোর লেখা: কোম্পানির নিজের থাকলে সেটা (ঘর বসিয়ে), নইলে ভাষার ফাইলের।
     *
     * @param  array<string, mixed>  $replace
     */
    public function render(string $key, array $replace, ?string $locale = null): string
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : app()->getLocale();
        $own = $this->custom()[$locale][$key] ?? null;
        if ($own === null) {
            return (string) __('service::sms.'.$key, $replace, $locale);
        }
        // ⓘ লম্বা নাম আগে — ":no" যেন ":note"-এর ভেতরে না বসে
        uksort($replace, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        foreach ($replace as $name => $value) {
            $own = str_replace(':'.$name, (string) $value, $own);
        }

        return $own;
    }

    /**
     * @param  array<string, array<string, string|null>>  $submitted  ভাষা → চাবি → লেখা
     * @return array{0: array<string, array<string, string>>, 1: array<string, string>} [রাখার মতো, ভুল (ঘর → বার্তা)]
     */
    public function check(array $submitted): array
    {
        $keys = $this->keys();
        $clean = [];
        $errors = [];
        foreach (self::LOCALES as $locale) {
            foreach ((array) ($submitted[$locale] ?? []) as $key => $text) {
                if (! in_array($key, $keys, true) || ! is_string($text) || trim($text) === '') {
                    continue;
                }
                $text = trim($text);
                preg_match_all('/:([a-z_]+)/', $text, $m);
                $unknown = array_diff(array_unique($m[1]), $this->placeholders($key));
                if ($unknown !== []) {
                    $errors["templates.$locale.$key"] = __('service::validation.sms_unknown_placeholder', ['list' => ':'.implode(', :', $unknown)]);

                    continue;
                }
                if (mb_strlen($text) > 480) {
                    $errors["templates.$locale.$key"] = __('service::validation.sms_too_long');

                    continue;
                }
                $clean[$locale][$key] = $text;
            }
        }

        return [$clean, $errors];
    }
}
