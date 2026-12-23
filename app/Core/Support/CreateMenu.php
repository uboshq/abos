<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Module\ModuleRegistry;
use App\Core\Platform\BusinessKinds;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Collection;
use Throwable;

/**
 * ⭐ What the top bar "+" offers this company (owner's order, MRG live, 20 Dec 2026): a shop sees a shop's rows, a depot a depot's.
 *   The list itself is [[config/create_menu.php]] - one place to change; this class only picks and checks.
 *
 * Kind: the family of the company's business type ([[config/business_kinds.php]]) when it names one, else the edition
 *   (Managio → shop, ABOS → depot).
 * A row shows only when: the user may (its permission or policy), its module is on, its menu setting (if any) is on, and its
 *   address can be built - a row whose route needs a missing parameter drops out instead of breaking every page.
 * ⛔ Only the menu: no route is closed here.
 */
final class CreateMenu
{
    public const GROUPS = ['sales', 'purchase', 'inventory', 'accounts'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ModuleRegistry $registry,
        private readonly MenuSwitches $switches,
    ) {}

    /** the company's business type, '' when none */
    public function businessType(): string
    {
        $id = CompanyContext::id();
        if ($id === null) {
            return '';
        }
        // ⛔ the shell draws this on every page: a database without the column (an older copy) falls back to the edition, never a 500
        try {
            return strtolower((string) (Company::query()->whereKey($id)->value('business_type') ?? ''));
        } catch (Throwable) {
            return '';
        }
    }

    /** 'shop' or 'depot' */
    /**
     * ⭐ the company's kinds - several since 20 Dec 2026 ([[Company::businessKinds()]]); an older database without the list column
     *   falls back to the one kind
     *
     * @return list<string>
     */
    public function businessKinds(): array
    {
        $id = CompanyContext::id();
        if ($id === null) {
            return [];
        }
        try {
            $company = Company::query()->whereKey($id)->first(['id', 'business_type', 'business_kinds']);
        } catch (Throwable) {
            $one = $this->businessType();

            return $one === '' ? [] : [$one];
        }

        return array_values(array_filter(array_map('strtolower', $company?->businessKinds() ?? []), BusinessKinds::exists(...)));
    }

    public function kind(): string
    {
        // ⓘ several kinds: one family for all (depot if any is a depot) - [[BusinessKinds::merged()]]
        $kinds = $this->businessKinds();
        $kind = $kinds === [] ? null : BusinessKinds::merged($kinds)['family'];

        return is_string($kind) ? $kind : (string) (config('create_menu.edition')[(string) config('abos.edition')] ?? 'depot');
    }

    /** @return list<string> the row ids this company's "+" lists, in order */
    public function ids(): array
    {
        // ⓘ the "+" items of every kind the company has, together
        $kinds = $this->businessKinds();
        $ids = [...(config('create_menu.lists')[$this->kind()] ?? []), ...($kinds !== [] ? BusinessKinds::merged($kinds)['plus'] : [])];

        return array_values(array_unique(array_filter($ids, fn ($id) => isset(config('create_menu.rows')[$id]))));
    }

    /** @return Collection<string, Collection<int, array<string, mixed>>> rows with their 'href', grouped sales · purchase · inventory · accounts */
    public function groups(?User $user): Collection
    {
        $rows = config('create_menu.rows');

        return collect($this->ids())
            ->map(fn (string $id) => $this->usable($user, ['id' => $id, ...$rows[$id]]))
            ->filter()
            ->sortBy(fn (array $e) => array_search($e['group'], self::GROUPS, true), SORT_REGULAR)
            ->groupBy('group');
    }

    /**
     * ⭐ একটা "+" সারির ঠিকানা — কোম্পানির ধরনের "+" তালিকায় থাকুক বা না থাকুক, বাকি সব পাহারা একই (চাবি, মডিউল, সেটিং,
     *   এক-শাখা, রুট)। তালিকার নিজের বোতামের জন্য: মেনু ছাঁটাইয়ে (নিয়ম ক) মেনু থেকে সরা সারি কেবল কিছু ধরনের "+"-এ থাকে —
     *   ভিজিটিং কার্ড ডিপো/অনলাইনে, একসাথে অনেক ডিভাইস সার্ভিস সেন্টারে; বাকিদের জন্য তালিকার বোতাম (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬)।
     */
    public function href(?User $user, string $id): ?string
    {
        $row = config('create_menu.rows')[$id] ?? null;

        return is_array($row) ? ($this->usable($user, ['id' => $id, ...$row])['href'] ?? null) : null;
    }

    /**
     * @param  array<string, mixed>  $e
     * @return array<string, mixed>|null
     */
    private function usable(?User $user, array $e): ?array
    {
        if (! $this->allowed($user, $e['can'] ?? null) || ! $this->moduleOn($e['module'] ?? null)
            || (($e['setting'] ?? null) && ! (bool) $this->settings->get($e['setting'], true))
            // ⭐ এক কোম্পানি + এক শাখা — "শাখায় স্থানান্তর" নেই ([[Tenancy::hides()]])
            || Tenancy::hides((string) ($e['route'] ?? ''), (array) ($e['params'] ?? []))) {
            return null;
        }

        try {
            $e['href'] = route($e['route'], $e['params'] ?? []);
        } catch (Throwable) {
            return null;
        }

        return $e;
    }

    /** @param  string|array{0: string, 1: string}|null  $can */
    private function allowed(?User $user, string|array|null $can): bool
    {
        if ($can === null) {
            return true;
        }
        if ($user === null) {
            return false;
        }

        return is_array($can) ? $user->can($can[0], $can[1]) : $user->can($can);
    }

    private function moduleOn(?string $code): bool
    {
        $module = $code === null ? null : $this->registry->get($code);

        // ⓘ a module this build does not have: its route is missing too, and the row drops out when its address is built
        return $module === null || $this->switches->moduleIsOn($this->settings, $module);
    }
}
