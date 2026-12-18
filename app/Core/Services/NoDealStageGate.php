<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\DealStageGate;

/** [[DealStageGate]]-এর "কোনো শর্ত নেই" বাস্তবায়ন — CRM বন্ধ থাকলে। */
final class NoDealStageGate implements DealStageGate
{
    public function refusals(int $stageId, array $values): array
    {
        return [];
    }

    public function moved(int $opportunityId, ?int $fromStageId, int $toStageId, int $userId): void {}
}
