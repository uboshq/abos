<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

enum ConsentSource: string
{
    /** ⓘ গ্রাহক "STOP"/"বন্ধ" লিখে উত্তর দিলেন */
    case STOP_REPLY = 'stop_reply';
    /** ⓘ কর্মী গ্রাহকের মুখের কথা লিখলেন */
    case BY_HAND = 'by_hand';
    /** ⓘ ফর্ম বা পোর্টালে গ্রাহক নিজে */
    case FORM = 'form';
    /** ⓘ Excel আমদানি */
    case IMPORT = 'import';
}
