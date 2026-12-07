<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Models\LoginAttempt;
use App\Models\User;
use App\Modules\Assistant\Support\Device;
use Carbon\CarbonInterface;

/**
 * ⭐ "গত লগইন: গতকাল রাত ৯:১২ · Chrome · Windows · ময়মনসিংহ" — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১৯।
 *
 * ⓘ নতুন খাতা নয় — পুরনো `login_history` ([[LoginAttempt]], [[LoginJournal]]): সফল সারি, যন্ত্র ([[Device::name()]]) আর
 * জায়গা (`place`, [[LoginPlace]])। ⛔ ঢোকার **আগে** ডাকতে হয় — নইলে সবচেয়ে নতুন সফল সারিটা এই ঢোকাই।
 * মানুষটা নিজে না চিনলে "এটা আমি নই" — আমার ডিভাইস পাতায় যায়।
 */
final class LastSignIn
{
    /** আগের সফল ঢোকার এক লাইন — কখনো না ঢুকে থাকলে null */
    public function lineFor(User $user): ?string
    {
        $last = LoginAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('succeeded', true)
            ->latestFirst()
            ->first();

        if ($last === null || $last->created_at === null) {
            return null;
        }

        $parts = [$this->when($last->created_at), Device::name($last->user_agent)];

        $place = trim((string) $last->place);

        if ($place !== '') {
            $parts[] = $place;
        }

        return implode(' · ', array_filter($parts, static fn (string $part): bool => $part !== '' && $part !== '—'));
    }

    private function when(CarbonInterface $at): string
    {
        $at = $at->copy()->timezone(config('app.timezone'))->locale(app()->getLocale());
        $time = $at->isoFormat('A h:mm');

        return match (true) {
            $at->isToday() => __('auth.card.last_today', ['time' => $time]),
            $at->isYesterday() => __('auth.card.last_yesterday', ['time' => $time]),
            default => __('auth.card.last_day', ['date' => $at->translatedFormat('j F'), 'time' => $time]),
        };
    }
}
