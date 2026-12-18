<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ConsentRecorder;

/** ⓘ সম্মতির খাতা (CRM) নেই — লেখা যায় না ([[ConsentRecorder]]) */
final class NoConsentRecorder implements ConsentRecorder
{
    public function canRecord(): bool
    {
        return false;
    }

    public function record(int $customerId, string $channel, bool $yes, string $proof, bool $byStaff = false): void {}
}
