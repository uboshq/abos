<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\RecordRules;

/** CRM বন্ধ — বাড়তি নিয়ম নেই ([[RecordRules]]) */
final class NoRecordRules implements RecordRules
{
    public function check(string $object, array $values, ?int $branchId): void {}
}
