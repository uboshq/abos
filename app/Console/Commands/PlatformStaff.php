<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformDesk;
use App\Core\Platform\PlatformRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ প্রথম প্ল্যাটফর্ম অ্যাডমিন বসানো — পর্দায় কর্মী যোগ করতে আগে একজন অ্যাডমিন লাগে (মুরগি-ডিম)। তারপরের সবাই পর্দা থেকে।
 * ⓘ `php artisan platform:staff admin@example.com` — যাঁর চলতি কোম্পানি, সেটাই প্ল্যাটফর্মের নিজের কোম্পানি (`vendor`) হয়।
 * ⭐ প্ল্যাটফর্ম অ্যাডমিন একজনই (মালিক, ১৪ ডিসেম্বর ২০২৬) — আরেকজন থাকলে থামে; `--transfer` দিলে হস্তান্তর: আগের জন প্ল্যাটফর্ম থেকে
 *   বাদ, নতুন জন অ্যাডমিন, দুইটাই ঘটনা-খাতায়। পর্দা থেকে অ্যাডমিন বানানো বা নামানো যায় না ([[PlatformDesk::setStaffRole]])।
 * ⛔ `ABOS_PLATFORM` বন্ধ থাকলে থামে — নিজের ব্যবসার সার্ভারে ভুলে চালালেও কিছু হয় না।
 */
final class PlatformStaff extends Command
{
    protected $signature = 'platform:staff {email} {role=platform_admin} {--transfer : Hand the single Platform Admin seat to this user}';

    protected $description = 'Give an existing user a platform role (the first Platform Admin, or a hand-over with --transfer)';

    public function handle(PlatformDesk $desk): int
    {
        if (! PlatformRole::enabled()) {
            $this->error('ABOS_PLATFORM is off on this install.');

            return self::FAILURE;
        }

        $role = (string) $this->argument('role');
        if ($role !== PlatformRole::ADMIN && ! array_key_exists($role, PlatformRole::assignable())) {
            $this->error('Role must be one of: '.implode(', ', [PlatformRole::ADMIN, ...array_keys(PlatformRole::assignable())]));

            return self::FAILURE;
        }

        $user = User::query()->where('email', mb_strtolower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('No such user.');

            return self::FAILURE;
        }

        $current = PlatformRole::admin();
        if ($role === PlatformRole::ADMIN && $current !== null && $current->id !== $user->id && ! $this->option('transfer')) {
            $this->error("There is already a Platform Admin ({$current->email}). There is only one; use --transfer to hand it over.");

            return self::FAILURE;
        }
        if ($role !== PlatformRole::ADMIN && $current !== null && $current->id === $user->id) {
            $this->error('This user is the Platform Admin. Hand the seat to someone else with --transfer first.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $role, $current): void {
            if ($role === PlatformRole::ADMIN && $current !== null && $current->id !== $user->id) {
                $current->forceFill(['platform_role' => null])->save();
                PlatformEvent::write(null, null, 'staff_role', 'platform_role', PlatformRole::ADMIN, '—', $current->email.' (console, handed over)');
            }

            $before = $user->platform_role;
            $user->forceFill(['platform_role' => $role])->save();
            PlatformEvent::write(null, null, 'staff_role', 'platform_role', $before, $role, $user->email.' (console)');
        });

        $vendor = $desk->vendor($user);
        $this->info("{$user->email} is now ".PlatformRole::label($role).'; platform company: '.($vendor?->code ?? '—'));

        return self::SUCCESS;
    }
}
