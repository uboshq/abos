<?php

declare(strict_types=1);

namespace App\Core\Engines\Queue;

/**
 * লাইন ইঞ্জিনের "না" — কারণের কোড (too_many, wrong_state); কথাটা মডিউল নিজের ভাষায় বলে।
 */
final class QueueRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'state', public readonly ?int $number = null)
    {
        parent::__construct($reason);
    }
}
