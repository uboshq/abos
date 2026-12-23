<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Support;

use App\Core\Contracts\ChoosesShopKinds;
use App\Core\Contracts\PresetsPartyKinds;
use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Platform\BusinessKinds;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Services\RoleTemplateRegistry;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * ⭐ Picking a business kind sets the rest up (owner's order, 20 Dec 2026). The list: [[config/business_kinds.php]].
 *   1. modules: the kind's on, every other switchable one off (full access: all on) - [[PlatformModules::presetChanges()]];
 *   2. the "+" menu follows the kind's family on its own ([[\App\Core\Support\CreateMenu]]), as do the default customer and
 *      supplier kinds ([[PresetsPartyKinds]]);
 *   3. seats: the kind's default, only when neither the company nor its plan already names a number;
 *   4. roles: the kind's roles that the company does not have yet, with their permissions (an existing role is never touched);
 *   5. settings: the kind's own, e.g. lots always on in a depot, off in a shop; and the dealer screens (dealer list, bindings, field
 *      force) from the family - off in a shop, on in a depot and in full access or no family ([[DEALER_SCREENS]], CO 20 Dec 2026);
 *   plus the counter's shop kinds (a mobile shop's counter asks for the IMEI) - [[ChoosesShopKinds]].
 *
 * ⭐ Several kinds at once (owner, 20 Dec 2026): one plan, the union of them all - [[BusinessKinds::merged()]]; the company keeps
 *   the list ([[Company::businessKinds()]]). One kind is a list of one, so every older caller works unchanged.
 * ⓘ preview() changes nothing; apply() changes exactly what preview() lists, in one transaction, each change in the platform log.
 * ⛔ It switches and starts; it never deletes a role, a user or a record. A module switched off keeps its data.
 */
final class BusinessKindSetup implements SetsUpABusinessKind
{
    private const GUARD = 'web';

    /** ⓘ the Customer module's switch ([[\App\Modules\Customer\Support\DealerScreens::SETTING]]) - named, not imported: a setting key */
    private const DEALER_SCREENS = 'customer.dealer_screens';

    /**
     * ⓘ the depot-only screens a shop's menu should not carry (CO, 20 Dec 2026, mgo demo walk) - module switches, named not imported:
     *   Sales distribution (routes, dealer targets, schemes, deposit notices …) and shipments, Purchase requisitions/RFQs and contracts.
     *   Off in a shop, on in a depot and in full access.
     */
    private const DEPOT_SCREENS = ['sales.distribution_screens', 'sales.screen_shipments', 'purchase.screen_requisitions', 'purchase.screen_contracts', 'purchase.full_process'];

    /** ⓘ the counter's device-shop screens (IMEI lookup, warranty, EMI, instalments) - on only where the kind's counter sells devices */
    private const DEVICE_SCREENS = 'pos.device_screens';

    /** ⓘ the counter's shop kinds that sell devices ([[\App\Modules\Pos\Catalogue\KindCatalogue]] codes) */
    private const DEVICE_COUNTERS = ['electronics', 'mobile_phone', 'computer_it', 'device_repair'];

    /** ⓘ layaway and pre-orders - off where the counter is only a restaurant's (a table bill is not reserved for later) */
    private const ADVANCE_SCREENS = 'pos.advance_screens';

    /** ⓘ the Sales module's switch ([[\App\Modules\Sales\Services\CounterRefunds::decide()]]) - the owner's own refund needs no second approval; on by default and in a shop, off in a depot */
    private const REFUND_OWNER_SELF = 'sales.refund.owner_self';

    public function __construct(
        private readonly PlatformModules $modules,
        private readonly ChoosesShopKinds $shopKinds,
        private readonly SettingsService $settings,
        private readonly RoleTemplateRegistry $templates,
    ) {}

    public function preview(Company $company, string|array $kind): array
    {
        $kinds = $this->kinds($kind);
        $spec = BusinessKinds::merged($kinds);
        $codes = $this->modules->codesByKey();

        $moduleChanges = $this->modules->presetChanges($company, $kinds);
        $on = $off = [];
        foreach ($moduleChanges as $key => $state) {
            if ($state) {
                $on[] = $codes[$key] ?? $key;
            } else {
                $off[] = $codes[$key] ?? $key;
            }
        }

        [$posOn, $posOff] = $this->posChanges($company, $spec['pos']);

        $from = $company->businessKinds();

        return [
            // ⓘ 'kind' / 'from' stay one name (the first) for older readers; 'kinds' / 'from_kinds' are the whole lists
            'kind' => $kinds[0],
            'kinds' => $kinds,
            'from' => $from[0] ?? null,
            'from_kinds' => $from,
            'family' => $spec['family'] ?? (config('abos.edition') === 'managio' ? 'shop' : 'depot'),
            'modules_on' => $on,
            'modules_off' => $off,
            'pos_on' => $posOn,
            'pos_off' => $posOff,
            'seats' => $this->seats($company, $spec['seats']),
            'roles' => $this->missingRoles($company, $spec['roles']),
            // ⓘ the kind's own list wins; else the family decides (only a shop has no dealers)
            // ⭐ মালিক নিজে টাকা ফেরত দিলে দ্বিতীয় অনুমোদন নয় — দোকানে চালু, ডিপোতে বন্ধ; ধরন-পরিবার না থাকলে ছোঁয়া নয় (ডিফল্ট চালু)
            //   (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[REFUND_OWNER_SELF]])
            'settings' => $this->settingChanges($company, $spec['settings'] + [
                self::DEALER_SCREENS => ($spec['family'] ?? null) !== 'shop',
            ] + (isset($spec['family']) ? [self::REFUND_OWNER_SELF => $spec['family'] === 'shop'] : [])
              + $this->screenSwitches($spec)),
        ];
    }

    public function apply(Company $company, string|array $kind, ?User $by): array
    {
        $plan = $this->preview($company, $kind);
        $kinds = $plan['kinds'];
        $spec = BusinessKinds::merged($kinds);
        // ⓘ the platform log's reason: the kinds by name, comma-separated
        $kind = implode(',', $kinds);

        DB::transaction(function () use ($company, $kinds, $kind, $by, $plan, $spec): void {
            if ($plan['from_kinds'] !== $kinds) {
                $company->forceFill(['business_type' => $kinds[0], 'business_kinds' => $kinds])->save();
                PlatformEvent::write($by, (int) $company->id, 'business_kind', 'business_type', implode(',', $plan['from_kinds']) ?: null, $kind);
            }

            $this->modules->preset($company, $kinds, $by);

            if ($spec['pos'] !== null && ($plan['pos_on'] !== [] || $plan['pos_off'] !== [])) {
                $this->shopKinds->choose($company, $this->shopKinds->known($company, $spec['pos']), $by?->id);
                PlatformEvent::write($by, (int) $company->id, 'business_kind', 'pos_kinds', implode(',', $plan['pos_off']), implode(',', $plan['pos_on']), $kind);
            }

            if ($plan['seats']['source'] === 'kind' && $plan['seats']['to'] !== $plan['seats']['now']) {
                $company->forceFill(['max_users' => $plan['seats']['to']])->save();
                PlatformEvent::write($by, (int) $company->id, 'business_kind', 'max_users', null, (string) $plan['seats']['to'], $kind);
            }

            $this->startRoles($company, $plan['roles']);
            foreach ($plan['roles'] as $role) {
                PlatformEvent::write($by, (int) $company->id, 'business_kind', 'role', null, $role, $kind);
            }

            CompanyContext::forCompany((int) $company->id, function () use ($plan): void {
                foreach ($plan['settings'] as $key => $change) {
                    $this->settings->set($key, $change['to']);
                }
            });
            foreach ($plan['settings'] as $key => $change) {
                PlatformEvent::write($by, (int) $company->id, 'business_kind', $key, $this->text($change['from']), $this->text($change['to']), $kind);
            }

            // ⓘ customers and suppliers: a depot starts with distributors and principals, a shop with walk-in customers
            // ⓘ several kinds: the family decides the defaults, so a depot among them speaks for all
            if (app()->bound(PresetsPartyKinds::class)) {
                app(PresetsPartyKinds::class)->presetFor($company, $this->speaksForTheFamily($kinds, $spec['family']));
            }
        });

        return $plan;
    }

    /**
     * ⭐ the screens a kind keeps or drops (CO, 20 Dec 2026): a kind's own 'settings' still win (they come first in preview()).
     * ⓘ like the dealer screens: a depot or full access (no family) opens the depot screens again, a kind with no counter list (a
     *   depot, full access) opens every counter screen again - picking full access after a shop kind gives everything back.
     *
     * @param  array{family: ?string, pos: ?list<string>}  $spec
     * @return array<string, bool>
     */
    private function screenSwitches(array $spec): array
    {
        $out = [];
        $shop = ($spec['family'] ?? null) === 'shop';

        foreach (self::DEPOT_SCREENS as $key) {
            $out[$key] = ! $shop;
        }

        $pos = $spec['pos'];
        $out[self::DEVICE_SCREENS] = $pos === null || array_intersect($pos, self::DEVICE_COUNTERS) !== [];

        // ⭐ ক্রয়ের ভাগ (২২ ডিসেম্বর ২০২৬) — কাউন্টার থাকলে দোকান ভাগ, রেস্টুরেন্টের কাউন্টারে রেস্টুরেন্ট ভাগ; ফ্যাক্টরি ভাগ আসে
        //   ধরনের নিজের 'settings' থেকে (কারখানা), নইলে বন্ধ — ধরনের নিজের সেটিং আগে বসে, তাই সেটাই জেতে
        $out['purchase.part_shop'] = $shop || $pos !== null;
        $out['purchase.part_restaurant'] = in_array('restaurant', (array) $pos, true);
        $out['purchase.part_factory'] = false;
        $out[self::ADVANCE_SCREENS] = $pos !== ['restaurant'];

        return $out;
    }

    /**
     * @param  string|list<string>  $kind
     * @return list<string>
     */
    private function kinds(string|array $kind): array
    {
        foreach ((array) $kind as $one) {
            if (! BusinessKinds::exists((string) $one)) {
                throw new \InvalidArgumentException("Unknown business kind '{$one}'. The list is config/business_kinds.php.");
            }
        }
        if ((array) $kind === []) {
            throw new \InvalidArgumentException('No business kind given. The list is config/business_kinds.php.');
        }

        return BusinessKinds::normalise($kind);
    }

    /** @param  list<string>  $kinds  the first kind of the merged family - the one the party kinds' defaults follow */
    private function speaksForTheFamily(array $kinds, ?string $family): string
    {
        foreach ($kinds as $kind) {
            if (BusinessKinds::family($kind) === $family) {
                return $kind;
            }
        }

        return $kinds[0];
    }

    /**
     * @param  list<string>|null  $want
     * @return array{0: list<string>, 1: list<string>}
     */
    private function posChanges(Company $company, ?array $want): array
    {
        if ($want === null) {
            return [[], []];
        }
        $now = $this->shopKinds->on($company);
        $want = $this->shopKinds->known($company, $want);

        return [array_values(array_diff($want, $now)), array_values(array_diff($now, $want))];
    }

    /** @return array{now: ?int, to: ?int, source: string} source: company · plan · kind */
    private function seats(Company $company, int $default): array
    {
        $own = $company->max_users;
        if ($own !== null) {
            return ['now' => (int) $own, 'to' => (int) $own, 'source' => 'company'];
        }
        $plan = $company->platformPlan?->max_users;
        if ($plan !== null) {
            return ['now' => (int) $plan, 'to' => (int) $plan, 'source' => 'plan'];
        }

        return ['now' => null, 'to' => $default, 'source' => 'kind'];
    }

    /**
     * @param  list<string>  $roles
     * @return list<string> the kind's roles the company does not have yet
     */
    private function missingRoles(Company $company, array $roles): array
    {
        // ⓘ নাম মেলে বড়-ছোট হাত না দেখে — ডাটাবেজ যেভাবে মেলায় (আর Role::create যেভাবে "আছে" বলে):
        //   পুরনো কোম্পানির "manager" আছে, তালিকায় "Manager" — আগে "নেই" ভেবে বানাতে গিয়ে RoleAlreadyExists, 500 (mgo ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬)
        $have = Role::query()->where('guard_name', self::GUARD)->where('company_id', (int) $company->id)->whereIn('name', $roles)
            ->pluck('name')->map(fn ($n): string => mb_strtolower((string) $n))->all();

        return array_values(array_filter($roles, fn (string $r): bool => ! in_array(mb_strtolower($r), $have, true) && $this->permissionsOf($r) !== []));
    }

    /** @param  list<string>  $roles */
    private function startRoles(Company $company, array $roles): void
    {
        if ($roles === []) {
            return;
        }
        CompanyContext::forCompany((int) $company->id, function () use ($roles): void {
            foreach ($roles as $name) {
                $role = Role::create(['name' => $name, 'guard_name' => self::GUARD]);
                $role->givePermissionTo(Permission::query()->where('guard_name', self::GUARD)->whereIn('name', $this->permissionsOf($name))->pluck('name')->all());
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return list<string> a module template's permissions, else the list's own (made_roles) */
    private function permissionsOf(string $role): array
    {
        return $this->templates->all()[$role] ?? BusinessKinds::madeRole($role);
    }

    /**
     * @param  array<string, mixed>  $wanted
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function settingChanges(Company $company, array $wanted): array
    {
        return CompanyContext::forCompany((int) $company->id, function () use ($wanted): array {
            $out = [];
            foreach ($wanted as $key => $to) {
                $from = $this->settings->get((string) $key);
                if ($this->text($from) !== $this->text($to)) {
                    $out[(string) $key] = ['from' => $from, 'to' => $to];
                }
            }

            return $out;
        });
    }

    private function text(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? 'on' : 'off',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }
}
