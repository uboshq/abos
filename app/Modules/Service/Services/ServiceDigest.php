<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\Money;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩০ — মালিকের দৈনিক সার্ভিস সারাংশ, SMS-এ (ServiceTitan / Shopmonkey-এর "daily owner report"):
 *   আজ কত জমা, কত ফেরত, আয় আর লাভ ([[ServiceReports::profit()]]), খোলা, দেরি, তৈরি পড়ে আছে, আবার-ফেরত।
 *   ⓘ পুরো কোম্পানি, সব শাখা। নম্বর `service.digest.phones` (কমা দিয়ে); খালি = বন্ধ। একই দিনে একই নম্বরে একবারই।
 */
final class ServiceDigest
{
    public const SOURCE = 'service_digest';

    /** @return array{received: int, delivered: int, revenue: string, profit: string, open: int, late: int, ready: int, comebacks: int} */
    public function for(Carbon $day): array
    {
        $from = $day->copy()->startOfDay();
        $to = $day->copy()->endOfDay();
        $q = fn () => JobCard::query()->withoutGlobalScope('user-branch');
        $money = app(ServiceReports::class)->profit($from, $to)['total'];

        return [
            'received' => $q()->whereBetween('received_at', [$from, $to])->count(),
            'delivered' => $q()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->count(),
            'revenue' => (string) $money['revenue'],
            'profit' => (string) $money['profit'],
            'open' => $q()->whereIn('status', JobCard::OPEN_STATES)->count(),
            'late' => $q()->late()->count(),
            'ready' => $q()->where('status', JobCard::READY)->count(),
            'comebacks' => $q()->whereNotNull('rework_of_id')->whereBetween('received_at', [$from, $to])->count(),
        ];
    }

    /** @param  array{received: int, delivered: int, revenue: string, profit: string, open: int, late: int, ready: int, comebacks: int}  $d */
    public function text(Carbon $day, array $d): string
    {
        // ⓘ মালিক SMS-এর লেখা বদলালে সেটাই ([[SmsTemplates::render()]])
        return app(SmsTemplates::class)->render('digest', [
            'date' => $day->format('d/m'), 'in' => $d['received'], 'out' => $d['delivered'],
            'revenue' => Money::format($d['revenue'], 0), 'profit' => Money::format($d['profit'], 0),
            'open' => $d['open'], 'late' => $d['late'], 'ready' => $d['ready'], 'back' => $d['comebacks'],
        ]);
    }

    /** @return list<string> */
    public function phones(): array
    {
        $raw = (string) app(SettingsService::class)->get('service.digest.phones', '');

        return array_values(array_unique(array_filter(array_map(fn (string $p) => PartyMessages::phone(trim($p)), explode(',', $raw)))));
    }

    /** ⓘ কতগুলো নম্বরে গেল; আগেই গেলে আবার নয় (উৎস + দিনের Ymd + নম্বর) */
    public function send(Carbon $day): int
    {
        $phones = $this->phones();
        if ($phones === []) {
            return 0;
        }
        $key = (int) $day->format('Ymd');
        $body = $this->text($day, $this->for($day));
        $sms = app(SmsOutboxService::class);
        $n = 0;
        foreach ($phones as $phone) {
            if (SmsOutbox::query()->where('source', self::SOURCE)->where('source_id', $key)->where('phone', $phone)->exists()) {
                continue;
            }
            $sms->queue($phone, $body, self::SOURCE, $key);
            $n++;
        }

        return $n;
    }
}
