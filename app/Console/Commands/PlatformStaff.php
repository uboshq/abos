<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformDesk;
use App\Core\Platform\PlatformRole;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * ⭐ প্রথম প্ল্যাটফর্ম-মালিক বসানো — পর্দায় কর্মী যোগ করতে আগে একজন মালিক লাগে (মুরগি-ডিম)। তারপরের সবাই পর্দা থেকে।
 * ⓘ `php artisan platform:staff owner@example.com owner` — যাঁর চলতি কোম্পানি, সেটাই প্ল্যাটফর্মের নিজের কোম্পানি (`vendor`) হয়।
 * ⛔ `ABOS_PLATFORM` বন্ধ থাকলে থামে — নিজের ব্যবসার সার্ভারে ভুলে চালালেও কিছু হয় না।
 */
final class PlatformStaff extends Command
{
    protected $signature = 'platform:staff {email} {role=owner}';

    protected $description = 'Give an existing user a platform staff role (first platform owner)';

    public function handle(PlatformDesk $desk): int
    {
        if (! PlatformRole::enabled()) {
            $this->error('ABOS_PLATFORM is off on this install.');

            return self::FAILURE;
        }

        $role = (string) $this->argument('role');
        if (! in_array($role, PlatformRole::ROLES, true)) {
            $this->error('Role must be one of: '.implode(', ', PlatformRole::ROLES));

            return self::FAILURE;
        }

        $user = User::query()->where('email', mb_strtolower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('No such user.');

            return self::FAILURE;
        }

        $user->forceFill(['platform_role' => $role])->save();
        $vendor = $desk->vendor($user);
        PlatformEvent::write(null, null, 'staff_role', 'platform_role', null, $role, $user->email.' (console)');

        $this->info("{$user->email} is now platform {$role}; platform company: ".($vendor?->code ?? '—'));

        return self::SUCCESS;
    }
}
