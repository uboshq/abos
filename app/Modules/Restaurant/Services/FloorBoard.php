<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Modules\Restaurant\Models\DiningTable;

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
        $states = [];
        foreach (DiningTable::query()->where('branch_id', $branchId)->get() as $table) {
            $states[$table->id] = ! $table->is_active ? self::OFF : ($table->needs_cleaning ? self::CLEANING : self::FREE);
        }

        return $states;
    }
}
