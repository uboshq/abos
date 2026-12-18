<?php

declare(strict_types=1);

namespace App\Core\Engines\Enrolment;

/** ⭐ ভর্তি ইঞ্জিন "না" বলল — কারণের কোড (full, closed, already, not_active, bad_amount, too_much, bad_date, attendance_short, fees_due, certified); লেখাটা ডাকা পর্দার। */
final class EnrolmentRefused extends \DomainException
{
    /** @param array<string, string> $params */
    public function __construct(public readonly string $reason, public readonly array $params = [])
    {
        parent::__construct($reason);
    }
}
