<?php

declare(strict_types=1);

namespace App\Core\Engines\Waitlist;

/** ⭐ অপেক্ষার তালিকা থামল — কারণ (`$reason`) মডিউল নিজের ভাষায় দেখায়। */
final class WaitlistRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'waitlist')
    {
        parent::__construct($reason);
    }
}
