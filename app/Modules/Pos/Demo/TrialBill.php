<?php

declare(strict_types=1);

namespace App\Modules\Pos\Demo;

/**
 * ⓘ Ends the demo's trial checkout ([[RetailDemoStep::trialTotal()]]) - carries the bill's total out of the savepoint it rolls back.
 */
final class TrialBill extends \RuntimeException
{
    public function __construct(public readonly string $total)
    {
        parent::__construct('trial bill');
    }
}
