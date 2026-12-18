<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Models\BranchProfile;

/**
 * ⭐ বিউটি — শাখার চেক-ইন ট্যাবলেটের দরজা ([[\App\Http\Middleware\TokenDoor]]): চাবি শাখার এলোমেলো ৪০-অক্ষরের টোকেন, রাখা হয় কেবল
 *   sha256। নতুন চাবি দিলে পুরোনোটা আর খোলে না।
 */
final class BeautyKioskDoor implements OpensByToken
{
    public function module(): string
    {
        return 'beauty';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'Beauty branch check-in tablet: the guest types a phone number; shows only "you are checked in" or a walk-in token number, never a name list or anyone else\'s booking';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $profile = BranchProfile::query()->withoutGlobalScopes()->where('kiosk_token_hash', hash('sha256', $token))->first(['company_id', 'branch_id']);

        return $profile === null ? null : new TokenDoorKey((int) $profile->company_id, (int) $profile->branch_id, (int) $profile->branch_id);
    }
}
