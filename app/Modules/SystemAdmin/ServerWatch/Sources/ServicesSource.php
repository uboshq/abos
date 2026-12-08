<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\NotificationChannel;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Illuminate\Support\Carbon;

/**
 * ⭐ The "outside services" panel — only what ABOS itself already knows about them (owner, 7 Dec 2026: never a made-up figure).
 *
 * ⓘ Per company, inside its own wall ([[CompanyContext::forCompany]]):
 *   - each notification channel (email, web push, mobile push, SMS): switched on or not, and what the hourly health check
 *     (`abos:notifications-health`) last found — connected, not connected, or never checked;
 *   - the office SMS phones: seen within [[SmsGatewayPhone::ONLINE_MINUTES]] or not, and SMS still waiting in the queue.
 * ⛔ Not here: the SMS balance. ABOS sends SMS through the office phone's own SIM, so no gateway reports a balance; the
 *   screen says so instead of showing a number. The Drive copy is the backup panel's offsite receipt.
 */
final class ServicesSource implements AppSource
{
    public function __construct(private readonly SettingsService $settings) {}

    public function read(HostSpec $self): array
    {
        $out = [];
        /* ⓘ The health check runs hourly; older than this line (settings row) is "not checked lately" */
        $stale = max(1, (int) $this->settings->get('server.alert.channel_check_hours'));

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$out, $companyId, $stale): void {
                $scope = 'company:'.(int) $companyId;

                foreach (NotificationChannel::query()->whereIn('channel', NotificationChannel::ALL)->get() as $channel) {
                    $out[] = $this->channel($channel, $scope, $stale);
                }

                foreach (SmsGatewayPhone::query()->get() as $phone) {
                    $out[] = Reading::fact('svc.sms_phone', ! $phone->is_active ? Reading::INFO : ($phone->online() ? Reading::OK : Reading::BAD),
                        ['name' => $phone->name, 'last_seen_at' => $phone->last_seen_at?->toIso8601String(), 'company' => (int) $companyId],
                        $scope.':'.(int) $phone->id, null, null, ! $phone->is_active ? 'phone_off' : ($phone->online() ? null : 'phone_not_seen'));
                }

                $waiting = SmsOutbox::query()->where('status', SmsOutbox::WAITING);
                $oldest = (clone $waiting)->min('created_at');
                $late = $oldest !== null && Carbon::parse((string) $oldest)->lt(Carbon::now()->subMinutes(SmsOutbox::WARN_MINUTES));
                $out[] = Reading::fact('svc.sms_waiting', $late ? Reading::WARN : Reading::OK,
                    ['oldest_at' => $oldest === null ? null : Carbon::parse((string) $oldest)->toIso8601String(), 'company' => (int) $companyId],
                    $scope, Measure::of((clone $waiting)->count()), null, $late ? 'sms_waiting_long' : null);
            });
        }

        return $out;
    }

    private function channel(NotificationChannel $channel, string $scope, int $staleHours): Reading
    {
        $detail = ['channel' => $channel->channel, 'provider' => $channel->provider, 'checked_at' => $channel->last_checked_at?->toIso8601String(),
            'company' => (int) $channel->company_id];
        $subject = $scope.':'.$channel->channel;

        if (! $channel->enabled) {
            return Reading::fact('svc.channel', Reading::INFO, $detail, $subject, null, null, 'channel_off');
        }

        if ($channel->last_checked_at === null || $channel->last_checked_at->lt(Carbon::now()->subHours($staleHours))) {
            return Reading::fact('svc.channel', Reading::WARN, $detail, $subject, null, null, 'channel_not_checked');
        }

        return $channel->last_check_ok
            ? Reading::fact('svc.channel', Reading::OK, $detail, $subject)
            : Reading::fact('svc.channel', Reading::BAD, $detail, $subject, null, null, 'channel_not_connected');
    }
}
