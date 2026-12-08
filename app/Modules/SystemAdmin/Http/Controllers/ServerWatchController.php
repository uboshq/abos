<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\ServerReading;
use App\Models\User;
use App\Modules\SystemAdmin\ServerWatch\ServerAccess;
use App\Modules\SystemAdmin\ServerWatch\ServerBoard;
use App\Modules\SystemAdmin\ServerWatch\ViewLog;
use App\Modules\SystemAdmin\ServerWatch\WatchLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ The server dashboard (owner, 7 Dec 2026) — read-only: no restart, no change, nothing here writes to a server.
 *
 * ⛔ Every door asks the same question ([[ServerReadingPolicy::seeTheServer()]] → [[ServerAccess]]): "the super admin or
 *   the owner", by role and identity, which no single permission key can say. Anyone else gets 403.
 * ⛔ Every look is written down ([[ViewLog]]) before the answer leaves — the page, the data and the download alike.
 */
final class ServerWatchController extends Controller
{
    public function __construct(
        private readonly ServerAccess $access,
        private readonly ServerBoard $board,
        private readonly ViewLog $views,
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public function show(Request $request): View
    {
        [$grant, $board] = $this->look($request);
        $companyId = (int) CompanyContext::id();

        return view('system_admin::server.show', [
            'menu' => $this->menu->forUser($request->user()),
            'board' => $board,
            'grant' => $grant,
            'ranges' => array_keys(ServerBoard::RANGES),
            /* ⓘ the two switches are drawn only for the one who may turn them — the doors below ask the same question again */
            'mayChangeHosting' => $grant['level'] === WatchLevel::Platform && $this->access->mayChangeHosting($request->user()),
            'ownerSwitch' => $grant['level'] !== WatchLevel::Shared && $this->access->mayLetTheOwnerSee($request->user(), $companyId)
                ? ['on' => $this->access->ownerMaySee($companyId)] : null,
        ]);
    }

    /**
     * ⭐ The platform admin's row switch: a company's hosting kind and whether its own-server screen is on (sample "গ্রাহকদের
     *   সার্ভার দেখার অনুমতি"). ⛔ Only the platform admin ([[ServerAccess::mayChangeHosting()]]); a settings row, audited like
     *   every setting ([[Setting]] is audited) — nothing here touches a server.
     */
    public function access(Request $request, int $company): RedirectResponse
    {
        $this->authorize('seeTheServer', ServerReading::class);
        abort_unless($this->access->mayChangeHosting($request->user()), 403);
        $target = Company::query()->findOrFail($company);

        $data = $request->validate(['hosting' => ['required', 'string', Rule::in(['own', 'shared'])]]);

        CompanyContext::forCompany((int) $target->id, function () use ($data, $request): void {
            $this->settings->set('server.hosting', $data['hosting']);
            $this->settings->set('server.screen_on', $request->boolean('screen_on'));
        });

        return back()->with('saved', __('system_admin::server.ui.access_saved', ['company' => $target->name()]));
    }

    /**
     * ⭐ "মালিককে দেখতে দিন" — the company super admin's own switch, on its own-server screen (sample, bottom row).
     *   ⛔ Only the super admin of this company, and only on its own server ([[ServerAccess::mayLetTheOwnerSee()]]).
     */
    public function owner(Request $request): RedirectResponse
    {
        $this->authorize('seeTheServer', ServerReading::class);
        $companyId = (int) CompanyContext::id();
        abort_unless($this->access->mayLetTheOwnerSee($request->user(), $companyId), 403);

        $on = $request->boolean('owner_may_see');
        $this->settings->set('server.owner_may_see', $on);

        return back()->with('saved', __($on ? 'system_admin::server.ui.owner_now_sees' : 'system_admin::server.ui.owner_now_not'));
    }

    public function data(Request $request): JsonResponse
    {
        [, $board] = $this->look($request);

        return response()->json($board)->header('Cache-Control', 'no-store, private');
    }

    /**
     * ⭐ "নামান ▾" — what the screen shows, as a table (CSV) or as it is (JSON); never more than the viewer may see.
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        [, $board] = $this->look($request);
        $stamp = Carbon::now()->format('Y-m-d-Hi');

        if ($request->query('format') === 'json') {
            return response()->json($board)
                ->header('Content-Disposition', 'attachment; filename="server-'.$stamp.'.json"')
                ->header('Cache-Control', 'no-store, private');
        }

        return response()->streamDownload(function () use ($board) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('system_admin::server.col_section'), __('system_admin::server.col_item'), __('system_admin::server.col_state'),
                __('system_admin::server.col_value'), __('system_admin::server.col_unit'), __('system_admin::server.col_reason')], escape: '');

            foreach (self::rows($board) as $row) {
                fputcsv($out, $row, escape: '');
            }

            fclose($out);
        }, 'server-'.$stamp.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * Every item of the board as one flat row: section, item, state, value, unit, reason in words.
     *
     * @param  array<string, mixed>  $board
     * @return list<list<string>>
     */
    public static function rows(array $board, string $path = ''): array
    {
        $rows = [];

        foreach ($board as $key => $value) {
            if (! is_array($value) || in_array($key, ['charts', 'detail', 'bands', 'hosts', 'access', 'who_viewed'], true)) {
                continue;
            }

            $here = $path === '' ? (string) $key : $path.'.'.$key;

            if (array_key_exists('state', $value) && (array_key_exists('value', $value) || array_key_exists('reason', $value))) {
                $rows[] = [
                    strtok($here, '.') ?: $here,
                    $here,
                    (string) $value['state'],
                    isset($value['value']) ? (string) $value['value'] : (isset($value['percent']) ? (string) $value['percent'] : ''),
                    (string) ($value['unit'] ?? ''),
                    (string) ($value['reason_text'] ?? ''),
                ];

                continue;
            }

            array_push($rows, ...self::rows($value, $here));
        }

        return $rows;
    }

    /**
     * @return array{0: array{level: WatchLevel, as: string}, 1: array<string, mixed>}
     */
    private function look(Request $request): array
    {
        $this->authorize('seeTheServer', ServerReading::class);

        /** @var User $user — the policy above lets only a signed-in person through */
        $user = $request->user();
        $grant = $this->access->grantFor($user);
        abort_if($grant === null, 403);

        $companyId = (int) CompanyContext::id();
        $host = $request->query('host');
        $range = $request->query('range');
        $board = $this->board->for($grant, $companyId, is_string($host) ? $host : null, is_string($range) ? $range : '24h', $user);

        $this->views->record($user, $companyId, $grant,
            $grant['level'] === WatchLevel::Shared ? null : ($board['host']['code'] ?? null), $request->ip());

        return [$grant, $board];
    }
}
