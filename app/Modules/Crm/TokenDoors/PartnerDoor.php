<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Services\PartnerDesk;

/**
 * ⭐ পার্টনার-পোর্টালের দরজা (CRM তৃতীয় ফাঁক ২০; ২০ ডিসেম্বর ২০২৬ [[TokenDoor]]-এর পেছনে — OPEN_TO_THE_WORLD-এর ৬ সারি এক ধরনে)।
 *
 * ⓘ চাবি পার্টনারের ৪০ অক্ষরের ব্যক্তিগত লিংক (ডাটাবেজে কেবল sha256, [[PartnerDesk::byDoor()]]); বন্ধ পার্টনারে null → ৪০৪।
 * ⓘ দরজা খুললেও ভেতরে নিজের পাসওয়ার্ড লাগে — সেশন, পাসওয়ার্ড আর নিজের রেজিস্ট্রেশনের সীমা নিয়ন্ত্রকে ([[PartnerPortalController]], দুই স্তর)।
 */
final class PartnerDoor implements OpensByToken
{
    public function __construct(private readonly PartnerDesk $desk) {}

    public function module(): string
    {
        return 'crm';
    }

    public function tokenParameter(): string
    {
        return 'door';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'পার্টনারের দরজা — ব্যক্তিগত লিংক, তারপর নিজের পাসওয়ার্ড; ঢুকলে কেবল নিজের ডিল-রেজিস্ট্রেশন দেখা আর জমা';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $partner = $this->desk->byDoor($token);

        return $partner === null ? null : new TokenDoorKey((int) $partner->company_id, $partner->branch_id === null ? null : (int) $partner->branch_id, $partner);
    }
}
