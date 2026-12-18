<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\DealLines;
use App\Models\User;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Models\OpportunityLine;

/** ⭐ সুযোগ আর সারি, CRM-এর আয়ের কিস্তির জন্য ([[DealLines]], CRM তৃতীয় ফাঁক ১৭) */
final class SalesDealLines implements DealLines
{
    public function __construct(private readonly OpportunityService $deals) {}

    public function deal(User $user, int $id): ?array
    {
        $deal = $this->deals->visibleTo($user)->with(['stage', 'lines.product', 'customer', 'lead'])->find($id);
        if (! $deal instanceof Opportunity) {
            return null;
        }

        return [
            'id' => (int) $deal->id,
            'document_no' => (string) $deal->document_no,
            'title' => (string) $deal->title,
            'state' => self::state($deal),
            'may_edit' => $this->deals->mayEdit($deal, $user),
            /* ⓘ সুযোগের নিজের শাখা নেই — গ্রাহকের, নইলে লিডের */
            'branch_id' => ($b = $deal->customer?->branch_id ?? $deal->lead?->branch_id) !== null ? (int) $b : null,
            'lines' => $deal->lines->map(fn (OpportunityLine $l): array => [
                'id' => (int) $l->id,
                'product' => $l->product?->name() ?? '-',
                'value' => bcadd((string) $l->value, '0', 4),
            ])->values()->all(),
        ];
    }

    public function deals(User $user, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->deals->visibleTo($user)->with(['stage', 'lines'])->whereIn('sal_opportunities.id', $ids)->get()
            ->mapWithKeys(fn (Opportunity $d): array => [(int) $d->id => [
                'document_no' => (string) $d->document_no, 'title' => (string) $d->title, 'state' => self::state($d),
                'lines' => $d->lines->mapWithKeys(fn (OpportunityLine $l): array => [(int) $l->id => bcadd((string) $l->value, '0', 4)])->all(),
            ]])->all();
    }

    public function idOf(User $user, string $documentNo): ?int
    {
        $id = $this->deals->visibleTo($user)->where('sal_opportunities.document_no', trim($documentNo))->value('sal_opportunities.id');

        return $id === null ? null : (int) $id;
    }

    private static function state(Opportunity $deal): string
    {
        return $deal->stage?->is_won ? 'won' : ($deal->stage?->is_lost ? 'lost' : 'open');
    }
}
