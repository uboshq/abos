<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\Models\PlatformEvent;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

/**
 * ⭐ জরুরি চাবি (break-glass) — প্ল্যাটফর্ম অ্যাডমিন আটকে গেলে (পাসওয়ার্ড/দুই ধাপ হারালে) কেবল সার্ভারের ভেতর থেকে:
 * প্ল্যাটফর্ম অ্যাডমিন ভূমিকা ফেরায়, দুই ধাপ মোছে (চাইলে), পাসওয়ার্ড বসানোর লিংক ছাপে। কাজের খাতায় লাল (পরিকল্পনা ধাপ B)।
 */
final class PlatformBreakGlass extends Command
{
    protected $signature = 'platform:break-glass {email} {--clear-two-step} {--reason=}';

    protected $description = 'Emergency: restore a platform admin from the server console (role, optional two-step clear, password link)';

    public function handle(): int
    {
        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 5) {
            $this->error('--reason="…" (at least 5 characters) is required');

            return self::FAILURE;
        }
        $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error('no such user');

            return self::FAILURE;
        }
        $fill = ['platform_role' => 'platform_admin', 'is_active' => true];
        if ($this->option('clear-two-step')) {
            $fill += ['mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_recovery_codes' => null];
        }
        $user->forceFill($fill)->save();
        PlatformEvent::write(null, null, 'break_glass', $user->email, null, $this->option('clear-two-step') ? 'role+two_step' : 'role', $reason);

        $this->info('Password link (valid once): '.route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]));

        return self::SUCCESS;
    }
}
