<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

enum ConsentState: string
{
    /** ⓘ "হ্যাঁ, পাঠান" — কোম্পানি আগে-হ্যাঁ চাইলে (strict) এটা লাগবে। */
    case OPT_IN = 'opt_in';

    /** ⓘ "না, প্রচার পাঠাবেন না।" বিল, রসিদ, ডেলিভারি আর বাকির কথা তবুও যায়। */
    case OPT_OUT = 'opt_out';
}
