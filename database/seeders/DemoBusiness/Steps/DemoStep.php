<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness\Steps;

use Database\Seeders\DemoBusiness\DemoRun;

/**
 * One part of a demo:business run (masters, opening, the story). Each step looks before it writes, so a second run adds
 * nothing and a run stopped half way goes on from where it stopped. Steps run in the company's context, as its shop user,
 * inside the command's one transaction.
 */
interface DemoStep
{
    public function run(DemoRun $run): void;
}
