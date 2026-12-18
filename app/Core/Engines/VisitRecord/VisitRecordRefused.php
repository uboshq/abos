<?php

declare(strict_types=1);

namespace App\Core\Engines\VisitRecord;

/** ⭐ নোট বা ছবি থামল — কারণ (`$reason`) মডিউল নিজের ভাষায় দেখায়। */
final class VisitRecordRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'note')
    {
        parent::__construct($reason);
    }
}
