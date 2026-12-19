<?php

declare(strict_types=1);

namespace App\Core\Engines\Settlement;

/**
 * ⭐ নিষ্পত্তি ইঞ্জিন "না" বলল — কারণের কোড (bad_period, not_live, period_outside, month_not_over, run_locked, bad_redemption,
 *   same_company, nothing_to_settle, not_approved, already_invoiced) আর মান; লেখাটা ডাকা পর্দা নিজের ভাষায় দেখায়। ইঞ্জিন কোনো মডিউলের ভাষার ফাইল জানে না।
 */
final class SettlementRefused extends \DomainException
{
    /** @param array<string, string> $params */
    public function __construct(public readonly string $reason, public readonly array $params = [])
    {
        parent::__construct($reason);
    }
}
