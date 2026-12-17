<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Booking;
use App\Modules\Crm\Models\BookingPage;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * বুকিং লিংক (CRM ফাঁক-তালিকা; HubSpot Meetings / Calendly-র মতো): গ্রাহক নিজে বিক্রয়কর্মীর খালি সময় বেছে নেন।
 *
 * ⭐ খালি সময় = লিংকের দিন আর ঘণ্টার ভেতর, সাক্ষাতের মিনিট + বিরতি ধরে সারি; বাদ যায় —
 *   (১) এখন থেকে notice_hours-এর আগের সময়, (২) horizon_days-এর পরের দিন, (৩) মালিকের যেকোনো খোলা কাজ (meeting, call,
 *   visit, todo — CRM-এর Activities, এক ইঞ্জিন) যার সময়ের সাথে মেলে, বিরতিসহ, (৪) দিনের সীমা পূর্ণ হলে সেই দিন।
 * ⭐ সময় নেওয়া: লিংকের সারি তালা দিয়ে আবার মিলিয়ে দেখা হয় — একই সময় দুজন পায় না। লিড খোলে Sales-এর LeadService
 *   দিয়েই (উৎস web_form); একই ফোন/ইমেইলের খোলা লিড ৩০ দিনে থাকলে সেটাতেই। কাজটা মালিকের নামে CRM-এর meeting —
 *   তাঁর "আমার দিন"-এ ওঠে। মালিককে ভেতরের খবর যায়। গ্রাহককে নিজে থেকে SMS নয় (পাতাতেই নিশ্চিত, বাতিলের লিংকসহ)।
 * ⓘ ফাঁদের ঘর ("website") ভরা থাকলে কিছুই হয় না; একই ঠিকানা (IP-এর hash) ঘণ্টায় ৩টার বেশি নয়।
 * ⓘ বাতিল: বাতিলের চাবি কেবল sha256-এ থাকে; বাতিলে কাজটাও বাতিল (কারণসহ), সময়টা আবার খালি।
 */
final class Bookings
{
    public const PER_IP_PER_HOUR = 3;

    public function __construct(
        private readonly Activities $activities,
        private readonly LeadService $leads,
    ) {}

    /** @param array<string, mixed> $data */
    public function createPage(int $companyId, int $branchId, array $data, ?int $by = null): BookingPage
    {
        $owner = User::query()->whereKey((int) ($data['owner_user_id'] ?? 0))->first();
        $this->mustBe($owner !== null && (bool) $owner->is_active, 'A booking link needs an active owner.');
        $this->mustBe(trim((string) ($data['title'] ?? '')) !== '', 'A booking link needs a title.');
        $weekdays = array_values(array_unique(array_map('intval', (array) ($data['weekdays'] ?? []))));
        sort($weekdays);
        $this->mustBe($weekdays !== [] && min($weekdays) >= 0 && max($weekdays) <= 6, 'Pick at least one day of the week.');
        $start = $this->minutes((string) ($data['day_start'] ?? ''));
        $end = $this->minutes((string) ($data['day_end'] ?? ''));
        $duration = (int) ($data['duration_minutes'] ?? 30);
        $this->mustBe($duration >= 10 && $duration <= 240, 'A meeting is 10 to 240 minutes.');
        $this->mustBe($start !== null && $end !== null && $end - $start >= $duration, 'The day must hold at least one meeting.');

        return BookingPage::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'owner_user_id' => $owner->id,
            'title' => Str::limit(trim((string) $data['title']), 150, ''),
            'token' => Str::random(40),
            'duration_minutes' => $duration,
            'buffer_minutes' => max(0, min(120, (int) ($data['buffer_minutes'] ?? 0))),
            'weekdays' => $weekdays,
            'day_start' => (string) $data['day_start'],
            'day_end' => (string) $data['day_end'],
            'notice_hours' => max(0, min(168, (int) ($data['notice_hours'] ?? 4))),
            'horizon_days' => max(1, min(60, (int) ($data['horizon_days'] ?? 14))),
            'per_day_limit' => max(1, min(50, (int) ($data['per_day_limit'] ?? 8))),
            'location' => ($data['location'] ?? '') !== '' ? Str::limit((string) $data['location'], 200, '') : null,
            'is_active' => true,
            'created_by' => $by,
        ]);
    }

    public function close(BookingPage $page): void
    {
        $page->is_active = false;
        $page->save();
    }

    /** @return list<CarbonImmutable> খালি সময়গুলো, আগেরটা আগে */
    public function freeSlots(BookingPage $page, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        if (! $page->is_active) {
            return [];
        }
        $earliest = $now->addHours((int) $page->notice_hours);
        $lastDay = $now->startOfDay()->addDays((int) $page->horizon_days);
        $start = (int) $this->minutes($page->day_start);
        $end = (int) $this->minutes($page->day_end);
        $step = (int) $page->duration_minutes + (int) $page->buffer_minutes;
        $busy = $this->busy($page, $now->startOfDay(), $lastDay->endOfDay());
        $perDay = Booking::query()->withoutGlobalScopes()->where('page_id', $page->id)->where('status', Booking::BOOKED)
            ->where('starts_at', '>=', $now->startOfDay())->get(['starts_at'])
            ->countBy(fn (Booking $b) => $b->starts_at->format('Y-m-d'))->all();

        $slots = [];
        for ($day = $now->startOfDay(); $day->lessThanOrEqualTo($lastDay); $day = $day->addDay()) {
            if (! in_array($day->dayOfWeek, (array) $page->weekdays, true)
                || ($perDay[$day->format('Y-m-d')] ?? 0) >= (int) $page->per_day_limit) {
                continue;
            }
            for ($m = $start; $m + (int) $page->duration_minutes <= $end; $m += max(5, $step)) {
                $at = $day->addMinutes($m);
                if ($at->lessThan($earliest) || $this->clashes($at, $at->addMinutes((int) $page->duration_minutes), $busy, (int) $page->buffer_minutes)) {
                    continue;
                }
                $slots[] = $at;
            }
        }

        return $slots;
    }

    /**
     * @param  array{slot:string, name:string, phone?:?string, email?:?string, note?:?string, website?:?string}  $data
     * @return array{0: Booking, 1: string} সময়, আর বাতিলের খোলা চাবি (একবারই দেখানো হয়)
     */
    public function book(BookingPage $page, array $data, ?string $ip = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        if (trim((string) ($data['website'] ?? '')) !== '') {
            throw new LogicException('Not taken.');
        }
        $name = Str::limit(trim((string) ($data['name'] ?? '')), 150, '');
        $phone = ConsentRegister::phone($data['phone'] ?? null);
        $email = ConsentRegister::email($data['email'] ?? null);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = null;
        }
        $this->mustBe($name !== '' && ($phone !== null || $email !== null), 'A booking needs a name and a phone or an email.');
        try {
            $slot = CarbonImmutable::parse((string) ($data['slot'] ?? ''))->setSecond(0);
        } catch (\Throwable) {
            throw new InvalidArgumentException('That time is not offered.');
        }
        $ipHash = $ip !== null && $ip !== '' ? hash('sha256', 'booking|'.$page->id.'|'.$ip) : null;

        return DB::transaction(function () use ($page, $slot, $name, $phone, $email, $data, $ipHash, $now) {
            $page = BookingPage::query()->withoutGlobalScopes()->whereKey($page->id)->lockForUpdate()->firstOrFail();
            if ($ipHash !== null) {
                $recent = Booking::query()->withoutGlobalScopes()->where('page_id', $page->id)->where('ip_hash', $ipHash)
                    ->where('created_at', '>', $now->subHour())->count();
                if ($recent >= self::PER_IP_PER_HOUR) {
                    throw new LogicException('Too many bookings from here.');
                }
            }
            $offered = array_map(fn (CarbonImmutable $s) => $s->format('Y-m-d H:i'), $this->freeSlots($page, $now));
            if (! in_array($slot->format('Y-m-d H:i'), $offered, true)) {
                throw new InvalidArgumentException('That time is not offered.');
            }

            return CompanyContext::inBranch((int) $page->branch_id, function () use ($page, $slot, $name, $phone, $email, $data, $ipHash) {
                $owner = User::query()->findOrFail($page->owner_user_id);
                $note = trim((string) ($data['note'] ?? ''));
                $lead = $this->openLeadFor((int) $page->company_id, $phone, $email) ?? $this->leads->create([
                    'name' => $name,
                    'contact_person' => $name,
                    'phone' => $phone,
                    'email' => $email,
                    'source' => 'web_form',
                    'owner_user_id' => (int) $owner->id,
                    'notes' => Str::limit($page->title.($note !== '' ? ': '.$note : ''), 1000, ''),
                ], $owner);
                $activity = $this->activities->schedule([
                    'kind' => 'meeting',
                    'subject' => Str::limit($page->title.' — '.$name, 190, ''),
                    'due_at' => $slot,
                    'duration_minutes' => (int) $page->duration_minutes,
                    'location' => $page->location,
                    'owner_user_id' => (int) $page->owner_user_id,
                    'lead_id' => (int) $lead->id,
                    'description' => trim(implode("\n", array_filter([$phone, $email, $note !== '' ? Str::limit($note, 1000, '') : null]))),
                ], (int) $page->owner_user_id);
                $cancel = Str::random(40);
                $booking = Booking::query()->create([
                    'company_id' => $page->company_id,
                    'branch_id' => $page->branch_id,
                    'page_id' => $page->id,
                    'activity_id' => $activity->id,
                    'lead_id' => $lead->id,
                    'name' => $name,
                    'phone' => $phone,
                    'email' => $email,
                    'note' => $note !== '' ? Str::limit($note, 1000, '') : null,
                    'starts_at' => $slot,
                    'ends_at' => $slot->addMinutes((int) $page->duration_minutes),
                    'status' => Booking::BOOKED,
                    'cancel_token_hash' => hash('sha256', $cancel),
                    'ip_hash' => $ipHash,
                ]);
                app(NotificationService::class)->send($owner, 'crm.booking_made',
                    __('crm::booking.notice_title', ['name' => $name]),
                    __('crm::booking.notice_body', ['when' => $slot->format('d M Y, H:i'), 'title' => $page->title]),
                    route('crm.booking.index'), key: 'crm:booking:'.$booking->id, evenToSelf: true);

                return [$booking, $cancel];
            });
        });
    }

    public function findByCancelToken(string $token): ?Booking
    {
        return Booking::query()->withoutGlobalScopes()->where('cancel_token_hash', hash('sha256', $token))->first();
    }

    /** গ্রাহক নিজে (চাবিতে) বা কর্মী — শুরু হয়ে গেলে আর নয় */
    public function cancel(Booking $booking, string $reason, ?CarbonImmutable $now = null): Booking
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($booking, $reason, $now) {
            $booking = Booking::query()->withoutGlobalScopes()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status !== Booking::BOOKED || ! $booking->starts_at->isAfter($now)) {
                throw new LogicException('This booking can no longer be cancelled.');
            }
            $booking->forceFill(['status' => Booking::CANCELLED, 'cancelled_at' => $now])->save();
            $activity = $booking->activity_id === null ? null
                : Activity::query()->withoutGlobalScopes()->whereKey($booking->activity_id)->first();
            if ($activity !== null && $activity->status === 'open') {
                $this->activities->cancel($activity, $reason);
            }

            return $booking;
        });
    }

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> মালিকের খোলা কাজের সময় */
    private function busy(BookingPage $page, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Activity::query()->withoutGlobalScopes()->where('company_id', $page->company_id)
            ->where('owner_user_id', $page->owner_user_id)->where('status', 'open')
            ->whereBetween('due_at', [$from->subDay(), $to])->get(['due_at', 'duration_minutes'])
            ->map(function (Activity $a) {
                $s = CarbonImmutable::parse($a->due_at);

                return [$s, $s->addMinutes(max(1, (int) ($a->duration_minutes ?: 30)))];
            })->all();
    }

    /** @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $busy */
    private function clashes(CarbonImmutable $from, CarbonImmutable $to, array $busy, int $buffer): bool
    {
        foreach ($busy as [$s, $e]) {
            if ($from->lessThan($e->addMinutes($buffer)) && $s->lessThan($to->addMinutes($buffer))) {
                return true;
            }
        }

        return false;
    }

    private function openLeadFor(int $companyId, ?string $phone, ?string $email): ?Lead
    {
        return Lead::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(WebForms::DUPLICATE_DAYS))
            ->where(function ($q) use ($phone, $email) {
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }
                if ($email !== null) {
                    $q->orWhere('email', $email);
                }
            })
            ->orderBy('id')->first();
    }

    /** "09:30" → ৫৭০; ভুল হলে null */
    private function minutes(string $hhmm): ?int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
