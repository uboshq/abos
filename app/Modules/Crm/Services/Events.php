<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Event;
use App\Modules\Crm\Models\EventRegistration;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * ইভেন্ট আর ওয়েবিনার (CRM ফাঁক-তালিকা): খোলা পাতায় নাম লেখানো, আসনের সীমা, দরজায় কোড মিলিয়ে উপস্থিতি।
 *
 * ⭐ নাম লেখালে লিড — Sales-এর LeadService দিয়েই, একই ফোন/ইমেইলের খোলা লিড ৩০ দিনে থাকলে সেটাতেই ([[WebForms::openLeadFor()]])।
 * ⭐ আসন: ইভেন্টের সারি তালা দিয়ে গোনা — শেষ আসন দুজন পান না। একই ইভেন্টে একই ফোন দুবার নয়।
 * ⭐ শেষ হওয়ার পরে যিনি আসেননি তিনি no_show (একবারে, ইভেন্টের পাতা থেকে)।
 * ⓘ নিজে থেকে কাউকে SMS নয় (মালিকের নিয়ম) — পাতাতেই কোড আর বাতিলের লিংক দেখানো।
 */
final class Events
{
    use ReadsTheRowUnderLock;

    public function __construct(
        private readonly LeadService $leads,
        private readonly WebForms $forms,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(int $companyId, int $branchId, array $data, int $by): Event
    {
        $title = trim((string) ($data['title'] ?? ''));
        $this->mustBe($title !== '', 'An event needs a title.');
        $start = CarbonImmutable::parse((string) ($data['starts_at'] ?? ''));
        $end = CarbonImmutable::parse((string) ($data['ends_at'] ?? ''));
        $this->mustBe($end->greaterThan($start), 'An event ends after it starts.');
        $owner = User::query()->whereKey((int) ($data['owner_user_id'] ?? $by))->where('is_active', true)->first();
        $this->mustBe($owner !== null, 'An event needs an active owner.');
        $link = trim((string) ($data['online_link'] ?? ''));
        $this->mustBe($link === '' || preg_match('#^https://#i', $link) === 1, 'An online link starts with https://');

        return Event::query()->create([
            'company_id' => $companyId, 'branch_id' => $branchId, 'owner_user_id' => $owner->id,
            'title' => Str::limit($title, 150, ''),
            'about' => ($data['about'] ?? '') !== '' ? Str::limit((string) $data['about'], 3000, '') : null,
            'starts_at' => $start, 'ends_at' => $end,
            'place' => ($data['place'] ?? '') !== '' ? Str::limit((string) $data['place'], 200, '') : null,
            'online_link' => $link !== '' ? Str::limit($link, 500, '') : null,
            'seats' => ! empty($data['seats']) ? max(1, (int) $data['seats']) : null,
            'token' => Str::random(40), 'is_open' => true, 'created_by' => $by,
        ]);
    }

    public function close(Event $event): void
    {
        DB::transaction(function () use ($event): void {
            $this->lockFresh($event);
            $event->is_open = false;
            $event->save();
        });
    }

    public function seatsLeft(Event $event): ?int
    {
        if ($event->seats === null) {
            return null;
        }

        return max(0, (int) $event->seats - $this->taken($event));
    }

    /**
     * @param  array{name:string, phone?:?string, email?:?string, website?:?string}  $data
     * @return array{0: EventRegistration, 1: string} নাম লেখানো আর বাতিলের খোলা চাবি (একবারই)
     */
    public function register(Event $event, array $data, ?CarbonImmutable $now = null): array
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
        $this->mustBe($name !== '' && ($phone !== null || $email !== null), 'A name and a phone or an email.');

        return DB::transaction(function () use ($event, $name, $phone, $email, $now) {
            $event = Event::query()->withoutGlobalScopes()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if (! $event->is_open || ! $event->ends_at->isAfter($now)) {
                throw new LogicException('Sign-up is closed.');
            }
            if ($event->seats !== null && $this->taken($event) >= (int) $event->seats) {
                throw new LogicException('No seats left.');
            }
            if ($phone !== null && EventRegistration::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('phone', $phone)
                ->where('status', '!=', 'cancelled')->exists()) {
                throw new InvalidArgumentException('Already signed up.');
            }

            return CompanyContext::inBranch((int) $event->branch_id, function () use ($event, $name, $phone, $email) {
                $owner = User::query()->findOrFail($event->owner_user_id);
                $lead = $this->forms->openLeadFor((int) $event->company_id, $phone, $email, null, (int) $event->branch_id) ?? $this->leads->create([
                    'branch_id' => (int) $event->branch_id,
                    'name' => $name, 'contact_person' => $name, 'phone' => $phone, 'email' => $email,
                    'source' => 'web_form', 'owner_user_id' => (int) $owner->id,
                    'notes' => Str::limit($event->title, 1000, ''),
                ], $owner, true);
                $cancel = Str::random(40);
                $old = $phone === null ? null : EventRegistration::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('phone', $phone)->first();
                $row = [
                    'company_id' => $event->company_id, 'event_id' => $event->id, 'lead_id' => $lead->id,
                    'name' => $name, 'phone' => $phone, 'email' => $email, 'code' => $this->code($event),
                    'status' => 'registered', 'cancel_token_hash' => hash('sha256', $cancel), 'attended_at' => null,
                ];
                /* ⓘ আগে বাতিল করে আবার — একই সারি ফিরে আসে (ফোন প্রতি একটাই সারি) */
                if ($old !== null) {
                    $old->forceFill($row)->save();

                    return [$old, $cancel];
                }

                return [EventRegistration::query()->create($row), $cancel];
            });
        });
    }

    public function findByCancelToken(string $token): ?EventRegistration
    {
        return EventRegistration::query()->withoutGlobalScopes()->where('cancel_token_hash', hash('sha256', $token))->first();
    }

    public function cancel(EventRegistration $reg, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $event = Event::query()->withoutGlobalScopes()->findOrFail($reg->event_id);
        // ⓘ তালাসহ আবার পড়া — দুই ট্যাবে দুবার "বাতিল" একটাই বাতিল ([[ReadsTheRowUnderLock]])
        DB::transaction(function () use ($reg, $event, $now): void {
            $this->lockFresh($reg);
            if ($reg->status !== 'registered' || ! $event->starts_at->isAfter($now)) {
                throw new LogicException('This sign-up can no longer be cancelled.');
            }
            $reg->status = 'cancelled';
            $reg->save();
        });
    }

    /** দরজায়: কোড মিলিয়ে উপস্থিত */
    public function checkIn(Event $event, string $code, ?CarbonImmutable $now = null): EventRegistration
    {
        $reg = EventRegistration::query()->where('event_id', $event->id)->where('code', strtoupper(trim($code)))->first();
        $this->mustBe($reg !== null, 'No one signed up with that code.');
        if ($reg->status !== 'registered') {
            throw new LogicException('That sign-up is '.$reg->status.'.');
        }
        $reg->forceFill(['status' => 'attended', 'attended_at' => $now ?? CarbonImmutable::now()])->save();

        return $reg;
    }

    /** @return int শেষ হওয়ার পরে যাঁরা আসেননি — no_show */
    public function markNoShows(Event $event, ?CarbonImmutable $now = null): int
    {
        if ($event->ends_at->isAfter($now ?? CarbonImmutable::now())) {
            throw new LogicException('The event has not ended yet.');
        }

        return EventRegistration::query()->where('event_id', $event->id)->where('status', 'registered')->update(['status' => 'no_show']);
    }

    /** @return array<string, int> */
    public function counts(Event $event): array
    {
        $by = EventRegistration::query()->where('event_id', $event->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect(EventRegistration::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($by[$s] ?? 0)])->all();
    }

    private function taken(Event $event): int
    {
        return EventRegistration::query()->withoutGlobalScopes()->where('event_id', $event->id)->whereIn('status', ['registered', 'attended'])->count();
    }

    /** ৬ অক্ষরের কোড — বিভ্রান্তিকর অক্ষর বাদ (0/O, 1/I) */
    private function code(Event $event): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
            }
        } while (EventRegistration::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('code', $code)->exists());

        return $code;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
