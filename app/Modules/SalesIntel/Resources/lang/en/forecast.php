<?php

declare(strict_types=1);

// ⭐ Forecast (sample v4 screen 17, owner "ok", 5 Dec 2026)
return [
    'info' => 'No guessing, two plain sums: (1) day pace = this month\'s approved sales ÷ days passed × days in the month; (2) the last 3 months\' average. Side by side, with the target. Collection counts only when matched with the bank, and has no target.',
    'tab' => ['secondary' => 'Secondary', 'primary' => 'Primary', 'collection' => 'Collection'],
    'asof' => ':month · :passed days passed, :days-day month',
    'so_far' => 'So far (approved)',
    'pace' => 'Month end at day pace',
    'average' => 'Last 3 months\' average',
    'target' => 'Target',
    'no_target' => 'No target',
    'percent' => 'Of target at pace',
    'short' => ':amount short',
    'ahead' => ':amount over',
    'count' => '{0} No rows|{1} :count row|[2,*] :count rows',
    'level' => 'Level',
    'under' => 'Under',
    'everywhere' => 'Everywhere',
    'show' => 'Show',
    'none' => 'No approved figures this month or in the three months before.',
    'rule' => 'Month end at day pace = so far ÷ days passed × days in the month; of target at pace = month end ÷ target. A name opens the level below.',
    'nowhere' => 'No area',
];
