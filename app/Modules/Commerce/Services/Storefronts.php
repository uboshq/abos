<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontDomain;
use App\Modules\Commerce\Models\StorefrontWarehouse;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * দোকানের জীবন: খসড়া → চালু → বন্ধ, ঠিকানা আর গুদাম (NEXUS StorefrontService-এর নিয়ম, ABOS-এর ধরনে)।
 *
 * ── চালু করার আগে যা লাগে ───────────────────────────────────────────
 * - দামের তালিকা: না থাকলে কোনো পণ্যের দাম নেই, আর [[ShopShelf]] সব লুকায় — খালি দোকান চালু করে লাভ নেই।
 * - অন্তত একটা গুদাম: না থাকলে কিছুই বিক্রয়যোগ্য নয়।
 * - প্রধান ঠিকানা।
 *
 * ⓘ চালু হলে গুগলের জন্য দরজা খোলে (noindex বন্ধ); বন্ধ হলে আবার বন্ধ হয়। খসড়া দোকান কখনো গুগলে আসে না।
 * ⛔ গুদাম দোকানের শাখার হতে হবে, বা কোম্পানির সব শাখার (শাখা খালি)। অন্য শাখার মাল এই দোকানে বেচলে
 *   শাখার হিসাব মিলত না — মালিকের নিয়মে প্রতিটা শাখার হিসাব আলাদা।
 */
final class Storefronts
{
    use ReadsTheRowUnderLock;

    public function goLive(Storefront $shop): Storefront
    {
        $this->assertMove($shop, StorefrontStatus::LIVE);

        $missing = match (true) {
            $shop->price_list_id === null => 'no_price_list',
            ! $shop->warehouses()->exists() => 'no_warehouse',
            ! $shop->domains()->where('is_primary', true)->exists() => 'no_domain',
            default => null,
        };

        if ($missing !== null) {
            throw ValidationException::withMessages(['status' => __('commerce::shop.refuse.'.$missing)]);
        }

        $shop->forceFill(['status' => StorefrontStatus::LIVE, 'noindex' => false, 'live_at' => now(), 'closed_at' => null])->save();

        return $shop;
    }

    public function close(Storefront $shop): Storefront
    {
        // ⛔ দোকানের সারিতে তালা, অবস্থা তালার ভেতরে আবার — দুই ক্লিক বা দুই কর্মী একসাথে বন্ধ করলে একবারই (sv23 লাল)
        return DB::transaction(function () use ($shop): Storefront {
            $fresh = Storefront::acrossBranches()->lockForUpdate()->findOrFail($shop->id);
            $this->assertMove($fresh, StorefrontStatus::CLOSED);
            $fresh->forceFill(['status' => StorefrontStatus::CLOSED, 'noindex' => true, 'closed_at' => now()])->save();

            return $fresh;
        });
    }

    /**
     * ঠিকানা যোগ। প্রধান হলে আগের প্রধানটা আর প্রধান থাকে না। ঠিকানা ছোট হাতের অক্ষরে, `http://` আর শেষের `/` ছাড়া।
     */
    public function addDomain(Storefront $shop, string $host, bool $primary = false): StorefrontDomain
    {
        $host = strtolower(trim((string) preg_replace('#^https?://#i', '', trim($host)), '/'));

        // ⓘ অন্য কোম্পানির দোকানেও একই ঠিকানা চলে না — একটা ঠিকানা একটাই দোকান খোলে
        if (StorefrontDomain::query()->withoutGlobalScopes()->where('host', $host)->exists()) {
            throw ValidationException::withMessages(['host' => __('commerce::shop.refuse.host_taken', ['host' => $host])]);
        }

        return DB::transaction(function () use ($shop, $host, $primary): StorefrontDomain {
            $first = ! $shop->domains()->exists();

            if ($primary && ! $first) {
                $shop->domains()->update(['is_primary' => false]);
            }

            return $shop->domains()->create([
                'company_id' => $shop->company_id,
                'host' => $host,
                'is_primary' => $primary || $first,
            ]);
        });
    }

    public function addWarehouse(Storefront $shop, Warehouse $warehouse): StorefrontWarehouse
    {
        if ($warehouse->branch_id !== null && (int) $warehouse->branch_id !== (int) $shop->branch_id) {
            throw ValidationException::withMessages(['warehouse_id' => __('commerce::shop.refuse.warehouse_elsewhere')]);
        }

        return $shop->warehouses()->firstOrCreate(
            ['warehouse_id' => $warehouse->id],
            ['company_id' => $shop->company_id],
        );
    }

    private function assertMove(Storefront $shop, StorefrontStatus $to): void
    {
        if (! in_array($to, $shop->status->canMoveTo(), true)) {
            throw ValidationException::withMessages(['status' => __('commerce::shop.refuse.move', [
                'from' => __('commerce::shop.status.'.$shop->status->value),
                'to' => __('commerce::shop.status.'.$to->value),
            ])]);
        }
    }
}
