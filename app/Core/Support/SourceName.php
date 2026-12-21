<?php

namespace App\Core\Support;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * ⭐ একটা কাগজের ধরনের নাম — `core.source.*` থেকে, জোড়া ধরনেও ("sales_invoice:reversal" → "বিক্রয় বিল (উল্টানো)")।
 *
 * ⛔ পুরো-সফটওয়্যার অডিট, ২১ ডিসেম্বর ২০২৬: পণ্যের পাতা আর খতিয়ানে `core.source.stock_adjustment`, `core.source.opening_stock`
 *   চাবিটাই পর্দায় বসত — প্রতিটা পর্দা নিজে `__('core.source.'.$type)` লিখত, আর খাতায় ১৬টা ধরন (উল্টানো, বাতিল, ফ্রি মাল,
 *   খোলা জের) কোনো নাম পেত না। এখন নাম এক জায়গায়: না থাকলে মূল ধরনের নাম + শেষের শব্দ, তাও না থাকলে পড়ার মতো লেখা —
 *   চাবি কখনো নয়।
 */
final class SourceName
{
    public static function of(?string $type): string
    {
        $type = (string) $type;

        if ($type === '') {
            return '';
        }

        if (Lang::has('core.source.'.$type)) {
            return (string) __('core.source.'.$type);
        }

        $parts = explode(':', $type);
        $base = array_shift($parts);
        $name = Lang::has('core.source.'.$base) ? (string) __('core.source.'.$base) : Str::headline($base);

        $tails = array_map(
            fn (string $tail): string => Lang::has('core.source_suffix.'.$tail) ? (string) __('core.source_suffix.'.$tail) : Str::lower(Str::headline($tail)),
            array_filter($parts, fn (string $p): bool => $p !== ''),
        );

        return $tails === [] ? $name : $name.' ('.implode(', ', $tails).')';
    }
}
