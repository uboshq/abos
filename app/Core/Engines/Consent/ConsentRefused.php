<?php

declare(strict_types=1);

namespace App\Core\Engines\Consent;

/** সম্মতি ইঞ্জিনের "না" — কারণের কোড (need_questions, form_off, already, answer_needed, sign_needed, name_needed); কথা মডিউলের */
final class ConsentRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $field = 'signature')
    {
        parent::__construct($reason);
    }
}
