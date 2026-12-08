<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Core\Services\SettingsService;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ⭐ Each domain's certificate (days left) and whether the site answers — from the outside, the way a visitor reaches it.
 *
 * ⓘ The domains are the settings row `server.domains`; empty means this install's own `APP_URL`. The handshake reads the
 *   certificate the visitor gets (SNI), so an AutoSSL that did not renew shows up days before the browser warning.
 * ⓘ `site.up` (1/0) is kept every run, so the screen's uptime is counted from real answers, not a promise.
 */
final class CertificateSource implements AppSource
{
    public function __construct(private readonly SettingsService $settings) {}

    public function read(HostSpec $self): array
    {
        $out = [];

        foreach ($this->domains() as $domain) {
            $out[] = $this->certificate($domain);
            $out[] = $this->answer($domain);
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public function domains(): array
    {
        $rows = $this->settings->get('server.domains');
        $list = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $host = strtolower(trim((string) (is_array($row) ? ($row['domain'] ?? '') : $row)));

            if ($host !== '' && preg_match('/^[a-z0-9.-]+$/', $host) === 1) {
                $list[$host] = true;
            }
        }

        if ($list === []) {
            $own = parse_url((string) config('app.url'), PHP_URL_HOST);

            if (is_string($own) && $own !== '' && ! filter_var($own, FILTER_VALIDATE_IP) && $own !== 'localhost') {
                $list[strtolower($own)] = true;
            }
        }

        return array_keys($list);
    }

    private function certificate(string $domain): Reading
    {
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
            'SNI_enabled' => true,
            'peer_name' => $domain,
        ]]);

        $client = @stream_socket_client('ssl://'.$domain.':443', $errno, $error, 8, STREAM_CLIENT_CONNECT, $context);

        if ($client === false) {
            return Reading::fact('ssl.days', Reading::BAD, ['error' => mb_substr((string) $error, 0, 160)], $domain, null, null, 'tls_handshake_failed');
        }

        $params = stream_context_get_params($client);
        fclose($client);
        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        $parsed = $cert !== null ? @openssl_x509_parse($cert) : false;

        if (! is_array($parsed) || ! isset($parsed['validTo_time_t'])) {
            return Reading::fact('ssl.days', Reading::BAD, [], $domain, null, null, 'tls_handshake_failed');
        }

        $until = Carbon::createFromTimestamp((int) $parsed['validTo_time_t'], config('app.timezone'));
        $days = Measure::of(floor(Carbon::now()->diffInMinutes($until, false) / 1440));

        return Reading::measured('ssl.days', $days, 'd', $domain, [
            'until' => $until->toIso8601String(),
            'issuer' => mb_substr((string) ($parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? ''), 0, 80),
        ]);
    }

    private function answer(string $domain): Reading
    {
        $started = microtime(true);

        try {
            $response = Http::timeout(10)->withoutRedirecting()->head('https://'.$domain.'/');
            $status = $response->status();
        } catch (Throwable) {
            return Reading::measured('site.up', 0.0, null, $domain, ['status' => null]);
        }

        return Reading::measured('site.up', $status > 0 && $status < 500 ? 1.0 : 0.0, null, $domain,
            ['status' => $status, 'ms' => (int) round((microtime(true) - $started) * 1000)]);
    }
}
