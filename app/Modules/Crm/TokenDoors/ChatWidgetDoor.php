<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Models\ChatWidget;

/**
 * ⭐ ওয়েবসাইটের চ্যাট-উইজেটের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — iframe-এর পাতা আর বার্তা আনা।
 *
 * ⓘ চাবি উইজেটের ৪০ অক্ষরের টোকেন; বন্ধ উইজেট মরা। দর্শকের নিজের চাবি (`v`) আর Origin নিয়ন্ত্রক আর [[LiveChat]] দেখে (দুই স্তর)।
 * ⛔ বার্তা পাঠানো (api.crm.chat.send) এই দরজার বাইরে — বন্ধ চ্যাটে দর্শক নিজের ভাষায় "চ্যাট বন্ধ" দেখেন, ফাঁকা 404 নয়।
 */
final class ChatWidgetDoor implements OpensByToken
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
        return 'ওয়েবসাইটের চ্যাটের ছোট পাতা আর দর্শকের নিজের বার্তা আনা — কেবল উইজেটের সাইটে, দর্শকের নিজের চাবিতে';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $widget = ChatWidget::query()->withoutGlobalScopes()->where('token', $token)->first();

        return $widget === null || ! $widget->is_active ? null
            : new TokenDoorKey((int) $widget->company_id, $widget->branch_id === null ? null : (int) $widget->branch_id, $widget);
    }
}
