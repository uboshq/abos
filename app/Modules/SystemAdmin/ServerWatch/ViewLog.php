<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Models\ServerView;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * ⛔ Every look at the server screen is written down (owner, 7 Dec 2026), and fills "এই পর্দা কে দেখেছে".
 *
 * ⓘ One sitting is one look: the screen refreshes itself every minute, and a row per refresh would bury the real looks.
 *   The same person on the same host within [[SITTING_MINUTES]] is the same look.
 */
final class ViewLog
{
    public const SITTING_MINUTES = 10;

    /**
     * @param  array{level: WatchLevel, as: string}  $grant
     */
    public function record(User $user, int $companyId, array $grant, ?string $host, ?string $ip): void
    {
        $recent = ServerView::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('host', $host)
            ->where('viewed_at', '>=', Carbon::now()->subMinutes(self::SITTING_MINUTES))
            ->exists();

        if ($recent) {
            return;
        }

        ServerView::query()->create([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'as_level' => $grant['as'],
            'host' => $host,
            'ip' => $ip === null ? null : mb_substr($ip, 0, 45),
            'viewed_at' => Carbon::now(),
        ]);
    }

    /**
     * Who looked at this company's server in the last `$days` days — its own people, and the platform admin's looks at it.
     *
     * @return list<array{name: string, as: string, last: string, times: int}>
     */
    public function forCompany(int $companyId, int $days = 7): array
    {
        $rows = ServerView::query()
            ->with('user:id,name')
            ->where('viewed_at', '>=', Carbon::now()->subDays($days))
            ->where(fn ($q) => $q->where('company_id', $companyId)->orWhere('as_level', ServerAccess::AS_PLATFORM))
            ->orderByDesc('viewed_at')
            ->get();

        $out = [];

        foreach ($rows->groupBy(fn (ServerView $v) => $v->user_id.'|'.$v->as_level) as $looks) {
            /** @var ServerView $first */
            $first = $looks->first();
            $out[] = [
                'name' => (string) ($first->user?->name ?? '—'),
                'as' => $first->as_level,
                'last' => $first->viewed_at->toIso8601String(),
                'times' => $looks->count(),
            ];
        }

        return $out;
    }
}
