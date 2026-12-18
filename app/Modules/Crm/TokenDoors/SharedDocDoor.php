<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Services\DocViews;

/**
 * ⭐ ভাগ করা PDF-এর লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ চাবি ৪০ অক্ষর (খাতায় কেবল sha256); বাতিল বা মেয়াদ-পেরোনো কাগজ মরা ([[DocViews::findDoc()]])।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class SharedDocDoor implements OpensByToken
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
        return 'ভাগ করা PDF — কেবল সেই কাগজ দেখা আর পাতা খোলা থাকার সময়';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $doc = app(DocViews::class)->findDoc($token);

        return $doc === null ? null : new TokenDoorKey((int) $doc->company_id, $doc->branch_id === null ? null : (int) $doc->branch_id, $doc);
    }
}
