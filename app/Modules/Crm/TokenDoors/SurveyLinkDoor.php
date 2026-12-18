<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Models\Survey;

/**
 * ⭐ জরিপের লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ চাবি SMS-এর ৪০ অক্ষরের টোকেন; বাদ দেওয়া (skipped) জরিপ মরা।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class SurveyLinkDoor implements OpensByToken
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
        return 'গ্রাহকের জরিপ — কেবল প্রশ্ন দেখা আর একবার উত্তর';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $survey = Survey::query()->withoutGlobalScopes()->where('token', $token)->first();

        return $survey === null || $survey->status === 'skipped' ? null : new TokenDoorKey((int) $survey->company_id, $survey->branch_id === null ? null : (int) $survey->branch_id, $survey);
    }
}
