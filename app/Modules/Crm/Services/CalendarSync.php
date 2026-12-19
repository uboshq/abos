<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use Illuminate\Support\Facades\DB;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\CalendarEvent;
use App\Modules\Crm\Models\CalendarLink;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * ⭐ "আমার দিন" নিজের Google বা Outlook ক্যালেন্ডারে, দুই দিকে (CRM ফাঁক-তালিকা: ক্যালেন্ডারের মিল, ১৯ ডিসেম্বর ২০২৬)।
 *
 * - জোড়া: প্রত্যেকে নিজে "Google-এ জুড়ুন" চাপেন → Google/Microsoft-এর অনুমতির পাতা → ফেরত এসে টোকেন (OAuth)।
 *   ⛔ কোম্পানির অ্যাপের client id/secret মালিক .env-এ দেন (services.google_calendar / services.microsoft_calendar);
 *   না দিলে জোড়ার বোতামই নেই — কিছু নিজে চালু হয় না।
 * - পাঠানো (ঘড়ি, পাঁচ মিনিট): নিজের কাজ (১ দিন আগে থেকে ৯০ দিন সামনে) — নতুন হলে ঘটনা, বদলালে বদল, বাতিল হলে মোছা।
 *   শেষ পাঠানোর ছাপ রাখা হয়, তাই না বদলালে কিছু যায় না।
 * - টানা: শেষ টানার পরে বদলানো ঘটনা — কেবল আমাদের পাঠানো ঘটনা। ক্যালেন্ডারে সময় সরালে খোলা কাজের সময়ও সরে; মুছলে
 *   খোলা কাজ বাতিল ("ক্যালেন্ডারে মোছা")। অন্য ঘটনা (ব্যক্তিগত) পড়া বা রাখা হয় না।
 * ⛔ ক্যালেন্ডারে যায় কেবল কাজের ধরন, বিষয়, জায়গা আর লিডের নাম — ফোন, ইমেইল বা ফলের লেখা নয় ([[CalendarFeeds]]-এর নিয়ম)।
 * ⛔ টোকেন কেবল Authorization হেডারে আর এনক্রিপ্ট করা সারিতে; ভুলের লেখা থেকে মোছা।
 */
final class CalendarSync
{
    public const PROVIDERS = ['google', 'microsoft'];

    private const GOOGLE_AUTH = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';

    private const GOOGLE_API = 'https://www.googleapis.com/calendar/v3';

    private const MS_AUTH = 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';

    private const MS_TOKEN = 'https://login.microsoftonline.com/common/oauth2/v2.0/token';

    private const MS_API = 'https://graph.microsoft.com/v1.0';

    public function __construct(private readonly Activities $activities) {}

    /** মালিক .env-এ কোম্পানির অ্যাপ দিয়েছেন কি না */
    public function configured(string $provider): bool
    {
        $c = $this->config($provider);

        return $c['client_id'] !== '' && $c['client_secret'] !== '';
    }

    public function authUrl(string $provider, string $state, string $redirect): string
    {
        $this->mustBe($this->configured($provider), 'This calendar is not set up by the company yet.');
        $c = $this->config($provider);

        return $provider === 'google'
            ? self::GOOGLE_AUTH.'?'.http_build_query(['client_id' => $c['client_id'], 'redirect_uri' => $redirect, 'response_type' => 'code',
                'scope' => 'https://www.googleapis.com/auth/calendar.events', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state])
            : self::MS_AUTH.'?'.http_build_query(['client_id' => $c['client_id'], 'redirect_uri' => $redirect, 'response_type' => 'code',
                'scope' => 'offline_access Calendars.ReadWrite', 'response_mode' => 'query', 'state' => $state]);
    }

    /** ফেরত আসা কোড → টোকেন; জোড়া এখন থেকে চালু (যিনি নিজে চাপলেন তাঁর জন্যই) */
    public function finish(string $provider, string $code, int $companyId, int $userId, string $redirect, ?CarbonImmutable $now = null): CalendarLink
    {
        $this->mustBe($this->configured($provider), 'This calendar is not set up by the company yet.');
        $now ??= CarbonImmutable::now();
        $c = $this->config($provider);
        $body = $this->tokenCall($provider, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect,
            'client_id' => $c['client_id'], 'client_secret' => $c['client_secret']]);
        $this->mustBe(! empty($body['refresh_token']) && ! empty($body['access_token']), 'The calendar did not give a lasting key — try again.');

        // ⓘ একই মানুষের দুটো ফেরত-ডাক একসাথে এলে একটাই সংযোগ — সারিটা তালাসহ পড়া ([[ReadsTheRowUnderLock]])
        return DB::transaction(function () use ($companyId, $userId, $provider, $body, $now): CalendarLink {
        $link = CalendarLink::query()->withoutGlobalScopes()->where(['company_id' => $companyId, 'user_id' => $userId, 'provider' => $provider])->lockForUpdate()->first()
            ?? new CalendarLink(['company_id' => $companyId, 'user_id' => $userId, 'provider' => $provider]);
        $link->forceFill([
            'calendar_id' => $provider === 'google' ? 'primary' : 'me',
            'credentials' => ['refresh' => (string) $body['refresh_token'], 'access' => (string) $body['access_token'],
                'expires_at' => $now->addSeconds(max(60, (int) ($body['expires_in'] ?? 3600)) - 60)->getTimestamp()],
            'enabled' => true, 'last_error' => null,
            // ⓘ প্রথম টানা এখন থেকে — আগের পুরনো বদল নয়
            'last_pulled_at' => $link->last_pulled_at ?? $now,
        ])->save();

        return $link;
        });
    }

    public function stop(CalendarLink $link): void
    {
        // ⓘ ক্যালেন্ডারে পাঠানো ঘটনা থেকে যায় (মানুষের নিজের ক্যালেন্ডার); এখানে কেবল জোড়া আর মিলের খাতা মোছে
        $link->delete();
    }

    /** ⭐ ঘড়ি: কোম্পানির সব চালু জোড়া — একজনের ভুলে অন্যদের মিল থামে না */
    public function syncCompany(int $companyId, ?CarbonImmutable $now = null): int
    {
        $n = 0;
        foreach (CalendarLink::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('enabled', true)->orderBy('id')->get() as $link) {
            $n += $this->sync($link, $now);
        }

        return $n;
    }

    /** @return int কতগুলো বদল (পাঠানো + টানা) */
    public function sync(CalendarLink $link, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        try {
            $done = $this->push($link, $now) + $this->pull($link, $now);
            $link->forceFill(['last_synced_at' => $now, 'last_error' => null])->save();

            return $done;
        } catch (CalendarRefused $e) {
            $link->forceFill(['last_error' => mb_substr($this->scrub($link, $e->getMessage()), 0, 500), 'enabled' => ! $e->lostKey])->save();

            return 0;
        }
    }

    private function push(CalendarLink $link, CarbonImmutable $now): int
    {
        $rows = Activity::query()->withoutGlobalScopes()->where('company_id', $link->company_id)->where('owner_user_id', $link->user_id)
            ->whereNotNull('due_at')->whereBetween('due_at', [$now->subDay(), $now->addDays(90)])->orderBy('due_at')->limit(500)->get();
        $known = CalendarEvent::query()->withoutGlobalScopes()->where('link_id', $link->id)->whereIn('activity_id', $rows->pluck('id'))->get()->keyBy('activity_id');
        $leads = Lead::query()->withoutGlobalScopes()->whereKey($rows->pluck('lead_id')->filter()->unique()->all())->pluck('name', 'id');
        $done = 0;

        foreach ($rows as $a) {
            $event = $known->get($a->id);
            if ($a->status === 'cancelled') {
                if ($event !== null) {
                    $this->api($link, 'delete', $this->eventUrl($link, (string) $event->external_id), [], true);
                    $event->delete();
                    $done++;
                }

                continue;
            }
            $payload = $this->payload($link->provider, $a, $a->lead_id ? ($leads[$a->lead_id] ?? null) : null);
            $hash = hash('sha256', (string) json_encode($payload));
            if ($event !== null && $event->pushed_hash === $hash) {
                continue;
            }
            if ($event === null) {
                $body = $this->api($link, 'post', $this->eventsUrl($link), $payload);
                $id = (string) ($body['id'] ?? '');
                if ($id === '') {
                    throw new CalendarRefused('The calendar made no event id.');
                }
                CalendarEvent::query()->create(['company_id' => $link->company_id, 'link_id' => $link->id, 'activity_id' => $a->id,
                    'external_id' => mb_substr($id, 0, 255), 'pushed_hash' => $hash]);
            } else {
                $this->api($link, 'patch', $this->eventUrl($link, (string) $event->external_id), $payload);
                $event->forceFill(['pushed_hash' => $hash])->save();
            }
            $done++;
        }

        return $done;
    }

    private function pull(CalendarLink $link, CarbonImmutable $now): int
    {
        $since = CarbonImmutable::parse($link->last_pulled_at ?? $now->subDay())->utc();
        $items = $link->provider === 'google'
            ? (array) ($this->api($link, 'get', $this->eventsUrl($link), ['updatedMin' => $since->format('Y-m-d\TH:i:s\Z'), 'showDeleted' => 'true', 'maxResults' => '250'])['items'] ?? [])
            : (array) ($this->api($link, 'get', self::MS_API.'/me/events', ['$filter' => 'lastModifiedDateTime ge '.$since->format('Y-m-d\TH:i:s\Z'),
                '$select' => 'id,start,end,isCancelled', '$top' => '100'])['value'] ?? []);
        $done = 0;

        foreach ($items as $item) {
            $id = (string) ($item['id'] ?? '');
            $event = $id === '' ? null : CalendarEvent::query()->withoutGlobalScopes()->where('link_id', $link->id)->where('external_id', $id)->first();
            if ($event === null) {
                continue; // ⛔ আমাদের পাঠানো নয় — মানুষের নিজের ঘটনা, পড়া বা রাখা হয় না
            }
            $a = Activity::query()->withoutGlobalScopes()->find($event->activity_id);
            if ($a === null || $a->status !== 'open') {
                continue;
            }
            $gone = $link->provider === 'google' ? ($item['status'] ?? '') === 'cancelled' : (bool) ($item['isCancelled'] ?? false);
            if ($gone) {
                $this->activities->cancel($a, (string) __('crm::activity.calendar_removed'));
                $event->delete();
                $done++;

                continue;
            }
            $start = $this->when($item['start'] ?? null);
            $end = $this->when($item['end'] ?? null);
            if ($start === null) {
                continue;
            }
            $minutes = $end === null ? (int) ($a->duration_minutes ?: 30) : max(5, min(1440, (int) $start->diffInMinutes($end)));
            if (! CarbonImmutable::parse($a->due_at)->equalTo($start) || $minutes !== (int) ($a->duration_minutes ?: 30)) {
                // ⛔ খাতায় সময় অ্যাপের সময়-অঞ্চলে (ঢাকা) — UTC সরাসরি রাখলে ৬ ঘণ্টা সরে যেত
                $a->forceFill(['due_at' => $start->setTimezone((string) config('app.timezone')), 'duration_minutes' => $minutes])->save();
                // ⓘ নতুন সময়ই এখন "পাঠানো" — ফেরত পাঠিয়ে চক্র নয়
                $lead = $a->lead_id ? Lead::query()->withoutGlobalScopes()->whereKey($a->lead_id)->value('name') : null;
                $event->forceFill(['pushed_hash' => hash('sha256', (string) json_encode($this->payload($link->provider, $a, $lead)))])->save();
                $done++;
            }
        }
        $link->forceFill(['last_pulled_at' => $now])->save();

        return $done;
    }

    /** @return array<string, mixed> ⛔ কেবল ধরন, বিষয়, জায়গা, লিডের নাম */
    private function payload(string $provider, Activity $a, ?string $lead): array
    {
        $start = CarbonImmutable::parse($a->due_at)->utc();
        $end = $start->addMinutes(max(5, (int) ($a->duration_minutes ?: 30)));
        $title = __('crm::activity.kind.'.$a->kind).': '.$a->subject.($lead ? ' — '.$lead : '');
        $free = $a->kind === 'todo';

        return $provider === 'google'
            ? ['summary' => $title, 'location' => (string) ($a->location ?? ''), 'transparency' => $free ? 'transparent' : 'opaque',
                'start' => ['dateTime' => $start->format('Y-m-d\TH:i:s\Z')], 'end' => ['dateTime' => $end->format('Y-m-d\TH:i:s\Z')]]
            : ['subject' => $title, 'location' => ['displayName' => (string) ($a->location ?? '')], 'showAs' => $free ? 'free' : 'busy',
                'start' => ['dateTime' => $start->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'], 'end' => ['dateTime' => $end->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC']];
    }

    /** @param  array<string, mixed>|null  $at */
    private function when(?array $at): ?CarbonImmutable
    {
        if (empty($at['dateTime'])) {
            return null; // ⓘ সারাদিনের ঘটনা — সময় নেই, কাজের সময় সরে না
        }
        $tz = (string) ($at['timeZone'] ?? 'UTC');

        try {
            return CarbonImmutable::parse((string) $at['dateTime'], str_ends_with((string) $at['dateTime'], 'Z') || preg_match('/[+-]\d\d:\d\d$/', (string) $at['dateTime']) ? null : $tz)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function eventsUrl(CalendarLink $link): string
    {
        return $link->provider === 'google'
            ? self::GOOGLE_API.'/calendars/'.rawurlencode((string) $link->calendar_id).'/events'
            : self::MS_API.'/me/events';
    }

    private function eventUrl(CalendarLink $link, string $id): string
    {
        return $this->eventsUrl($link).'/'.rawurlencode($id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function api(CalendarLink $link, string $method, string $url, array $data, bool $goneIsFine = false): array
    {
        $token = $this->access($link);

        try {
            $request = Http::withToken($token)->acceptJson()->timeout(15)->connectTimeout(5)
                ->withHeaders($link->provider === 'microsoft' ? ['Prefer' => 'outlook.timezone="UTC"'] : []);
            /** @var Response $response */
            $response = match ($method) {
                'get' => $request->get($url, $data),
                'post' => $request->asJson()->post($url, $data),
                'patch' => $request->asJson()->patch($url, $data),
                default => $request->delete($url),
            };
        } catch (Throwable) {
            throw new CalendarRefused('The calendar could not be reached.');
        }

        if ($response->successful() || ($goneIsFine && in_array($response->status(), [404, 410], true))) {
            return (array) ($response->json() ?? []);
        }

        if ($response->status() === 401) {
            // ⓘ ঢোকার টোকেন আর চলে না — পরের বার refresh থেকে নতুন; refresh-ও না চললে তখন জোড়া বন্ধ
            $link->forceFill(['credentials' => ['access' => null, 'expires_at' => 0] + (array) ($link->credentials ?? [])])->save();
        }

        throw new CalendarRefused($this->errorOf($response));
    }

    /** ⓘ মেয়াদ পেরোলে refresh টোকেনে নতুন; refresh-ও না চললে জোড়া বন্ধ — মানুষকে আবার জুড়তে হবে */
    private function access(CalendarLink $link): string
    {
        $cred = (array) ($link->credentials ?? []);
        if (! empty($cred['access']) && (int) ($cred['expires_at'] ?? 0) > CarbonImmutable::now()->getTimestamp()) {
            return (string) $cred['access'];
        }
        if (empty($cred['refresh']) || ! $this->configured((string) $link->provider)) {
            throw new CalendarRefused('The calendar key is gone — join the calendar again.', true);
        }
        $c = $this->config((string) $link->provider);
        $body = $this->tokenCall((string) $link->provider, ['grant_type' => 'refresh_token', 'refresh_token' => (string) $cred['refresh'],
            'client_id' => $c['client_id'], 'client_secret' => $c['client_secret']], true);
        $cred['access'] = (string) $body['access_token'];
        $cred['expires_at'] = CarbonImmutable::now()->addSeconds(max(60, (int) ($body['expires_in'] ?? 3600)) - 60)->getTimestamp();
        if (! empty($body['refresh_token'])) {
            $cred['refresh'] = (string) $body['refresh_token']; // ⓘ Microsoft প্রতিবার নতুন দেয়
        }
        $link->forceFill(['credentials' => $cred])->save();

        return (string) $cred['access'];
    }

    /**
     * @param  array<string, string>  $form
     * @return array<string, mixed>
     */
    private function tokenCall(string $provider, array $form, bool $refreshing = false): array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(15)->connectTimeout(5)->post($provider === 'google' ? self::GOOGLE_TOKEN : self::MS_TOKEN, $form);
        } catch (Throwable) {
            throw $refreshing ? new CalendarRefused('The calendar could not be reached.') : new InvalidArgumentException('The calendar could not be reached.');
        }
        $body = (array) ($response->json() ?? []);
        if (! $response->successful() || empty($body['access_token'])) {
            // ⛔ কোড বা টোকেন ভুলের লেখায় নয় — কেবল ভুলের নাম
            $why = mb_substr((string) ($body['error'] ?? 'HTTP '.$response->status()), 0, 60);
            throw $refreshing
                ? new CalendarRefused('The calendar refused the key ('.$why.') — join the calendar again.', true)
                : new InvalidArgumentException('The calendar refused ('.$why.').');
        }

        return $body;
    }

    private function errorOf(Response $response): string
    {
        $body = (array) ($response->json() ?? []);
        $error = '';
        foreach (['error.message', 'error_description', 'message'] as $key) {
            $value = data_get($body, $key);
            if (is_scalar($value) && trim((string) $value) !== '') {
                $error = trim((string) $value);
                break;
            }
        }

        return 'Calendar: '.($error !== '' ? mb_substr($error, 0, 300) : 'HTTP '.$response->status());
    }

    private function scrub(CalendarLink $link, string $text): string
    {
        foreach (['access', 'refresh'] as $key) {
            $secret = (string) (($link->credentials ?? [])[$key] ?? '');
            if ($secret !== '') {
                $text = str_replace($secret, '***', $text);
            }
        }

        return $text;
    }

    /** @return array{client_id: string, client_secret: string} */
    private function config(string $provider): array
    {
        $this->mustBe(in_array($provider, self::PROVIDERS, true), 'Pick Google or Outlook.');
        $key = $provider === 'google' ? 'services.google_calendar' : 'services.microsoft_calendar';

        return ['client_id' => trim((string) config($key.'.client_id', '')), 'client_secret' => trim((string) config($key.'.client_secret', ''))];
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
