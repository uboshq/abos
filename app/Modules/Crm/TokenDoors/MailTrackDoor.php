<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\TrackedEmail;

/**
 * ⭐ মেইলের খোলা-ছবি আর লিংক-ঘুরপথের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ চাবি মেইলের ৪০ অক্ষরের টোকেন — প্রচারণার পাঠানো মেইল, নাহলে রেকর্ড থেকে পাঠানো ১:১ মেইল ([[CampaignTracking]])।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class MailTrackDoor implements OpensByToken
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
        return 'মেইলের খোলা আর ক্লিক গোনা — কেবল সেই মেইলের গোনা বাড়ে, আর লিংক তার নিজের মেইলের';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $send = CampaignSend::query()->withoutGlobalScopes()->where('track_token', $token)->first()
            ?? TrackedEmail::query()->withoutGlobalScopes()->where('track_token', $token)->first();

        return $send === null ? null : new TokenDoorKey((int) $send->company_id, null, $send);
    }
}
