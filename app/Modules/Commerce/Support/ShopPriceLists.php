<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\PriceList;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ The shop's own price list never reprices the counter (CO, 22 Dec 2026).
 *
 * <p>A price list that names no customer, no customer type and no area is a GENERAL list: the counter's price engine
 * ([[SalesPrice::listsFor()]], 5 Oct 2026) reads it for every customer. Given to a shop, a lower web price would then
 * silently become every counter bill's standard price, and the price guard would let it through. The shop itself
 * reads its lists by id ([[ShopShelf]]), so a list tied to a customer type nobody at the counter has still prices
 * the web, and only the web.
 *
 * <p>⛔ The rule lives here, in Commerce: Sales pricing does not know about shops (boundary rule).
 * ⓘ [[webOnly()]] ties a list to the "web buyers only" type; the shop form refuses a general list instead of
 *   changing someone's list behind their back ([[ShopController]], [[TradeCatalogs]]).
 */
final class ShopPriceLists
{
    /** The customer type that only web lists carry; no customer is given it, so the counter never reads such a list. */
    public const WEB_TYPE = 'WEB-ONLY';

    public static function isGeneral(PriceList $list): bool
    {
        return $list->customer_id === null && $list->party_type_id === null && $list->location_id === null;
    }

    /** Refuse a general list for one of the shop's price-list fields, with the way out in the message. */
    public static function assertNotGeneral(?int $listId, string $field): void
    {
        if ($listId === null) {
            return;
        }

        $list = PriceList::query()->find($listId);

        if ($list !== null && self::isGeneral($list)) {
            throw ValidationException::withMessages([$field => __('commerce::shop.refuse.general_price_list', ['list' => $list->code])]);
        }
    }

    /** Ties a general list to the web-only customer type (made once per company); a list already aimed at someone is left alone. */
    public static function webOnly(PriceList $list): PriceList
    {
        if (! self::isGeneral($list)) {
            return $list;
        }

        $type = PartyType::query()->firstOrCreate(['code' => self::WEB_TYPE], [
            'name_en' => 'Web price lists only', 'name_bn' => 'শুধু ওয়েবের দর তালিকা', 'applies_to' => 'customer', 'is_active' => true,
        ]);
        $list->forceFill(['party_type_id' => $type->id])->save();

        return $list;
    }
}
