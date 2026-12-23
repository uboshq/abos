<?php

declare(strict_types=1);

namespace App\Core\Support;

use DateTimeImmutable;
use Exception;
use Illuminate\Http\Request;

/**
 * ⭐ ফোনের দরজার ইনপুট — দুই নিয়ম এক জায়গায় (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, ফোন ⚠️১১: "1e3" `numeric` পার হয়ে bcmath-এ
 * ValueError দিত, আর `?q[]=x` দিলে `(string)` অ্যারে — দুটোই ৫০০; জমার অঙ্কের উচ্চসীমাও ছিল না)।
 */
final class PhoneInput
{
    /**
     * এক দশমিক নিয়ম — ১৪ অঙ্ক পর্যন্ত, ৪ দশমিক পর্যন্ত, ঋণাত্মক নয়, বৈজ্ঞানিক লেখা নয়। ⓘ `numeric`-এর পাশে বসে, যাতে
     * `gt`/`min`/`max` সংখ্যা হিসেবেই মাপে (ওগুলো `numeric` ছাড়া লেখার দৈর্ঘ্য মাপে)।
     */
    public const DECIMAL = 'regex:/^\d{1,14}(\.\d{1,4})?$/';

    /** প্রশ্নের একটা ঘর লেখা হিসেবে — অ্যারে বা অন্য কিছু এলে [$default] (৫০০ নয়) */
    public static function text(Request $request, string $key, string $default = ''): string
    {
        $value = $request->query($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * জমার (POST বা JSON) একটা ঘর লেখা হিসেবে — অ্যারে বা অন্য কিছু এলে [$default] (৫০০ নয়)।
     * ⓘ অতিথির পাতার অডিট, ২৪ ডিসেম্বর ২০২৬: লগইন ছাড়া খোলা দরজায় `view[]=x` বা `{"body":[1]}` পাঠালে `(string)` অ্যারে থেকে ৫০০ দিত।
     */
    public static function posted(Request $request, string $key, string $default = ''): string
    {
        $value = $request->input($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * ⭐ ঠিকানার একটা দিন (YYYY-MM-DD), সত্যিকারের দিন হলে — নইলে null। ⓘ ছাঁচ মিললেও "2026-13-45" দিন নয়, আর Carbon তাতে
     *   ব্যতিক্রম ছুড়ে ৫০০ দিত (অতিথির পাতার অডিট, ২৪ ডিসেম্বর ২০২৬; নিয়মটা [[\App\Modules\Sales\Http\Controllers\PortalController]]-এর)।
     */
    public static function day(mixed $raw): ?string
    {
        if (! is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $raw));

        return checkdate($m, $d, $y) ? $raw : null;
    }

    /**
     * ⭐ ঠিকানার একটা সময় বা দিন, যে লেখা PHP পড়তে পারে ("2026-12-24", "2026-12", "today") — নইলে null।
     * ⓘ ঘরের মাপের পাহারা ([[\Tests\Feature\Architecture\ARequestValueIsReadInItsShapeTest]], ২৪ ডিসেম্বর ২০২৬): `?date=abc` বা
     *   `?date[]=x` আগে `Carbon::parse` থেকে সোজা ৫০০ দিত। এখানে যা পাস করে, Carbon তা পড়তে পারে।
     */
    public static function moment(mixed $raw): ?string
    {
        if (! is_string($raw) || trim($raw) === '' || strlen($raw) > 64) {
            return null;
        }
        try {
            new DateTimeImmutable($raw);
        } catch (Exception) {
            return null;
        }

        return $raw;
    }
}
