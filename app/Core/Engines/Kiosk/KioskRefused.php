<?php

declare(strict_types=1);

namespace App\Core\Engines\Kiosk;

/** ⭐ নিজে চেক-ইন থামল — কারণ (`$reason`) মডিউল নিজের ভাষায় দেখায়। */
final class KioskRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'phone')
    {
        parent::__construct($reason);
    }
}
