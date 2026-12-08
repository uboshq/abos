<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Core\Security\LoginLock;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Models\LoginAttempt;
use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Illuminate\Support\Carbon;

/**
 * ⭐ Wrong sign-ins of the last 24 hours and who is locked out right now — from the sign-in history ABOS already keeps
 *   (`login_history`, [[LoginLock]]); nothing new is recorded.
 *
 * ⓘ One row for the whole server (`all`) and one per company (`company:<id>`), so a customer's own-server view counts only
 *   its own people's attempts. A code step (`needs_code`) is not a wrong attempt.
 */
final class LoginSource implements AppSource
{
    public function __construct(private readonly LoginLock $lock) {}

    public function read(HostSpec $self): array
    {
        $from = Carbon::now()->subDay();
        $wrong = fn () => LoginAttempt::query()->where('succeeded', false)->where('reason', '!=', LoginAttempt::NEEDS_CODE)->where('created_at', '>=', $from);

        $topIp = $wrong()->whereNotNull('ip_address')->groupBy('ip_address')->selectRaw('ip_address, COUNT(*) as n')->orderByDesc('n')->first();
        $out = [Reading::measured('sec.failed_logins', Measure::of($wrong()->count()), null, 'all', [
            'top_ip_count' => $topIp !== null ? (int) $topIp->getAttribute('n') : 0,
            'ips' => $wrong()->whereNotNull('ip_address')->distinct()->count('ip_address'),
        ])];

        foreach ($wrong()->whereNotNull('company_id')->groupBy('company_id')->selectRaw('company_id, COUNT(*) as n')->get() as $row) {
            $out[] = Reading::measured('sec.failed_logins', Measure::of($row->getAttribute('n')), null, 'company:'.(int) $row->getAttribute('company_id'));
        }

        /* ⓘ The lock rule itself decides (tries, window, a later success) — the identifiers with enough tries are only candidates */
        $candidates = LoginAttempt::query()->where('succeeded', false)->where('created_at', '>=', Carbon::now()->subMinutes(LoginLock::MINUTES))
            ->groupBy('identifier')->havingRaw('COUNT(*) >= ?', [LoginLock::TRIES])->pluck('identifier');
        $locked = $candidates->filter(fn ($identifier) => $this->lock->locked((string) $identifier) !== null)->count();
        $out[] = Reading::measured('sec.locked_now', Measure::of($locked), null, 'all', ['minutes' => LoginLock::MINUTES]);

        return $out;
    }
}
