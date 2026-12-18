<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\PieceSources;

/** ⓘ ক্রয় বন্ধ — পিসের কেনার উৎস জানা নেই ([[PieceSources]]). */
final class NoPieceSources implements PieceSources
{
    public function sourceOf(string $type, int $id): ?array
    {
        return null;
    }
}
