<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Core\Services\SettingsService;

/**
 * ⭐ The lines that turn a number into green, amber or red — every one a settings row (owner, 7 Dec 2026).
 *
 * ⛔ The disk line is per disk, never on the total: one full disk stops backups while the total still looks half empty.
 * ⓘ Temperature has four bands (owner's sample): below 70 good · 70–85 warm · 85–95 hot, alert sent · 95+ danger, the CPU slows.
 */
final class Thresholds
{
    public const BAND_GOOD = 'good';

    public const BAND_WARM = 'warm';

    public const BAND_HOT = 'hot';

    public const BAND_DANGER = 'danger';

    public function __construct(private readonly SettingsService $settings) {}

    public function diskLine(): int
    {
        return (int) $this->settings->get('server.alert.disk_pct');
    }

    /**
     * @return array{state: string, percent: float}
     */
    public function disk(float $used, float $total): array
    {
        $percent = $total > 0 ? round(100 * $used / $total, 1) : 0.0;
        $line = $this->diskLine();

        return ['state' => $percent >= $line ? Reading::BAD : ($percent >= $line - 10 ? Reading::WARN : Reading::OK), 'percent' => $percent];
    }

    /**
     * @return array{state: string, percent: float, line: int}
     */
    public function ram(float $used, float $total): array
    {
        $percent = $total > 0 ? round(100 * $used / $total, 1) : 0.0;
        $line = (int) $this->settings->get('server.alert.ram_pct');

        return ['state' => $percent >= $line ? Reading::BAD : ($percent >= $line - 15 ? Reading::WARN : Reading::OK), 'percent' => $percent, 'line' => $line];
    }

    /**
     * @return array{state: string, band: string, alert: bool}
     */
    public function temperature(float $celsius): array
    {
        $warm = (int) $this->settings->get('server.temp.warm_c');
        $hot = (int) $this->settings->get('server.temp.hot_c');
        $danger = (int) $this->settings->get('server.temp.danger_c');

        return match (true) {
            $celsius >= $danger => ['state' => Reading::BAD, 'band' => self::BAND_DANGER, 'alert' => true],
            $celsius >= $hot => ['state' => Reading::BAD, 'band' => self::BAND_HOT, 'alert' => true],
            $celsius >= $warm => ['state' => Reading::WARN, 'band' => self::BAND_WARM, 'alert' => false],
            default => ['state' => Reading::OK, 'band' => self::BAND_GOOD, 'alert' => false],
        };
    }

    /**
     * @return array{warm: int, hot: int, danger: int}
     */
    public function temperatureBands(): array
    {
        return [
            'warm' => (int) $this->settings->get('server.temp.warm_c'),
            'hot' => (int) $this->settings->get('server.temp.hot_c'),
            'danger' => (int) $this->settings->get('server.temp.danger_c'),
        ];
    }

    public function certificate(float $daysLeft): string
    {
        return match (true) {
            $daysLeft <= 3 => Reading::BAD,
            $daysLeft <= (int) $this->settings->get('server.alert.ssl_days') => Reading::WARN,
            default => Reading::OK,
        };
    }
}
