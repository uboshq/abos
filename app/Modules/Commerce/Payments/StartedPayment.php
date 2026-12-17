<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

/** ⓘ গেটওয়েতে পাঠানোর ঠিকানা আর গেটওয়ের নিজের সেশন নম্বর (থাকলে) */
final class StartedPayment
{
    public function __construct(public readonly string $redirectUrl, public readonly ?string $sessionRef = null) {}
}
