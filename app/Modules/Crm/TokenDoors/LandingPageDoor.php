<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Models\LandingPage;
use App\Modules\Crm\Models\WebForm;

/**
 * ⭐ ল্যান্ডিং পেজের দরজা (২০ ডিসেম্বর ২০২৬ [[TokenDoor]]-এর পেছনে — OPEN_TO_THE_WORLD-এর ২ সারি এক ধরনে)।
 *
 * ⓘ চাবি ঠিকানার slug (নামের পরে ছয় এলোমেলো অক্ষর); বন্ধ পাতা বা তার বন্ধ ফর্মে null → ৪০৪, আগের মতোই।
 * ⓘ জমার "সবাই একই ধন্যবাদ" নিয়ম নিয়ন্ত্রকে থাকে ([[LandingPublicController]]); নিয়ন্ত্রকের নিজের খোঁজও থাকে (দুই স্তর)।
 */
final class LandingPageDoor implements OpensByToken
{
    public function module(): string
    {
        return 'crm';
    }

    public function tokenParameter(): string
    {
        return 'slug';
    }

    public function shape(): string
    {
        return '/^[a-z0-9-]{8,90}$/';
    }

    public function reason(): string
    {
        return 'ল্যান্ডিং পেজ — বাইরের মানুষের জন্যই; দেখায় কেবল পাতার লেখা আর ফর্ম, জমায় কেবল লিড বসে';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $page = LandingPage::query()->withoutGlobalScopes()->where('slug', $token)->where('is_active', true)->first();
        if ($page === null || ! WebForm::query()->withoutGlobalScopes()->whereKey($page->web_form_id)->where('is_active', true)->exists()) {
            return null;
        }

        return new TokenDoorKey((int) $page->company_id, $page->branch_id === null ? null : (int) $page->branch_id, $page);
    }
}
