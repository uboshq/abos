<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Security\IdleClock;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ "কতক্ষণ কিছু না করলে বেরিয়ে যাবেন?" — প্রত্যেকে নিজে বাছেন (মালিক, ৮ ডিসেম্বর ২০২৬; [[IdleClock]])।
 *
 * ── দুই জায়গা, একই দরজা ───────────────────────────────────────────────
 *   GET  লগইনের পরে একবার — কাচের কার্ডে ([[AsksForIdleMinutesOnce]] পাঠায়, বাছা না থাকলে)
 *   POST কার্ড থেকে বা প্রোফাইলের ঘর থেকে (`from=profile`) — রাখা
 *
 * ⛔ কেবল কোম্পানির সর্বোচ্চ পর্যন্ত ([[IdleClock::choices()]]); বাইরের সংখ্যা ফেরত যায়, চুপচাপ বসে না।
 * ⓘ নিজের সারি ছাড়া কিছু ছোঁয় না — অনুমতির চাবি লাগে না (`profile`-এর জাত)।
 */
final class IdleChoiceController extends Controller
{
    public function __construct(private readonly IdleClock $clock) {}

    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $request->isMethod('POST') ? $this->save($request, $user) : $this->ask($user);
    }

    private function ask(User $user): View
    {
        $choices = $this->clock->choices();
        $current = $this->clock->minutesFor($user);

        return view('auth.signin', [
            'step' => 'idle_choose',
            'pageTitle' => __('auth.idle.choose_title'),
            'who' => $user,
            'choices' => $choices,
            // ⓘ শুরুতে বাছা: প্রস্তাবিত ৩০ (বা কোম্পানির সর্বোচ্চ, যদি কম)
            'current' => in_array($current, $choices, true) ? $current : max($choices),
            'companyMax' => $this->clock->companyMax(),
        ]);
    }

    private function save(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', Rule::in($this->clock->choices())],
        ]);

        $user->forceFill(['idle_minutes' => (int) $data['minutes']])->save();

        if ($request->input('from') === 'profile') {
            return back()->with('idle_saved', (int) $data['minutes']);
        }

        return redirect()->intended(route('dashboard'));
    }
}
