<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Franchise;

use App\Modules\Beauty\Models\Franchise\Inspection;
use App\Modules\Beauty\Models\Franchise\InspectionChecklist;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ — মান-পরিদর্শন (মালিকের পরিকল্পনা ৪.৩ "চেকলিস্ট আর স্কোর"): চেকলিস্টের প্রতিটা প্রশ্নে হ্যাঁ/না,
 *   স্কোর = হ্যাঁ-র ভার ÷ মোট ভার × ১০০ (ভার না দিলে ১)। সব প্রশ্নের উত্তর লাগবে।
 */
final class InspectionService
{
    /** @param array<int|string, mixed> $answers প্রশ্নের ক্রম ধরে true/false */
    public function record(InspectionChecklist $checklist, int $branchId, ?int $agreementId, array $answers, ?string $note, ?int $by): Inspection
    {
        $items = array_values((array) $checklist->items);
        if ($items === [] || ! $checklist->active) {
            throw ValidationException::withMessages(['checklist_id' => __('beauty::franchise.v.checklist_empty')]);
        }
        $clean = [];
        foreach ($items as $i => $_) {
            if (! array_key_exists($i, $answers) && ! array_key_exists((string) $i, $answers)) {
                throw ValidationException::withMessages(['answers' => __('beauty::franchise.v.answer_all')]);
            }
            $clean[$i] = filter_var($answers[$i] ?? $answers[(string) $i], FILTER_VALIDATE_BOOLEAN);
        }

        return Inspection::query()->create(['agreement_id' => $agreementId, 'branch_id' => $branchId, 'checklist_id' => $checklist->id,
            'answers' => $clean, 'score' => self::score($items, $clean), 'note' => $note, 'inspected_by' => $by, 'inspected_at' => now()]);
    }

    /**
     * @param list<mixed> $items
     * @param array<int, bool> $answers
     */
    public static function score(array $items, array $answers): string
    {
        $total = '0';
        $yes = '0';
        foreach ($items as $i => $item) {
            $w = is_array($item) && is_numeric($item['weight'] ?? null) && bccomp((string) $item['weight'], '0', 4) > 0 ? (string) $item['weight'] : '1';
            $total = bcadd($total, $w, 4);
            if ($answers[$i] ?? false) {
                $yes = bcadd($yes, $w, 4);
            }
        }

        return bccomp($total, '0', 4) === 0 ? '0.00' : bcadd(bcdiv(bcmul($yes, '100', 6), $total, 6), '0.005', 2);
    }
}
