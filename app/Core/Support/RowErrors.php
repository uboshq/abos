<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Support\MessageBag;

/**
 * সারির ভুল কোন ঘরের — `lines.2.qty` → `lines[2][qty]`, সাথে মানুষ ওখানে যা লিখেছিলেন (অডিট B-11, ৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে দশ সারির বিলে একটা ভুল হলে কারণটা কেবল পাতার উপরে থাকত; কোন সারি, মানুষ নিজে খুঁজতেন।
 *
 * ⓘ `resources/js/row-errors.js` এটা পড়ে লেখাটা ঘরের নিচে বসায়।
 * ⛔ সারিগুলোর নম্বর ০ থেকে পরপর না হলে সেই তালিকার কিছুই দেওয়া হয় না: ফেরা পাতায় সারি নতুন করে গোনা হতে পারে, আর তখন
 *   দাগটা ভুল সারিতে বসত। উপরের বাক্সে কারণটা তবু থাকে।
 */
final class RowErrors
{
    private const MOST = 50;

    /**
     * @param  array<array-key, mixed>  $old
     * @return list<array{name: string, was: string, text: string}>
     */
    public static function of(MessageBag $errors, array $old): array
    {
        $out = [];

        foreach ($errors->getMessages() as $key => $messages) {
            if (preg_match('/^(\w+)\.(\d+)\.(\w+)$/', (string) $key, $m) !== 1 || ($messages[0] ?? '') === '') {
                continue;
            }

            $rows = $old[$m[1]] ?? null;

            if (! is_array($rows) || ! array_is_list($rows) || ! is_array($rows[(int) $m[2]] ?? null)) {
                continue;
            }

            $was = $rows[(int) $m[2]][$m[3]] ?? '';

            if (! is_scalar($was)) {
                continue;
            }

            $out[] = ['name' => "{$m[1]}[{$m[2]}][{$m[3]}]", 'was' => (string) $was, 'text' => (string) $messages[0]];

            if (count($out) === self::MOST) {
                break;
            }
        }

        return $out;
    }
}
