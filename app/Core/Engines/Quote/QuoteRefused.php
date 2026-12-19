<?php

declare(strict_types=1);

namespace App\Core\Engines\Quote;

/** ⭐ কোটেশন বা কিস্তি থামল — কারণ (`$reason`) মডিউল নিজের ভাষায় দেখায়, `$field` ফর্মের কোন ঘরে। */
final class QuoteRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'installments')
    {
        parent::__construct($reason);
    }
}
