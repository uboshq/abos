<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking\Contracts;

/**
 * Optional, beside [[ReminderSource]]: a source that can send some reminders by its own road (Beauty: an approved WhatsApp
 * template with "reply 1 / 2", plan rows 17/73). booking:remind asks it after marking the row; false = SMS as before.
 */
interface SendsItsOwnReminders
{
    /** @param array{id: int, phone: string, body: string} $row */
    public function sendItself(array $row): bool;
}
