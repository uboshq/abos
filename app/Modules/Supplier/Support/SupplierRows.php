<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Support;

use App\Modules\MasterData\Support\PartyKinds;

/**
 * ⭐ Which supplier list rows a company's menu shows (owner, 20 Dec 2026).
 *
 * ABOS/Adi: one row per kind - principal, manufacturer, direct supplier, individual seller, service provider, carrier.
 * Managio: the supplier list is one row called just "Supplier" - it holds the direct suppliers and every supplier with no kind
 *   (most of a shop's), plus any principal from before ([[\App\Modules\Supplier\Models\Supplier::listCodes()]]); then the
 *   individual seller and the service provider. ⛔ The direct supplier row is not shown there twice.
 */
final class SupplierRows
{
    /** Managio's one "Supplier" row - the whole supplier list */
    public static function managioList(): bool
    {
        return PartyKinds::isManagio();
    }

    /**
     * ⓘ The supplier list's words: "principal" in ABOS/Adi, just "supplier" in Managio (no principals there) - one place, so the
     *   list title, the new button, the form and the dashboard never say different things.
     *
     * @param  string  $key  new | edit | list | name_en | name_bn
     */
    public static function word(string $key): string
    {
        $abos = ['new' => 'supplier::action.new', 'edit' => 'supplier::action.edit', 'list' => 'supplier::menu.suppliers',
            'name_en' => 'supplier::field.principal_name_en', 'name_bn' => 'supplier::field.principal_name_bn'];
        $managio = ['new' => 'supplier::action.new_managio', 'edit' => 'supplier::action.edit_managio', 'list' => 'supplier::menu.managio_list',
            'name_en' => 'supplier::field.supplier_name_en', 'name_bn' => 'supplier::field.supplier_name_bn'];

        return (string) __((PartyKinds::isManagio() ? $managio : $abos)[$key]);
    }

    /** the direct supplier's own row - outside Managio, where the company has the kind on */
    public static function directSupplier(): bool
    {
        return ! PartyKinds::isManagio() && PartyKinds::isOn('GENERAL');
    }
}
