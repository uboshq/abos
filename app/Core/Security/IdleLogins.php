<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Services\NotificationService;
use App\Core\Services\Ownership;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DateFormat;
use App\Http\Middleware\RefuseInactiveAccounts;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * ⭐ অচল লগইন — অনেক দিন কাজ না করলে আগে খবর, তারপর লগইন বন্ধ (মালিকের হ্যাঁ, ২ জানুয়ারি ২০২৭; ISO 27001 A.5.18)।
 *
 * ⓘ কোম্পানি ধরে সুইচ, শুরুতে বন্ধ। চালু হলে: ৬০ দিনে খবর, ৯০ দিনে বন্ধ; একবারও না ঢুকলে ৩০ দিনে — তিনটা সংখ্যাই সেটিং।
 * ⓘ "কাজ" মানে ওয়েব বা ফোনে যেকোনো দিন আসা (`users.last_seen_on`), কেবল লগইন নয়।
 * ⛔ আগাম খবরের পর [[GRACE]] দিন না গেলে কেউ বন্ধ হন না — নিয়মটা আজ চালু হলেও আজই কারও দরজা পড়ে না।
 * ⛔ মালিক কখনো এভাবে বন্ধ হন না। ⛔ কেউ মোছা হন না: পুরনো কাগজে নাম থাকে, প্রশাসক আবার খুলতে পারেন; খোলার দিন থেকে নতুন গোনা।
 */
final class IdleLogins
{
    public const ON = 'security.idle_login.on';

    public const WARN_DAYS = 'security.idle_login.warn_days';

    public const CLOSE_DAYS = 'security.idle_login.close_days';

    public const NEVER_DAYS = 'security.idle_login.never_days';

    public const WARN_DEFAULT = 60;

    public const CLOSE_DEFAULT = 90;

    public const NEVER_DEFAULT = 30;

    /** আগাম খবর আর বন্ধের মাঝে কমপক্ষে এত দিন */
    public const GRACE = 7;

    public const NOTICE = 'system_admin.idle_login';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly Ownership $ownership,
        private readonly NotificationService $notify,
        private readonly AuditEngine $audit,
    ) {}

    /** আজ এসেছেন — দিনে একবারই লেখা হয়, `updated_at` নড়ে না */
    public static function seen(User $user): void
    {
        $today = Carbon::today()->toDateString();

        if (! array_key_exists('last_seen_on', $user->getAttributes()) || Carbon::make($user->last_seen_on)?->toDateString() === $today) {
            return;
        }

        DB::table('users')->where('id', $user->getKey())->update(['last_seen_on' => $today]);
        $user->setAttribute('last_seen_on', $today);
        $user->syncOriginalAttribute('last_seen_on');
    }

    /**
     * ⭐ রোজকার কাজ — চলতি কোম্পানিতে। বারবার চালানো নিরাপদ।
     *
     * @return array{warned: int, closed: int}
     */
    public function sweep(?Carbon $today = null): array
    {
        $done = ['warned' => 0, 'closed' => 0];

        if (! (bool) $this->settings->get(self::ON, false)) {
            return $done;
        }

        $companyId = (int) CompanyContext::id();
        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        foreach ($this->members($companyId) as $row) {
            $user = User::query()->find($row->user_id);

            if ($user === null || $this->isSafe($user, $companyId)) {
                continue;
            }

            $worked = $this->latest($row->last_seen_on, $row->last_login_at, $row->phone_used_at);
            // ⓘ কোম্পানির সারি শেষ বদলানোর দিনও ধরা — প্রশাসক আজ খুলে দিলে বা নতুন ঢোকালে আজ থেকে গোনা
            $since = ($worked ?? Carbon::parse($row->created_at))->copy();
            $touched = $row->member_updated_at !== null ? Carbon::parse($row->member_updated_at) : null;
            $since = ($touched !== null && $touched->gt($since) ? $touched->copy() : $since)->startOfDay();

            $limit = $worked === null
                ? $this->days(self::NEVER_DAYS, self::NEVER_DEFAULT)
                : $this->days(self::CLOSE_DAYS, self::CLOSE_DEFAULT);
            $warnAt = $worked === null
                ? $limit - self::GRACE
                : min($this->days(self::WARN_DAYS, self::WARN_DEFAULT), $limit - self::GRACE);
            $idle = (int) $since->diffInDays($today);

            if ($idle < $warnAt) {
                continue;
            }

            $warned = $row->idle_warned_on !== null ? Carbon::parse($row->idle_warned_on)->startOfDay() : null;

            // ⓘ আগের বারের খবর এই দফার নয় — মাঝে এসেছিলেন
            if ($warned === null || $warned->lt($since)) {
                $closesOn = $since->copy()->addDays($limit)->max($today->copy()->addDays(self::GRACE));
                $this->warn($user, $companyId, $worked === null ? null : $idle, $closesOn, $today);
                $done['warned']++;

                continue;
            }

            if ($idle >= $limit && $warned->copy()->addDays(self::GRACE)->lte($today)) {
                $done['closed'] += $this->close($user, __('system_admin::security.idle_closed_reason', ['count' => $idle])) ? 1 : 0;
            }
        }

        return $done;
    }

    /** এই কোম্পানিতে তাঁর প্রবেশ বন্ধ; আর কোথাও প্রবেশ না থাকলে পুরো লগইন। মালিক হলে কিছুই হয় না। */
    public function close(User $user, string $reason): bool
    {
        $companyId = (int) CompanyContext::id();

        if ($this->isSafe($user, $companyId)) {
            return false;
        }

        $closed = DB::transaction(function () use ($user, $companyId, $reason): bool {
            $shut = DB::table('company_user')
                ->where('company_id', $companyId)->where('user_id', $user->id)->where('is_active', true)
                ->update(['is_active' => false, 'idle_warned_on' => null, 'updated_at' => now()]);

            $elsewhere = DB::table('company_user')->where('company_id', '!=', $companyId)
                ->where('user_id', $user->id)->where('is_active', true)->exists();

            // ⓘ কোনো কোম্পানিতেই নেই অথচ লগইন খোলা — সেটাও বন্ধ হয়; অন্য কোম্পানির লোক এখান থেকে নয়
            if ($shut === 0 && ($elsewhere || ! $user->is_active)) {
                return false;
            }

            if (! $elsewhere && $user->is_active) {
                $user->forceFill(['is_active' => false])->save();
            }

            RefuseInactiveAccounts::revokeStandingAccess($user);
            $this->audit->recordAction($user, 'idle_login_closed', $reason);

            return true;
        });

        if ($closed) {
            $this->tellOwners($companyId, $user, __('system_admin::security.idle_closed_title', ['name' => $user->name]),
                $reason.' '.__('system_admin::security.idle_closed_body'), 'idle_closed:'.$companyId.':'.$user->id.':'.now()->toDateString());
        }

        return $closed;
    }

    private function warn(User $user, int $companyId, ?int $idle, Carbon $closesOn, Carbon $today): void
    {
        $title = __('system_admin::security.idle_warn_title', ['name' => $user->name, 'date' => DateFormat::format($closesOn->toDateString())]);
        $why = $idle === null ? __('system_admin::security.idle_never_in') : __('system_admin::security.idle_not_in', ['count' => $idle]);
        $body = $why.' '.__('system_admin::security.idle_warn_body');
        $key = 'idle_login:'.$companyId.':'.$user->id.':'.$today->toDateString();

        $this->notify->send($user, self::NOTICE, $title, $body, null, evenToSelf: true, key: $key);
        $this->tellOwners($companyId, $user, $title, $body, $key);

        // ⓘ `updated_at` ইচ্ছা করেই নড়ে না — ওটা গোনার শুরু
        DB::table('company_user')->where('company_id', $companyId)->where('user_id', $user->id)->update(['idle_warned_on' => $today->toDateString()]);
    }

    private function tellOwners(int $companyId, User $about, string $title, string $body, string $key): void
    {
        $url = Route::has('system_admin.user.edit') ? route('system_admin.user.edit', $about) : null;

        foreach ($this->ownership->activeOwnersIn($companyId) as $owner) {
            $this->notify->send($owner, self::NOTICE, $title, $body, $url, evenToSelf: true, key: $key);
        }
    }

    private function isSafe(User $user, int $companyId): bool
    {
        return $this->ownership->isOwnerIn($user, $companyId) || $this->ownership->isGroupOwner($user);
    }

    private function days(string $key, int $default): int
    {
        return max(self::GRACE + 1, (int) $this->settings->get($key, $default));
    }

    private function latest(?string ...$moments): ?Carbon
    {
        $known = array_filter($moments);

        return $known === [] ? null : collect($known)->map(fn (string $at): Carbon => Carbon::parse($at))->reduce(
            fn (?Carbon $last, Carbon $at): Carbon => $last === null || $at->gt($last) ? $at : $last);
    }

    /** @return Collection<int, \stdClass> */
    private function members(int $companyId): Collection
    {
        return DB::table('company_user')
            ->join('users', 'users.id', '=', 'company_user.user_id')
            ->where('company_user.company_id', $companyId)
            ->where('company_user.is_active', true)
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->orderBy('users.id')
            ->get([
                'company_user.user_id', 'company_user.idle_warned_on', 'company_user.updated_at as member_updated_at',
                'users.created_at', 'users.last_login_at', 'users.last_seen_on',
                DB::raw('(select max(t.last_used_at) from personal_access_tokens t where t.tokenable_id = users.id and t.tokenable_type = '
                    .DB::getPdo()->quote((new User)->getMorphClass()).') as phone_used_at'),
            ]);
    }
}
