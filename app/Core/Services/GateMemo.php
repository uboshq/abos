<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Support\CompanyContext;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

/**
 * ⭐ Permission answers remembered for one read-only page (speed work, 23 Nov 2026).
 *
 * ── Why ──────────────────────────────────────────────────────────────────
 * Measured on live as the owner: one `can()` costs ~0.67 ms on the shared host (spatie walks its whole permission
 * list to find the name), and a page asks 650–1,030 times — the side menu, the dashboard gates and every row menu
 * ask the same ~165 keys again and again. That alone was 0.4–0.7 s of every page.
 *
 * ── ⛔ Why it can never answer differently from the gate ───────────────────
 *   • Only inside a [[ReadWindow]] (a GET/HEAD request being built) — a read does not grant or take keys. Writes,
 *     console, queue and test code outside a request ask the gate every time, exactly as before.
 *   • Only abilities without arguments (permission keys). A policy with a record is never remembered by the gate itself;
 *     only a list may ask once, and only a policy that declares it never looks at the row ([[ofTheList()]]).
 *   • The key holds the user object, the company, the branch, the spatie team, and the identity of spatie's loaded
 *     permission list and of the user's loaded roles/permissions relations: when spatie forgets its cache (any grant
 *     or revoke) or the relations are reloaded, the old answers no longer match and the gate is asked again.
 *   • The answer stored is the gate's own final answer (written by a `Gate::after` hook), so the dealer wall
 *     ([[DealerScope]]) and the overrides ([[PermissionOverrides]]) are inside it, in their original order.
 */
final class GateMemo
{
    /** @var array<string, mixed> */
    private array $answers = [];

    /** @var array<class-string, bool> */
    private array $rowFree = [];

    /** @var array<string, array<string, true>|null> the user's keys, one set per key of [[key()]] */
    private array $held = [];

    private ?int $generation = null;

    /** @var array<int, object> objects whose ids are part of a key — held so an id is never reused while remembered */
    private array $pins = [];

    private ?\ReflectionProperty $registrarList = null;

    public function __construct(private readonly ReadWindow $window) {}

    /** @param  array<int, mixed>  $arguments */
    public function recall(mixed $user, string $ability, array $arguments): mixed
    {
        $key = $this->key($user, $ability, $arguments);

        return $key === null ? null : ($this->answers[$key] ?? null);
    }

    /** @param  array<int, mixed>  $arguments */
    public function remember(mixed $user, string $ability, mixed $result, array $arguments): void
    {
        $key = $this->key($user, $ability, $arguments);

        if ($key !== null) {
            // ⓘ null (nobody said yes) is a "no" at the gate; false gives the same deny, while null would mean "ask again"
            $this->answers[$key] = $result ?? false;
        }
    }

    /**
     * One answer for a whole list — only where the policy declares that it never looks at the row ([[RowFreePolicy]]) and only
     * inside the same read window and key as everything else here. ⓘ The gate itself is asked the first time, with a real
     * row, so the dealer wall, the overrides and spatie all speak; any other policy is asked for every row, as before.
     */
    public function ofTheList(mixed $user, string $ability, Model $row): bool
    {
        if (! $user instanceof Model || ! $user instanceof Authorizable) {
            return false;
        }

        if (! $this->isRowFree($row)) {
            return (bool) $user->can($ability, $row);
        }

        $name = $ability.'@'.$row::class;
        $key = $this->key($user, $name, []);

        if ($key !== null && array_key_exists($key, $this->answers)) {
            return (bool) $this->answers[$key];
        }

        $answer = (bool) $user->can($ability, $row);

        // ⓘ The key is taken again after asking, as [[remember()]] does: the first question itself loads the user's roles, and an
        //   answer kept under the key from before that is never found again — the second row asked once more
        $key = $this->key($user, $name, []);

        if ($key !== null) {
            $this->answers[$key] = $answer;
        }

        return $answer;
    }

    /**
     * ⭐ The user's keys as one set, built once per read-only page (deep audit, 21 Dec 2026: the side menu alone asked spatie
     *   ~270 different keys, ~0.3–0.7 ms each, because spatie walks its whole permission list for every name — ~110 ms of
     *   every page on live, the counter included).
     *
     * ⓘ Exactly spatie's own answer, only once: direct keys of the default guard, plus every key of that guard whose roles meet
     *   the user's (team-filtered) roles — what `hasDirectPermission() || hasPermissionViaRole()` says name by name.
     * ⛔ Asked after the dealer wall and the overrides (their order in [[AppServiceProvider]]), and only for a bare key inside a
     *   [[ReadWindow]]: a held key is `true`; a key not held is `false` only when nothing else could still answer it (no
     *   `Gate::define` of that name — the platform abilities — and no arguments, so no policy); otherwise `null`, the old way.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function holds(mixed $user, string $ability, array $arguments): ?bool
    {
        if ($arguments !== [] || ! $user instanceof Model || ! method_exists($user, 'loadMissing') || ! method_exists($user, 'checkPermissionTo')) {
            return null;
        }

        if ($this->key($user, '*held*', []) === null) {
            return null;
        }

        // ⓘ spatie's own relations first — the key holds their identity, so loading them after would change it
        $user->loadMissing(['roles', 'permissions']);
        $key = $this->key($user, '*held*', []);

        if ($key === null) {
            return null;
        }

        if (! array_key_exists($key, $this->held)) {
            $this->held[$key] = $this->heldBy($user);
        }

        $set = $this->held[$key];

        if ($set === null) {
            return null;
        }

        if (isset($set[$ability])) {
            return true;
        }

        return \Illuminate\Support\Facades\Gate::has($ability) ? null : false;
    }

    /** @return array<string, true>|null */
    private function heldBy(Model $user): ?array
    {
        try {
            $guard = \Spatie\Permission\Guard::getDefaultName($user);
            $roleIds = [];
            foreach ($user->getRelation('roles') as $role) {
                $roleIds[(string) $role->getKey()] = true;
            }

            $set = [];
            foreach ($user->getRelation('permissions') as $permission) {
                if ($permission->guard_name === $guard) {
                    $set[(string) $permission->name] = true;
                }
            }

            if ($roleIds !== []) {
                foreach (app(PermissionRegistrar::class)->getPermissions(['guard_name' => $guard]) as $permission) {
                    if (isset($set[(string) $permission->name])) {
                        continue;
                    }
                    foreach ($permission->roles as $role) {
                        if (isset($roleIds[(string) $role->getKey()])) {
                            $set[(string) $permission->name] = true;
                            break;
                        }
                    }
                }
            }

            return $set;
        } catch (\Throwable) {
            return null;
        }
    }

    private function isRowFree(Model $row): bool
    {
        return $this->rowFree[$row::class] ??= \Illuminate\Support\Facades\Gate::getPolicyFor($row) instanceof \App\Core\Contracts\RowFreePolicy;
    }

    /** @param  array<int, mixed>  $arguments */
    private function key(mixed $user, string $ability, array $arguments): ?string
    {
        if ($arguments !== [] || ! $user instanceof Model || ! $user instanceof Authorizable) {
            return null;
        }

        $generation = $this->window->generation();

        if ($generation === null) {
            return null;
        }

        if ($generation !== $this->generation) {
            $this->generation = $generation;
            $this->answers = [];
            $this->held = [];
            $this->pins = [];
        }

        $list = $this->registrarPermissions();

        if ($list === null) {
            return null;
        }

        $roles = $user->relationLoaded('roles') ? $user->getRelation('roles') : null;
        $perms = $user->relationLoaded('permissions') ? $user->getRelation('permissions') : null;

        foreach ([$user, $list, $roles, $perms] as $object) {
            if (is_object($object)) {
                $this->pins[spl_object_id($object)] = $object;
            }
        }

        return implode('|', [
            $ability,
            $user::class, (string) $user->getKey(), spl_object_id($user),
            (string) CompanyContext::id(), (string) CompanyContext::branchId(),
            (string) app(PermissionRegistrar::class)->getPermissionsTeamId(),
            spl_object_id($list), $roles === null ? '-' : spl_object_id($roles), $perms === null ? '-' : spl_object_id($perms),
        ]);
    }

    /** spatie's loaded permission list (a new object after every forget) — null while not loaded */
    private function registrarPermissions(): ?object
    {
        try {
            $this->registrarList ??= new \ReflectionProperty(PermissionRegistrar::class, 'permissions');
            $list = $this->registrarList->getValue(app(PermissionRegistrar::class));
        } catch (\Throwable) {
            return null;
        }

        return is_object($list) ? $list : null;
    }
}
