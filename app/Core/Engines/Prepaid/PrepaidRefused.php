<?php

declare(strict_types=1);

namespace App\Core\Engines\Prepaid;

use RuntimeException;

/**
 * ⛔ আগাম জিনিসটা এই কাজে চলে না — মেয়াদ গেছে, বাকি নেই, অন্যের, এই সেবা ঢাকে না, এই শাখায় চলে না…
 *
 * ⓘ `reason` একটা ছোট চাবি; পর্দা `core.prepaid.<reason>` দিয়ে মানুষের ভাষায় বলে ([[PrepaidEngine::REASONS]])।
 */
final class PrepaidRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(__('core.prepaid.'.$reason));
    }
}
