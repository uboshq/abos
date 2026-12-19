<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Linen;

use App\Modules\Beauty\Models\Linen\LinenItem;
use App\Modules\Beauty\Models\Linen\LinenMove;
use App\Modules\Beauty\Models\Linen\LinenStock;
use App\Modules\Beauty\Support\BranchClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি — তোয়ালে আর লন্ড্রির খাতা (পরিকল্পনা §13-70): প্রতিটা চলাচল তিন ঘরের মধ্যে —
 *   ব্যবহার (পরিষ্কার → ময়লা), লন্ড্রিতে পাঠানো (ময়লা → লন্ড্রি), ফেরত (লন্ড্রি → পরিষ্কার), নতুন যোগ (+পরিষ্কার), বাতিল (−পরিষ্কার)।
 * ⓘ শাখার সারিটা তালা দিয়ে পড়ে বদলায় — একসাথে দুজন লিখলেও গোনা ভুল হয় না; কোনো ঘর শূন্যের নিচে যায় না।
 */
final class LinenBook
{
    /** @var array<string, array<string, int>> চলাচল => ঘর => চিহ্ন */
    public const EFFECT = [
        'use' => ['clean' => -1, 'dirty' => 1],
        'send' => ['dirty' => -1, 'at_laundry' => 1],
        'back' => ['at_laundry' => -1, 'clean' => 1],
        'add' => ['clean' => 1],
        'discard' => ['clean' => -1],
    ];

    public function move(int $branchId, LinenItem $item, string $kind, int $qty, ?int $by, ?string $note = null): LinenMove
    {
        if (! isset(self::EFFECT[$kind]) || $qty < 1) {
            throw ValidationException::withMessages(['qty' => __('beauty::linen.bad_qty')]);
        }

        return DB::transaction(function () use ($branchId, $item, $kind, $qty, $by, $note): LinenMove {
            LinenStock::query()->firstOrCreate(['branch_id' => $branchId, 'item_id' => $item->id]);
            $stock = LinenStock::query()->where('branch_id', $branchId)->where('item_id', $item->id)->lockForUpdate()->firstOrFail();
            foreach (self::EFFECT[$kind] as $box => $sign) {
                $next = (int) $stock->{$box} + $sign * $qty;
                if ($next < 0) {
                    throw ValidationException::withMessages(['qty' => __('beauty::linen.not_enough', ['box' => __('beauty::linen.boxes.'.$box), 'n' => (int) $stock->{$box}])]);
                }
                $stock->{$box} = $next;
            }
            $stock->save();

            return LinenMove::query()->create(['branch_id' => $branchId, 'item_id' => $item->id, 'kind' => $kind, 'qty' => $qty,
                'day' => BranchClock::today($branchId)->toDateString(), 'note' => $note, 'done_by' => $by]);
        });
    }

    /** @return bool পরিষ্কার কম-পক্ষের নিচে কিনা */
    public static function low(LinenItem $item, ?LinenStock $stock): bool
    {
        return $item->min_clean > 0 && (int) ($stock?->clean ?? 0) < $item->min_clean;
    }
}
