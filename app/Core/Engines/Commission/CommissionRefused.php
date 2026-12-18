<?php

declare(strict_types=1);

namespace App\Core\Engines\Commission;

/** ⭐ কমিশন ইঞ্জিন "না" বলল — কারণের কোড (bad_period, bad_shares, bad_kind, period_closed, nothing_open, not_freelance, nothing_due, not_chair_rental, bad_amount, too_much); লেখাটা ডাকা পর্দার। */
final class CommissionRefused extends \DomainException
{
    /** @param array<string, string> $params */
    public function __construct(public readonly string $reason, public readonly array $params = [])
    {
        parent::__construct($reason);
    }
}
