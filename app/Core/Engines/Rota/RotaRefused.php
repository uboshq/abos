<?php

declare(strict_types=1);

namespace App\Core\Engines\Rota;

/** ⭐ রোস্টার ইঞ্জিন "না" বলল — কারণের কোড (bad_time, bad_break, overlap, on_leave, bookings_outside, nothing_to_copy); লেখাটা ডাকা পর্দার। */
final class RotaRefused extends \DomainException
{
    /** @param array<string, string> $params */
    public function __construct(public readonly string $reason, public readonly array $params = [])
    {
        parent::__construct($reason);
    }
}
