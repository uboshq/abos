<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Core\Security\WholeDatabaseAccess;
use App\Core\Services\Ownership;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ⛔ Who may see the server screen, and as what — only the super admin or the owner, ever (owner, 7 Dec 2026).
 *
 * - **Platform admin** = super admin in every company of the install ([[WholeDatabaseAccess]], the rule for taking the whole
 *   database or making a company) → every host.
 * - The company's **hosting** (settings row `server.hosting`, only the platform admin changes it) decides the rest:
 *   - `own` — the company's super admin sees its server, while `server.screen_on` is on (default on; the platform admin can
 *     switch it off). The **owner** (the `ABOS_OWNER_EMAILS` identity, [[Ownership::isGroupOwner()]] — ABOS has no owner
 *     role) sees it only while the super admin's switch `server.owner_may_see` is on. Read-only for both.
 *   - `shared` — the super admin and the owner see only their own use, never inside the server.
 * - Anyone else: 403, and the menu does not show the screen.
 *
 * ⓘ The default hosting is `shared`, the narrowest: a company nobody has classified sees the least.
 */
final class ServerAccess
{
    public const AS_PLATFORM = 'platform';

    public const AS_SUPER_ADMIN = 'super_admin';

    public const AS_OWNER = 'owner';

    public function __construct(
        private readonly WholeDatabaseAccess $whole,
        private readonly Ownership $ownership,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @return array{level: WatchLevel, as: string}|null
     */
    public function grantFor(?User $user, ?int $companyId = null): ?array
    {
        $companyId ??= CompanyContext::id();

        if ($user === null || $companyId === null || ! (bool) $user->is_active) {
            return null;
        }

        if ($this->whole->allows($user)) {
            return ['level' => WatchLevel::Platform, 'as' => self::AS_PLATFORM];
        }

        $isSuperAdmin = $this->isSuperAdminIn($user, $companyId);
        $isOwner = ! $isSuperAdmin && $this->ownership->isGroupOwner($user) && $this->belongsTo($user, $companyId);

        if (! $isSuperAdmin && ! $isOwner) {
            return null;
        }

        $as = $isSuperAdmin ? self::AS_SUPER_ADMIN : self::AS_OWNER;

        if ($this->hosting($companyId) === 'shared') {
            return ['level' => WatchLevel::Shared, 'as' => $as];
        }

        if (! $this->screenOn($companyId)) {
            return null;
        }

        if ($isOwner && ! $this->ownerMaySee($companyId)) {
            return null;
        }

        return ['level' => WatchLevel::OwnServer, 'as' => $as];
    }

    public function hosting(int $companyId): string
    {
        return (string) $this->settingOf($companyId, 'server.hosting') === 'own' ? 'own' : 'shared';
    }

    public function screenOn(int $companyId): bool
    {
        return (bool) $this->settingOf($companyId, 'server.screen_on');
    }

    public function ownerMaySee(int $companyId): bool
    {
        return (bool) $this->settingOf($companyId, 'server.owner_may_see');
    }

    /**
     * ⓘ The switches' own doors: who may change what (the screens of phase c ask here, and nothing else does).
     */
    public function mayChangeHosting(?User $user): bool
    {
        return $user !== null && $this->whole->allows($user);
    }

    public function mayLetTheOwnerSee(?User $user, int $companyId): bool
    {
        return $user !== null && (bool) $user->is_active && $this->isSuperAdminIn($user, $companyId) && $this->hosting($companyId) === 'own';
    }

    public function isSuperAdminIn(User $user, int $companyId): bool
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.company_id', $companyId)
            ->where('roles.name', PermissionSyncer::SUPER_ADMIN_ROLE)
            ->exists();
    }

    private function belongsTo(User $user, int $companyId): bool
    {
        return DB::table('company_user')
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists();
    }

    private function settingOf(int $companyId, string $key): mixed
    {
        return CompanyContext::id() === $companyId
            ? $this->settings->get($key)
            : CompanyContext::forCompany($companyId, fn () => $this->settings->get($key));
    }
}
