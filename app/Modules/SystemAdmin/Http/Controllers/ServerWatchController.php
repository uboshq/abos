<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\SystemAdmin\ServerWatch\ServerAccess;
use App\Modules\SystemAdmin\ServerWatch\ServerBoard;
use App\Modules\SystemAdmin\ServerWatch\ViewLog;
use App\Modules\SystemAdmin\ServerWatch\WatchLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ The server dashboard's read door (owner, 7 Dec 2026) — read-only: no restart, no change, nothing here writes to a server.
 *
 * ⛔ The door asks [[ServerAccess]] itself (`authorizeServerView()`): the rule is "the super admin or the owner", by role and
 *   identity, which no single permission key can say. Anyone else gets 403.
 * ⛔ Every look is written down ([[ViewLog]]) before the answer leaves.
 */
final class ServerWatchController extends Controller
{
    public function __construct(
        private readonly ServerAccess $access,
        private readonly ServerBoard $board,
        private readonly ViewLog $views,
    ) {}

    public function data(Request $request): JsonResponse
    {
        $grant = $this->authorizeServerView($request);
        $companyId = (int) CompanyContext::id();
        $host = $request->query('host');
        $range = $request->query('range');

        $answer = $this->board->for($grant, $companyId, is_string($host) ? $host : null, is_string($range) ? $range : '24h');

        /** @var User $user — a grant is only ever given to a signed-in person */
        $user = $request->user();
        $this->views->record($user, $companyId, $grant,
            $grant['level'] === WatchLevel::Shared ? null : ($answer['host']['code'] ?? null), $request->ip());

        return response()->json($answer)->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array{level: WatchLevel, as: string}
     */
    private function authorizeServerView(Request $request): array
    {
        $grant = $this->access->grantFor($request->user());

        abort_if($grant === null, 403);

        return $grant;
    }
}
