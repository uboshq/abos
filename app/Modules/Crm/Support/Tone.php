<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

/** ⓘ স্তর আর চিহ্নের রং — পর্দা নিজের রূপে আঁকে। */
enum Tone: string
{
    case GOOD = 'good';
    case BASE = 'base';
    case WARN = 'warn';
    case BAD = 'bad';
}
