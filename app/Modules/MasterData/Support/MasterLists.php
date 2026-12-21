<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Support;

use App\Core\Contracts\ChoosesShopKinds;
use App\Core\Platform\BusinessKinds;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;

/**
 * ⭐ Which master lists a company's menu shows (owner, 20 Dec 2026: "দোকানের টাইপ অনুযায়ী").
 *
 * - The full list ([[SETTING]], "পূর্ণ মাস্টার তালিকা") - on by default in ABOS/Adi (nothing changes there), off in Managio. Off,
 *   a shop sees only what it uses: product lists, payment methods and banks, staff, persons and reason codes. The rest leave
 *   the menu; their own screens answer 404 (the rows name the setting), a link to another module's screen only leaves the menu.
 * - Shown by kind, whatever the switch: the pharmacy lists (generic, strength, dosage form, drug class, manufacturer) where the
 *   company sells medicine, product attributes (size, colour, storage …) where its goods come in variants.
 *
 * ⓘ "Its kinds" = the counter kinds of its business kinds ([[BusinessKinds::merged()]]) and the counter kinds switched on
 *   ([[ChoosesShopKinds]]). A company that names none of either - we do not know what it sells - sees them all.
 */
final class MasterLists
{
    public const SETTING = 'master_data.full_list';

    /** @var list<string> counter kinds whose goods come in sizes, colours or storage sizes ([[\App\Modules\Pos\Catalogue\KindCatalogue]] codes) */
    public const ATTRIBUTE_COUNTERS = ['electronics', 'mobile_phone', 'computer_it', 'device_repair', 'cosmetics', 'online_pickup', 'wholesale'];

    /** @var list<string> */
    public const PHARMACY_COUNTERS = ['pharmacy'];

    public static function full(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, config('abos.edition') !== 'managio');
    }

    /**
     * the warehouses link borrowed from Inventory: the full list AND Inventory's own "full stock method" switch (inventory.full_process).
     * The owner's 20 Dec Managio trim takes the warehouse screen away while that switch is off (its address says 404); the borrowed
     * row kept showing it under Masters (Mac rt21v2: AManagioShopSeesOnlyItsOwnScreensTest). Read by key, as StockProcess::full() does.
     */
    public static function warehouses(): bool
    {
        return self::full() && (bool) app(SettingsService::class)->get('inventory.full_process', true);
    }

    /** the lists a shop without the full list does not see - their rows leave the menu */
    public static function notFull(): bool
    {
        return ! self::full();
    }

    public static function pharmacy(): bool
    {
        return self::full() || self::sells(self::PHARMACY_COUNTERS);
    }

    public static function attributes(): bool
    {
        return self::full() || self::sells(self::ATTRIBUTE_COUNTERS);
    }

    /** @param  list<string>  $counters */
    private static function sells(array $counters): bool
    {
        $mine = self::counters();

        return $mine === null || array_intersect($mine, $counters) !== [];
    }

    /** @return list<string>|null the company's counter kinds; null = none named, so unknown */
    private static function counters(): ?array
    {
        // ⓘ read fresh each time (six menu rows ask): a kind or a counter kind changed earlier in the same request must count
        $company = CompanyContext::id() === null ? null : Company::query()->find(CompanyContext::id());
        if ($company === null) {
            return null;
        }

        $kinds = array_values(array_filter($company->businessKinds(), BusinessKinds::exists(...)));
        $fromKinds = $kinds === [] ? [] : (BusinessKinds::merged($kinds)['pos'] ?? []);
        $switchedOn = app()->bound(ChoosesShopKinds::class) ? app(ChoosesShopKinds::class)->on($company) : [];
        $all = array_values(array_unique([...$fromKinds, ...array_map('strval', $switchedOn)]));

        return $all === [] ? null : $all;
    }
}
