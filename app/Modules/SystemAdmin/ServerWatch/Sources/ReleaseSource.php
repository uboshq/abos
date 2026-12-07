<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Core\Support\Release;
use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Which build runs here and when it was put in — the deploy's own receipt (`storage/app/release-build.json`), the same one
 * the version line reads ([[Release]]); PHP's version beside it.
 */
final class ReleaseSource implements AppSource
{
    public function read(HostSpec $self): array
    {
        $path = storage_path('app'.DIRECTORY_SEPARATOR.'release-build.json');
        $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
        $at = null;

        try {
            $at = is_array($data) && ($data['deployed_at'] ?? '') !== '' ? Carbon::parse((string) $data['deployed_at'])->setTimezone(config('app.timezone')) : null;
        } catch (Throwable) {
            $at = null;
        }

        return [
            Reading::fact('app.release', Release::sha() === null ? Reading::WARN : Reading::OK, [
                'version' => Release::version(),
                'sha' => Release::sha(),
                'deployed_at' => $at?->toIso8601String(),
            ], '', null, null, Release::sha() === null ? 'no_release_receipt' : null),
            Reading::fact('app.php', Reading::INFO, ['text' => PHP_VERSION]),
        ];
    }
}
