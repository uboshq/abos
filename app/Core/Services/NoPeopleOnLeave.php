<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\PeopleOnLeave;

/** HR বন্ধ — কেউ ছুটিতে নেই ([[PeopleOnLeave]]); লিড বণ্টন আগের মতো চলে */
final class NoPeopleOnLeave implements PeopleOnLeave
{
    public function onLeave(array $userIds, string $date): array
    {
        return [];
    }
}
