<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * A module that acts on a customer's reply to our message (plan rows 17/73, CO 19 Dec 2026: two-way replies come by the
 * approved WhatsApp road first). Declared in the module's `module.php` under `inbound_replies`; [[\App\Core\Services\InboundReplyBook]]
 * asks them in module order inside the company's context and stops at the first that takes it.
 *
 * - $phone is normalised ([[\App\Core\Services\DuplicateGuard::normalisePhone()]] - the last 9 digits)
 * - $text is the reply as typed (trimmed, at most 500 letters)
 * - return true only when this module took the reply (acted, or kept it for its desk); false = not ours
 * - the same message is never handed twice (the road dedupes by its message id)
 */
interface AnswersAnInboundReply
{
    public function handles(string $phone, string $text): bool;
}
