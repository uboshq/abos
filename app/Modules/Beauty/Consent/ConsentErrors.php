<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Consent;

use App\Core\Engines\Consent\ConsentRefused;
use Illuminate\Validation\ValidationException;

/** সম্মতি ইঞ্জিনের "না" ([[ConsentRefused]]) → ফর্মের ভুল, বিউটির নিজের ভাষায় */
final class ConsentErrors
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function wrap(callable $work): mixed
    {
        try {
            return $work();
        } catch (ConsentRefused $e) {
            throw ValidationException::withMessages([$e->field => __('beauty::foh.consent.'.$e->reason)]);
        }
    }
}
