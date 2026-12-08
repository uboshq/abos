<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Modules\SystemAdmin\ServerWatch\ServerAccess;

/**
 * ⛔ The server screen — only the super admin or the owner, ever (owner, 7 Dec 2026).
 *
 * ⓘ One question for the menu row (`policy` => ['seeTheServer', ServerReading::class]) and for the page's own
 *   `authorize()` — the menu never shows a door the page then refuses. The rule itself lives in [[ServerAccess]]:
 *   "super admin or owner" is a role and an identity, which no single permission key can say.
 */
final class ServerReadingPolicy
{
    public function seeTheServer(User $user): bool
    {
        return app(ServerAccess::class)->grantFor($user) !== null;
    }
}
