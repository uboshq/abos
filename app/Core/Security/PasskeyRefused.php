<?php

declare(strict_types=1);

namespace App\Core\Security;

use RuntimeException;
use Throwable;

/**
 * ⭐ আঙুল বা মুখ মেলেনি — কারণটা খাতার জন্য (`reason`), পর্দার জন্য নয়।
 *
 * ⛔ পর্দা সবসময় একই কথা বলে (নমুনা, পর্দা ২০: "মেলেনি, অথবা বাতিল করেছেন"): কোন চাবি অচেনা, কোন অ্যাকাউন্ট বন্ধ — তা
 * বাইরের কাউকে বলা হয় না।
 *
 * reason: no_challenge · expired · shape · unknown · verify · inactive · duplicate · limit
 */
final class PasskeyRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct('passkey refused: '.$reason, 0, $previous);
    }
}
