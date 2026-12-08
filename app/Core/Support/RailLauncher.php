<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Models\User;

/**
 * ⭐ ⊞ সব মডিউল রেলের মাথায় — মালিক, ৭ ডিসেম্বর ২০২৬: "টপ বারে মডিউল আইকনটাকে বাঁ পাশের মডিউল বারের সবার উপরে … রাখি এবং
 *   কোপাইলটের যে আইকনটা আছে এইটা এখান থেকে বাদ দিয়ে দেই … A লোগো … এটাই হোম বাটন … মডিউল আইকন ক্লিক করলে মডিউলগুলো এটার
 *   ডান পাশেই খুলবে"; আর পরে: "শুধুমাত্র প্রথমে 1 নাম্বার যে রূপটা আছে এটাতে চেঞ্জ করলে হবে, আর কোনোটাতে হাত দেওয়ার দরকার নাই"।
 *
 * ⓘ ১ নম্বর রূপ = `navy` ("ABOS", [[Ui::APPEARANCE_ORDER]]-এর প্রথম)। এই রূপে রেলের ক্রম: ⊞ → A (হোম) → মডিউল; কোপাইলট রেলে নেই
 *   (উপরের বারে আছে, আর ⊞-এর তালিকায়)। ⓘ বাকি সব রূপ আগের মতো — এখানে নাম না থাকলে কিছুই বদলায় না।
 */
final class RailLauncher
{
    public const LOOKS = ['navy'];

    /** রেলে আর থাকে না, কেবল ⊞-এর তালিকায় */
    public const OFF_RAIL = ['assistant'];

    public static function on(?User $user = null): bool
    {
        $user ??= auth()->user();

        return in_array(LookRegistry::lookFor(LookPreview::orChosen($user?->ui)), self::LOOKS, true);
    }
}
