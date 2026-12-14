<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * কোন কোডগুলো বাকি — প্রতিটা `['kind' => …, 'code' => …]`, ঠিক এই ক্রমে ([[WaitingEntry]]-এর `missing`)।
 *
 * ⓘ কেন নিজের cast: কলামটা MySQL JSON, আর MySQL JSON-এর ভেতরের চাবি নিজের নিয়মে সাজায় (সমান লম্বা হলে বর্ণানুক্রমে —
 *   "code" আগে, "kind" পরে)। ফিরে পড়লে ক্রম বদলে যেত: 202 উত্তরে, ওয়েবহুকে আর "আমার পাঠানোর ফল"-এ একই তালিকা দুই চেহারায়
 *   (Mac q11 / sidbg ১১ ডিসেম্বর ২০২৬)। পড়ার সময় একই ক্রমে বসানো হয়। ⓘ আগে model-এর accessor-এ ছিল; cast-এ আনায়
 *   [[AJsonColumnWithoutACastKillsTheInsertTest]] কলামটাকে ঢাকা দেখে (১৪ ডিসেম্বর ২০২৬)।
 *
 * @implements CastsAttributes<list<array{kind: string, code: string}>, list<array{kind: string, code: string}>>
 */
final class KindCodeList implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        return array_values(array_map(
            fn (array $m): array => ['kind' => (string) ($m['kind'] ?? ''), 'code' => (string) ($m['code'] ?? '')],
            array_filter((array) json_decode(is_string($value) ? $value : '[]', true), 'is_array'),
        ));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return (string) json_encode(array_values(is_array($value) ? $value : []));
    }
}
