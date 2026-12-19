<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Queue;

use App\Core\Engines\Queue\QueueEngine;
use App\Core\Engines\Queue\QueueRefused;
use Illuminate\Validation\ValidationException;

/** লাইন ইঞ্জিনের "না" ([[QueueRefused]]) → ফর্মের ভুল, বিউটির নিজের ভাষায় */
final class QueueErrors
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
        } catch (QueueRefused $e) {
            throw ValidationException::withMessages([$e->field => __('beauty::foh.queue.'.$e->reason, [
                'token' => $e->number === null ? '' : QueueEngine::token($e->number),
            ])]);
        }
    }
}
