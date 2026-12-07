<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Reading;

/**
 * ⭐ What the app itself knows about the machine it runs on — its database, backups, certificates, sign-ins, release.
 *
 * ⓘ Runs only for the `self` host: another server's database and backups are not this app's to read.
 */
interface AppSource
{
    /**
     * @return list<Reading>
     */
    public function read(HostSpec $self): array;
}
