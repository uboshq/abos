<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use RuntimeException;

/**
 * ⭐ দোকানের নিজের বারকোড — যে পণ্যের গায়ে বারকোড নেই (মালিক, ১৯ ডিসেম্বর ২০২৬: "বারকোড জেনারেট করার বোতাম")।
 *
 * ⓘ GS1-এর নিয়মে "২" দিয়ে শুরু হওয়া EAN-13 দোকানের ভেতরের ব্যবহারের জন্য রাখা — বাইরের কোনো পণ্যের সাথে মিলবে না,
 *   আর ১৩ অঙ্কের বৈধ EAN বলে 38×25 স্টিকারেও স্ক্যানার পড়ে (চেক-ডিজিটসহ)। ⛔ "২১"-"২৯" দাঁড়িপাল্লার ওজনের
 *   বারকোডে ব্যবহার হয় ([[ScaleBarcode]]), তাই আমরা নিই কেবল "২০"।
 * ⓘ এই কোম্পানির কোনো পণ্য বা প্যাকে আগে থেকে থাকলে আরেকটা খোঁজে — সেভ করার সময় [[ProductService]] আবার দেখে।
 */
final class InternalBarcode
{
    public const PREFIX = '20';

    public function next(): string
    {
        for ($try = 0; $try < 50; $try++) {
            $body = self::PREFIX.str_pad((string) random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
            $code = $body.self::checkDigit($body);

            $taken = Product::query()->where('barcode', $code)->withTrashed()->exists()
                || ProductUnit::query()->where('barcode', $code)->exists();

            if (! $taken) {
                return $code;
            }
        }

        throw new RuntimeException('No free internal barcode found.');
    }

    /** EAN-13-এর চেক-ডিজিট — ১২ অঙ্কের উপর, ডান থেকে ১,৩ ভার পালা করে */
    public static function checkDigit(string $twelve): int
    {
        $sum = 0;
        foreach (str_split(strrev($twelve)) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    /** বৈধ EAN-13 কি না — ১৩ অঙ্ক আর শেষ অঙ্ক ঠিক চেক-ডিজিট */
    public static function isEan13(string $code): bool
    {
        return preg_match('/^\d{13}$/', $code) === 1 && self::checkDigit(substr($code, 0, 12)) === (int) $code[12];
    }
}
