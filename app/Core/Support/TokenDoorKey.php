<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⓘ টোকেন-দরজার খোলা চাবি — কোন কোম্পানি আর শাখার, আর খোলা জিনিসটা (নিয়ন্ত্রক `$request->attributes->get('token_door')`-এ পায়)।
 */
final class TokenDoorKey
{
    public function __construct(
        public readonly int $companyId,
        public readonly ?int $branchId,
        public readonly mixed $thing = null,
    ) {}
}
