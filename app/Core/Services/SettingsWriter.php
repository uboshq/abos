<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Support\PlainNumber;
use App\Models\User;

/**
 * ⭐ ফর্ম থেকে আসা সেটিং বসানোর একটাই নিয়ম — সেটিংসের পাতা ([[SettingsController]]) আর রিটেইল ম্যানেজমেন্টের সেটিং
 * ([[RetailSettingsController]]) দুইটাই এটা দিয়ে লেখে (১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ আগে লুপটা কেবল সেটিংসের পাতায় ছিল। ⛔ দ্বিতীয় পর্দা নিজের লুপ লিখলে দ্বিতীয় সই, সুপার অ্যাডমিনের সুইচ, "যা বদলায়নি
 * তার সারি নয়" — এর যেকোনো একটা একদিন এক পর্দায় থাকত আর অন্যটায় না। তাই নিয়মগুলো এখানে, পর্দা কেবল ঠিক করে কোন ঘর তার।
 */
final class SettingsWriter
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly SignedSettings $signed,
    ) {}

    /**
     * @param  array<string, array<string, mixed>>  $editable  এই পর্দা যে ঘরগুলো বদলাতে পারে (চাবি => ঘোষণা)
     * @param  array<string, mixed>  $submitted  ফর্মের `settings[...]` — পুরো অ্যারে, `input('settings.'.$key)` নয়: চাবিতে ডট আছে
     * @return array{changed: int, waiting: list<string>, blocked: list<string>}
     */
    public function apply(array $editable, array $submitted, ?User $by): array
    {
        $changed = 0;
        $waiting = [];
        $blocked = [];

        foreach ($editable as $key => $definition) {
            /*
             * ⚠️ চেকবক্স না দেখালে ব্রাউজার কিছুই পাঠায় না, তাই boolean সবসময় "আছে কি নেই"। ⓘ integer-এ সেটা চলে না:
             * ঘর ফাঁকা রাখা আর শূন্য লেখা এক জিনিস নয়, আর ফাঁকা মানে "যা ছিল তাই থাক"।
             */
            $raw = $submitted[$key] ?? null;

            $value = match ($definition['type']) {
                'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
                // ⛔ ভুল লেখা হলে "যা ছিল তাই থাক" — `(int)` আর কেটে নেয় না ([[PlainNumber::wholeFrom()]], ১৪ অক্টোবর ২০২৬)
                'integer' => $raw === null || $raw === '' ? null : PlainNumber::wholeFrom($raw),
                // ⭐ টাকা — float নয়; "১০,০০০" → "10000", আর `1e5` নয় ([[PlainNumber]])
                'number' => PlainNumber::from($raw),
                // ⛔ তালিকার বাইরের কিছু এলে "যা ছিল তাই থাক" — অচেনা মান বসলে ছাপা ভাঙত
                'choice' => SettingOptions::allows($definition, $raw) ? $raw : null,
                // ⛔ লেখার ঘরে তালিকা এলে "যা ছিল তাই থাক" — আগে `(string) array`-এ ৫০০ (১৪ অক্টোবর ২০২৬)
                default => is_scalar($raw) || $definition['type'] === 'json' ? $raw : null,
            };

            if ($value === null) {
                continue;
            }

            // ⛔ সীমা ঘোষণা থাকলে তার বাইরে নয় — "যা ছিল তাই থাক" (গ্রহণের ছাদ ০–৫০; ২৩ ডিসেম্বর ২০২৬)
            if (is_int($value) && ((isset($definition['min']) && $value < (int) $definition['min']) || (isset($definition['max']) && $value > (int) $definition['max']))) {
                continue;
            }

            // ⛔ তালিকা আছে এমন যেকোনো ঘরে তালিকার বাইরের কিছু নয় — লাইভে ~১৮টা বাছাইয়ের সারিতে "0" বসেছিল (৩ অক্টোবর ২০২৬)
            if (! SettingOptions::allows($definition, $value)) {
                continue;
            }

            /*
             * ⛔ যা বদলায়নি তার সারি বসে না — একটা override সারি মানে কোম্পানিটা আর পণ্যের ডিফল্ট অনুসরণ করে না।
             * ⓘ তুলনা স্ট্রিং ধরে, কারণ সারি না থাকলে `get()` ডিফল্ট দেয় সংখ্যায় (`5`) আর ফর্ম পাঠায় `'5'` — লাইভে একটা সুইচে
             * পাঁচটা সারি বসেছিল (৭ সেপ্টেম্বর ২০২৬)।
             */
            if (self::asStored($this->settings->get($key)) === self::asStored($value)) {
                continue;
            }

            // ⛔ কেবল সুপার অ্যাডমিনের সুইচ — নিয়মটা [[SettingsService::mayChange()]]-এ
            if (! $this->settings->mayChange($key, $by)) {
                continue;
            }

            // ⭐ জরুরি সেটিং — সরাসরি নয়, অন্য কারও সইয়ের অপেক্ষায়; সই দেওয়ার কেউ না থাকলে আটকে যায় ([[SignedSettings]])
            if ($this->signed->guards($key)) {
                if ($by !== null && $this->signed->propose($key, $value, $by)) {
                    $waiting[] = $this->signed->labelOf($key);
                } else {
                    $blocked[] = $this->signed->labelOf($key);
                }

                continue;
            }

            $this->settings->set($key, $value);
            $changed++;
        }

        return ['changed' => $changed, 'waiting' => $waiting, 'blocked' => $blocked];
    }

    /**
     * একটা মান ডাটাবেসে যে চেহারায় বসত — [[SettingsService::encode()]]-এর আয়না (ওটা private)।
     *
     * ⛔ `(string) false` = `''` — তাই boolean আলাদা করে; নাহলে "বন্ধ" আর "কিছুই নেই" এক দেখাত।
     */
    public static function asStored(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $value === null || is_scalar($value) ? (string) $value : (string) json_encode($value);
    }
}
