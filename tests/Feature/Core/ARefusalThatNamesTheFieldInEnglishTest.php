<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * অস্বীকারটা ঘরের নামটা ইংরেজিতে বলে ফেলত।
 *
 * ── ⛔ কী পাওয়া গেছে লাইভে, ৭ সেপ্টেম্বর ২০২৬ ────────────────────────
 * হাতে একটা পুরো ব্যবসার চক্র চালাতে গিয়ে দুইবার এই বাক্যদুটো এসেছে:
 *
 *     ⛔ "lines দিতেই হবে।"
 *     ⛔ "received into account id দিতেই হবে।"
 *
 * ⓘ কারণটা সরল: `:attribute`-এর কোনো বাংলা নাম না পেলে Laravel ঘরের
 * **কাঁচা নামটাই** বসিয়ে দেয়, আর বাক্যটা অর্ধেক ইংরেজি হয়ে যায়।
 *
 * ── ⚠️ কেন এটা "ছোট" ভুল নয় ────────────────────────────────────────
 * CLAUDE.md-তে নিয়মটা নাম ধরে লেখা: *"ব্যাকএন্ডের বাংলা 4xx বার্তা
 * সরাসরি ফোনের পর্দায় দেখা যায় — মোবাইল অ্যাপ ইংরেজি framework-noise
 * গিলে ফেলে আর বাংলা বার্তাগুলো দেখায়। অর্থাৎ ওগুলো লগ নয়, **UI**।"*
 *
 * ⓘ ডিপোর কাউন্টারে দাঁড়ানো মানুষটা `received into account id` পড়ে
 * বুঝতে পারেন না **কোন ঘরটা** তিনি ভুলে গেছেন। ⛔ বার্তাটা তখন সাহায্য
 * করে না, শুধু জানায় যে কিছু একটা ভুল — আর সেটাই সবচেয়ে খারাপ ধরনের
 * ত্রুটিবার্তা।
 *
 * ── ⭐ পাহারাটা কী করে ───────────────────────────────────────────────
 * প্রতিটা ঘরের নাম আগে থেকে অনুমান করা যায় না — নতুন পর্দা রোজ আসে।
 * ⓘ তাই দাবিটা উল্টো দিক থেকে: **তালিকার প্রতিটা নাম সত্যিই বাংলা কি
 * না**, আর তালিকাটা যেন ছোট হয়ে না যায়।
 *
 * ⚠️ এটা নিখুঁত নয় — যে ঘরটা তালিকায় নেই সেটা এখনো ইংরেজিতে বেরোবে।
 * ⭐ কিন্তু এটা সৎ: যা মাপা যায় তা-ই মাপা হচ্ছে, আর সংখ্যাটা কমতে পারে
 * না।
 */
class ARefusalThatNamesTheFieldInEnglishTest extends TestCase
{
    /**
     * ৭ সেপ্টেম্বর ২০২৬-এ গোনা।
     *
     * ⚠️ **কেবল বাড়বে** — একটা নাম মুছে ফেলা মানে কোনো একটা পর্দায়
     * বার্তাটা আবার অর্ধেক ইংরেজি হয়ে যাওয়া, আর সেটা কেউ টের পাবেন না
     * যতক্ষণ না কোনো ক্রেতা ওই ঘরটা ফাঁকা রাখেন।
     */
    private const AT_LEAST = 1657;

    public function test_the_list_of_bangla_field_names_only_grows(): void
    {
        $names = (require base_path('lang/bn/validation.php'))['attributes'] ?? [];

        $this->assertGreaterThanOrEqual(
            self::AT_LEAST,
            count($names),
            "বাংলা ঘরের নামের তালিকা ছোট হয়ে গেছে।\n"
            ."যে নামটা নেই, সেই ঘরের বার্তায় কাঁচা ইংরেজি নামটা বসবে —\n"
            .'যেমন "lines দিতেই হবে।" ⓘ তালিকা কেবল বাড়তে পারে।',
        );
    }

    /**
     * ⛔ প্রতিটা নাম সত্যিই বাংলা — ইংরেজি নাম বসিয়ে রাখা চলবে না।
     *
     * ⚠️ এই দাবিটা না থাকলে কেউ `'lines' => 'lines'` লিখে তালিকার সংখ্যা
     * বাড়িয়ে দিতে পারতেন, আর উপরের দাবিটা সবুজ থাকত অথচ ব্যবহারকারী ঠিক
     * আগের বাক্যটাই দেখতেন।
     */
    public function test_every_name_is_actually_in_bangla(): void
    {
        $names = (require base_path('lang/bn/validation.php'))['attributes'] ?? [];

        $notBangla = [];

        foreach ($names as $key => $label) {
            // ⓘ অন্তত একটা বাংলা অক্ষর থাকতেই হবে
            if (! preg_match('/\p{Bengali}/u', (string) $label)) {
                $notBangla[] = $key.' → '.$label;
            }
        }

        $this->assertSame(
            [],
            $notBangla,
            "এই নামগুলোতে একটাও বাংলা অক্ষর নেই — অর্থাৎ বার্তাটা এখনো\n"
            ."অর্ধেক ইংরেজিই থাকবে, শুধু তালিকায় একটা সারি বেড়েছে।\n"
            .'⚠️ সংখ্যা বাড়ানো সহজ; অনুবাদ করা কঠিন — কাঠিন্যটাই এখানে পাহারা।',
        );
    }

    /**
     * যন্ত্রের ঘর — মানুষ এগুলো লেখেন না, তাই বার্তায় আসে না: লুকানো ঘর, অ্যাপের নিজের পাঠানো মান, বোতামের নাম।
     *
     * ⛔ মানুষের লেখার ঘর এখানে নয় — সেটার নাম `lang/bn/fields.php`-এ (আর `lang/en`-এও)।
     */
    private const MACHINE_FIELDS = [
        'all', 'android', 'another', 'apply', 'approve', 'awaiting', 'back', 'branch_table', 'checklist_hash', 'client_id', 'cloud', 'cursor',
        'dark', 'device', 'duration_ms', 'error', 'except', 'fingerprint', 'first', 'ga', 'gb', 'gs', 'handover_checks_hash', 'idempotency_key',
        'int', 'keys.auth', 'keys.p256dh', 'late', 'lens', 'light', 'lines_given', 'local', 'm3', 'n', 'ocr_confidence', 'ok', 'pack_table',
        'params', 'passkey_ok', 'piece_tab', 'platform', 'reply_to_id', 'reset', 'resolve', 'resume', 'resume_invoice_id', 'resumed_invoice_id',
        'route', 'select', 'show', 'stack', 'submit', 'switch', 'then', 'thread', 'ticket', 'times', 'tokens', 'typed', 'ui', 'uid', 'uids',
        'up_to', 'updated_since', 'verifier', 'wall', 'wame', 'was', 'waveform',
    ];

    /** ⭐ প্রতিটা ফর্মের প্রতিটা ঘরের বাংলা নাম আছে — ৩০ ডিসেম্বর ২০২৬-এ ২০৩টা ঘরের ছিল না (ক §৮; "online bookable দিতেই হবে")। */
    public function test_every_field_a_person_fills_has_a_bangla_name(): void
    {
        // ⓘ অ্যাপের নিজের তালিকা আর মডিউলের `attributes.php` মিলিয়ে — বার্তা যেখান থেকে পড়ে
        $names = trans('validation.attributes', [], 'bn');
        $this->assertIsArray($names);

        $rule = '(?:required|nullable|sometimes|present|bail|integer|string|array|boolean|numeric|date|file|image|email|filled|prohibited|exclude)';
        $looked = 0;
        $nameless = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code = str_ends_with((string) $file, '.php') ? (string) file_get_contents((string) $file) : '';

            if (preg_match('/validate(WithBag)?\(|function rules\(|Validator::make\(/', $code) !== 1) {
                continue;
            }

            preg_match_all("/'([a-z_][a-z0-9_.*]*)'\s*=>\s*(?:\[\s*'{$rule}|'{$rule}[^']*')/", $code, $found);

            foreach (array_unique($found[1]) as $field) {
                $looked++;
                $parts = array_values(array_filter(explode('.', $field), fn (string $p): bool => $p !== '*'));
                // ⓘ সারির ঘরের নাম শেষ অংশে ([[NamesTheRowInARefusal]]); বাকি সব পুরো ঠিকানায়
                $id = str_contains($field, '*') || ! str_contains($field, '.') ? (string) end($parts) : $field;

                if (! isset($names[$field]) && ! isset($names[(string) end($parts)]) && ! in_array($id, self::MACHINE_FIELDS, true)) {
                    $nameless[$id] = $id.' — '.str_replace('\\', '/', substr((string) $file, strlen(base_path()) + 1));
                }
            }
        }

        $this->assertGreaterThan(3000, $looked, 'মাত্র '.$looked.'টা ঘর চোখে পড়ল — খোঁজার ছাঁচ ভেঙেছে কি না দেখুন।');
        $this->assertSame([], array_values($nameless), "⛔ এই ঘরগুলোর বাংলা নাম নেই — `lang/bn/fields.php` আর `lang/en/fields.php`-এ দিন:\n  ".implode("\n  ", $nameless));
    }

    /** ⛔ একটা নিয়মের বাংলা না থাকলে পুরো বাক্যটাই ইংরেজিতে আসে — ৬৪টার ছিল না (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭)। */
    public function test_every_rule_of_the_framework_speaks_bangla(): void
    {
        $rules = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $ours = require base_path('lang/bn/validation.php');

        $this->assertGreaterThan(80, count($rules));
        $this->assertSame([], array_keys(array_diff_key($rules, $ours)));
    }

    /** ⭐ সারির ঘরে নাম আর সারি নম্বর — কাঁচা ঠিকানা (`lines.1.qty`) নয়। */
    public function test_a_line_in_a_list_is_named_with_its_row(): void
    {
        app()->setLocale('bn');
        $qty = __('validation.attributes.qty');
        $said = Validator::make(
            ['lines' => [['qty' => 1], ['qty' => null]], 'picked' => ['x']],
            ['lines.*.qty' => 'required', 'picked.*' => 'integer', 'instrument_no' => 'required'],
        )->errors();

        $this->assertSame($qty.' (সারি 2) দিতেই হবে।', $said->first('lines.1.qty'));
        $this->assertStringContainsString('(সারি 1)', $said->first('picked.0'));
        $this->assertStringNotContainsString('instrument', $said->first('instrument_no'));

        // ⓘ সারি নম্বর হাতে লেখা নিয়মেও
        $this->assertSame($qty.' (সারি 1) দিতেই হবে।', Validator::make([], ['lines.0.qty' => 'required'])->errors()->first());

        // ⓘ পর্দা নিজে নাম দিলে সেটাই
        $this->assertSame('বিশেষ দিতেই হবে।', Validator::make(['lines' => [[]]], ['lines.*.qty' => 'required'], [], ['lines.*.qty' => 'বিশেষ'])->errors()->first());
    }

    /**
     * ⭐ আর যেগুলো আজ সত্যিই ভেঙেছিল, সেগুলো নাম ধরে।
     *
     * ⓘ সংখ্যা-ভিত্তিক দাবিটা সাধারণ, এটা নির্দিষ্ট: এই তিনটা ঘর লাইভে
     * ব্যবহারকারীকে ইংরেজি দেখিয়েছে, আর তিনটাই ফিরে আসতে পারে যদি কেউ
     * তালিকাটা সাজাতে গিয়ে সরিয়ে ফেলেন।
     */
    public function test_the_three_that_actually_broke_are_named(): void
    {
        $names = (require base_path('lang/bn/validation.php'))['attributes'] ?? [];

        /*
         * ⓘ `person_id` তালিকায় যোগ হয়েছে ১৩ সেপ্টেম্বর ২০২৬-এ, আর সেটা
         * `contributor_name`-এর **উত্তরসূরি**: অর্থের পাঁচটা পর্দায় নামের
         * মুক্ত-লেখা ঘর সরিয়ে ব্যক্তির তালিকা বসানো হয়েছে, তাই ভুলের
         * বার্তা এখন এই ঘরের নামে আসে। নাম না দিলে ব্যবহারকারী "person
         * id" দেখতেন — হুবহু সেই বাগ যেটা এই ফাইলটা ঠেকাতে বসানো।
         */
        foreach (['lines', 'received_into_account_id', 'contributor_name', 'person_id'] as $key) {
            $this->assertArrayHasKey(
                $key,
                $names,
                "`{$key}` ঘরটার বাংলা নাম নেই — লাইভে এটাই ব্যবহারকারীকে\n"
                .'কাঁচা ইংরেজি নাম দেখিয়েছিল, ৭ সেপ্টেম্বর ২০২৬।',
            );
        }
    }
}
