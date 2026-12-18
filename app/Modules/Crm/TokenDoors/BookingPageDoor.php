<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Models\BookingPage;

/**
 * ⭐ বুকিং লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ চাবি ৪০ অক্ষরের টোকেন; বন্ধ বুকিং-পাতা মরা।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class BookingPageDoor implements OpensByToken
{
    public function module(): string
    {
        return 'crm';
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
        return 'সাক্ষাতের বুকিং-পাতা — কেবল খালি সময় দেখা আর একটা সময় নেওয়া';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $page = BookingPage::query()->withoutGlobalScopes()->where('token', $token)->first();

        return $page === null || ! $page->is_active ? null : new TokenDoorKey((int) $page->company_id, $page->branch_id === null ? null : (int) $page->branch_id, $page);
    }
}
