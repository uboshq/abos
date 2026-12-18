<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\TableBooking;

/**
 * ⭐ মেঝের ছবি — প্রতিটা টেবিল এখন কোন অবস্থায় (১৭ ডিসেম্বর ২০২৬)।
 * ⓘ অগ্রাধিকার: বসা (খোলা অর্ডার) > সংরক্ষিত (শিগগির বুকিং) > পরিষ্কার বাকি > খালি; বন্ধ টেবিল = off।
 */
final class FloorBoard
{
    public const FREE = 'free';

    public const OCCUPIED = 'occupied';

    public const RESERVED = 'reserved';

    public const CLEANING = 'cleaning';

    public const OFF = 'off';

    /** ⓘ অবস্থা → ব্যাজের রং ([[x-ui.badge]]) */
    public const TONES = [self::FREE => 'success', self::OCCUPIED => 'danger', self::RESERVED => 'info', self::CLEANING => 'pending', self::OFF => 'draft'];

    /** @return array<int, string> টেবিল id => অবস্থা */
    public function statesFor(int $branchId): array
    {
        $seated = $this->liveOrders($branchId);
        $reserved = $this->reservedSoon($branchId);
        $states = [];
        foreach (DiningTable::query()->where('branch_id', $branchId)->get() as $table) {
            $states[$table->id] = match (true) {
                ! $table->is_active => self::OFF,
                isset($seated[$table->id]) => self::OCCUPIED,
                isset($reserved[$table->id]) => self::RESERVED,
                $table->needs_cleaning => self::CLEANING,
                default => self::FREE,
            };
        }

        return $states;
    }

    /** @return array<int, RestOrder> টেবিল id => খোলা বা বিলে-তোলা অর্ডার */
    public function liveOrders(int $branchId): array
    {
        return RestOrder::query()->with(['lines', 'waiter'])->where('branch_id', $branchId)->whereNotNull('table_id')
            ->whereIn('status', RestOrder::LIVE)->get()->keyBy('table_id')->all();
    }

    /**
     * @return array<int, true> টেবিল id => আগামী এক ঘণ্টায় বুকিং আছে
     * ⓘ বুকিং ([[TableBooking]]) না থাকলে খালি।
     */
    public function reservedSoon(int $branchId): array
    {
        return TableBooking::query()->where('branch_id', $branchId)->whereNotNull('table_id')
            ->where('status', TableBooking::BOOKED)
            ->whereBetween('starts_at', [now()->subMinutes(15), now()->addHour()])
            ->pluck('table_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }
}
