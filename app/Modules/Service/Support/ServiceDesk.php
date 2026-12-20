<?php

declare(strict_types=1);

namespace App\Modules\Service\Support;

/**
 * ⭐ The serial lookup row Service borrows from Inventory shows in the Service menu only to someone who may open Service
 *   jobs — otherwise an Inventory key alone (inventory.serial.view) put a whole Service tab in front of people who
 *   have no Service work (Adi live, 20 Dec 2026: two User Admins saw Service). The page itself stays in Inventory.
 */
final class ServiceDesk
{
    public static function opens(): bool
    {
        return (bool) auth()->user()?->can('service.job.view');
    }
}
