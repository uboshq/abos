<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\LeadIntake;

/** ⓘ বিক্রয় বন্ধ — লিড খোলা যায় না, মেলানোরও কিছু নেই ([[LeadIntake]]) */
final class NoLeadIntake implements LeadIntake
{
    public function open(array $data, int $branchId, int $authorUserId): ?int
    {
        return null;
    }

    public function openLeadWithPhone(string $digits): ?int
    {
        return null;
    }
}
