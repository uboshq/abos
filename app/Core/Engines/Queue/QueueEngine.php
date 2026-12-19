<?php

declare(strict_types=1);

namespace App\Core\Engines\Queue;

use App\Core\Engines\Queue\Contracts\QueueStore;
use App\Core\Engines\Queue\Contracts\TicketDone;
use App\Core\Engines\Schedule\ScheduleEngine;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ লাইন ইঞ্জিন — ওয়াক-ইন টোকেন, এক জায়গায় (মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু")।
 *
 * কাজ: টোকেন দেওয়া (শাখা + দিনে এক নম্বর), পরের জনকে ডাকা (VIP → বয়স্ক → সাধারণ, তারপর নম্বর), কর্মীদের পালা
 * (সবচেয়ে কম সেবা-দেওয়া, তারপর সবচেয়ে বেশিক্ষণ খালি), অপেক্ষার সময় (কাজে-থাকা কর্মী [[ScheduleEngine]] থেকে),
 * "চলে গেছেন" কারণসহ। অবস্থা: waiting → called → serving → done; পাশের পথ left।
 *
 * ⓘ ডাটা আসে [[QueueStore]] দিয়ে; ইঞ্জিন কোনো মডিউলের নাম জানে না। ⓘ কথা বলে কারণের কোডে ([[QueueRefused]])।
 */
final class QueueEngine
{
    public const WAITING = 'waiting';

    public const CALLED = 'called';

    public const SERVING = 'serving';

    public const DONE = 'done';

    public const LEFT = 'left';

    public const OPEN = [self::WAITING, self::CALLED];

    /** ডাকার ক্রম */
    public const PRIORITIES = ['vip', 'elder', 'normal'];

    public const SOURCES = ['desk', 'qr', 'web', 'sms', 'kiosk'];

    /** বাইরে থেকে (QR/ওয়েব) এক ফোনে দিনে কয়টা */
    public const PHONE_DAY_LIMIT = 3;

    public function __construct(private readonly QueueStore $store, private readonly ScheduleEngine $schedule) {}

    /**
     * নতুন টোকেন — নম্বরটা unique দেয়ালে; দুই ডেস্ক একসাথে চাপলে একজন ফেরে, আবার চেষ্টা করে।
     *
     * @param  array<string, mixed>  $data  name, phone, customer_id, services, professional_id, priority, created_by …
     * @return int টোকেনের id
     */
    public function issue(int $branchId, array $data, string $source = 'desk'): int
    {
        $day = CarbonImmutable::today();
        $priority = $data['priority'] ?? 'normal';
        $data['priority'] = in_array($priority, self::PRIORITIES, true) ? $priority : 'normal';
        $source = in_array($source, self::SOURCES, true) ? $source : 'desk';
        $data['phone'] = self::phone($data['phone'] ?? null);
        // ⭐ সারি 25: গ্রাহক নিজে কর্মী চাইলেন = "request" — পালায় গোনা হয় না; সেবার id থাকলে কেবল দক্ষ কর্মী
        $data['professional_id'] = filled($data['professional_id'] ?? null) ? (int) $data['professional_id'] : null;
        $data['requested'] = $data['professional_id'] !== null;
        $data['service_ids'] = self::ids($data['service_ids'] ?? []);

        if ($source !== 'desk' && $data['phone'] !== null && $this->store->countForPhone($branchId, $day, $data['phone']) >= self::PHONE_DAY_LIMIT) {
            throw new QueueRefused('too_many', 'phone');
        }

        for ($try = 0; ; $try++) {
            try {
                $id = DB::transaction(fn (): int => $this->store->create([
                    ...$data,
                    'branch_id' => $branchId,
                    'day' => $day->toDateString(),
                    'number' => $this->store->lockedMaxNumber($branchId, $day) + 1,
                    'state' => self::WAITING,
                    'source' => $source,
                ]));
                break;
            } catch (QueryException $e) {
                if ($try >= 4 || ! str_contains(strtolower($e->getMessage()), 'unique')) {
                    throw $e;
                }
            }
        }

        $this->refreshEtas($branchId);

        return $id;
    }

    /** ডাকা — অপেক্ষায় বা আগে-ডাকা টোকেন; মডিউল জানায় (SMS) */
    public function call(int $id, ?string $station = null): void
    {
        DB::transaction(function () use ($id, $station): void {
            $t = $this->expect($id, self::OPEN);
            $changes = ['state' => self::CALLED, 'called_at' => CarbonImmutable::now(), 'station' => self::text($station, 40) ?? $t['station']];
            $this->store->update($id, $changes);
            $this->store->announceCalled([...$t, ...$changes]);
        });
    }

    /**
     * পরের জন — ক্রমের প্রথম অপেক্ষার টোকেন ডাকা; কেউ না থাকলে null।
     */
    public function callNext(int $branchId, ?string $station = null): ?int
    {
        $next = collect($this->waiting($branchId))->firstWhere('state', self::WAITING);
        if ($next === null) {
            return null;
        }
        $this->call((int) $next['id'], $station);

        return (int) $next['id'];
    }

    /**
     * চেয়ারে বসানো — কর্মী না বললে পালার পরের জন ([[nextProfessional()]])।
     * ⛔ সারি 25: ডেস্ক বা গ্রাহক যাঁকে বললেন তিনি এই সেবার দক্ষতা না রাখলে "না" (not_skilled) — পরিকল্পনা §11-এর শর্ত।
     */
    public function serve(int $id, ?string $station = null, ?int $professionalId = null): void
    {
        DB::transaction(function () use ($id, $station, $professionalId): void {
            $t = $this->expect($id, self::OPEN);
            $named = $professionalId ?? ($t['professional_id'] !== null ? (int) $t['professional_id'] : null);
            if ($named !== null) {
                $able = $this->store->canServe((int) $t['branch_id'], self::ids($t['service_ids'] ?? []), CarbonImmutable::now());
                if ($able !== null && ! in_array($named, $able, true)) {
                    throw new QueueRefused('not_skilled', 'professional_id', (int) $t['number']);
                }
            }
            $pro = $named ?? $this->nextProfessional((int) $t['branch_id'], $t);
            $this->store->update($id, [
                'state' => self::SERVING, 'serving_at' => CarbonImmutable::now(), 'called_at' => $t['called_at'] ?? CarbonImmutable::now(),
                'station' => self::text($station, 40) ?? $t['station'], 'professional_id' => $pro,
            ]);
        });
        $this->refreshEtas($this->branchOf($id));
    }

    /** সেবা শেষ — বিল হলে তার নম্বর */
    public function finish(int $id, ?int $salesInvoiceId = null): void
    {
        DB::transaction(function () use ($id, $salesInvoiceId): void {
            $t = $this->expect($id, [self::SERVING]);
            $this->store->update($id, ['state' => self::DONE, 'done_at' => CarbonImmutable::now(), 'sales_invoice_id' => $salesInvoiceId ?? ($t['sales_invoice_id'] ?? null)]);
            // ⭐ সেবা শেষ — ব্যাকবারের মাল (abos-64); জমা হওয়ার পরে, ভুলে টোকেন থামে না
            if (app()->bound(TicketDone::class)) {
                DB::afterCommit(static function () use ($id): void {
                    try {
                        app(TicketDone::class)->done($id);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            }
        });
        $this->refreshEtas($this->branchOf($id));
    }

    /**
     * ⭐ ধরে রাখা বিল ফেলা হলো (CO, 19 ডিসেম্বর, সিদ্ধান্ত ক): মাল সেবা শেষেই খরচ — রং-শ্যাম্পু সত্যিই গেছে, তাই ফেরে না;
     *   কেবল টোকেনের ইতিহাসে লেখা থাকে "বিল ফেলা হয়েছে, মাল খরচ হয়েছে"।
     * ⓘ বিক্রির কোড বাতিলে কোনো ঘটনা ছাড়ে না (আর ওটা ছোঁয়া নিষেধ) — তাই লাইনের পর্দা খুললে খুঁজে লেখা হয়, প্রতিটায় একবারই।
     *
     * @return int কয়টা টোকেনে লেখা হলো
     */
    public function noteDroppedBills(int $branchId): int
    {
        $noted = 0;
        foreach ($this->store->droppedBills($branchId) as $d) {
            try {
                $noted += $this->store->noteDroppedBill($d['id'], $d['bill']) ? 1 : 0;
            } catch (\Throwable $e) {
                report($e); // ⓘ ইতিহাসের একটা লাইনের জন্য লাইনের পর্দা থামে না
            }
        }

        return $noted;
    }

    /** চলে গেছেন — কারণসহ; গোনায় "হারানো ওয়াক-ইন" */
    public function leave(int $id, ?string $reason = null): void
    {
        DB::transaction(function () use ($id, $reason): void {
            $this->expect($id, self::OPEN);
            $this->store->update($id, ['state' => self::LEFT, 'left_at' => CarbonImmutable::now(), 'left_reason' => self::text($reason, 120)]);
        });
        $this->refreshEtas($this->branchOf($id));
    }

    /**
     * আজকের লাইন, ডাকার ক্রমে।
     *
     * @return list<array<string, mixed>>
     */
    public function waiting(int $branchId): array
    {
        $rank = array_flip(self::PRIORITIES);
        $open = array_values(array_filter($this->store->day($branchId, CarbonImmutable::today()), fn (array $t) => in_array($t['state'], self::OPEN, true)));
        usort($open, fn (array $a, array $b) => [$rank[$a['priority']] ?? 2, $a['number']] <=> [$rank[$b['priority']] ?? 2, $b['number']]);

        return $open;
    }

    /**
     * পর্দার মাথার সংখ্যা।
     *
     * @return array{waiting: int, serving: int, done: int, left: int, avg_wait: int|null}
     */
    public function stats(int $branchId): array
    {
        $rows = collect($this->store->day($branchId, CarbonImmutable::today()));
        $waits = $rows->filter(fn ($t) => $t['serving_at'] !== null && $t['created_at'] !== null)
            ->map(fn ($t) => (int) $t['created_at']->diffInMinutes($t['serving_at'], true));

        return [
            'waiting' => $rows->whereIn('state', self::OPEN)->count(),
            'serving' => $rows->where('state', self::SERVING)->count(),
            'done' => $rows->where('state', self::DONE)->count(),
            'left' => $rows->where('state', self::LEFT)->count(),
            'avg_wait' => $waits->isEmpty() ? null : (int) round($waits->avg()),
        ];
    }

    /**
     * ⭐ পালা (টার্ন) — এখন কাজে আছেন, চেয়ারে কেউ নেই, আর এক গড় সেবার মধ্যে বুকিং নেই এমন কর্মীদের মধ্যে আজ যিনি
     *   সবচেয়ে কম পালার কাজ করেছেন, সমান হলে যিনি সবচেয়ে বেশিক্ষণ খালি। কেউ না থাকলে null (ডেস্ক পরে বাছে)।
     * ⓘ সারি 25 (পরিকল্পনা §11): টোকেনে সেবা থাকলে কেবল সেই সেবার দক্ষ কর্মী; গ্রাহকের চাওয়া কাজ (requested) পালায় গোনা হয় না।
     *
     * @param  array<string, mixed>|null  $ticket  যে টোকেনের জন্য খোঁজা (তার সেবা দেখে দক্ষতা)
     */
    public function nextProfessional(int $branchId, ?array $ticket = null): ?int
    {
        $able = $ticket === null ? null : $this->store->canServe($branchId, self::ids($ticket['service_ids'] ?? []), CarbonImmutable::now());

        foreach ($this->turns($branchId) as $row) {
            if (! $row['busy'] && ! $row['booked_soon'] && ($able === null || in_array($row['professional_id'], $able, true))) {
                return $row['professional_id'];
            }
        }

        return null;
    }

    /**
     * ⭐ পালার বোর্ড — এখন কাজে থাকা প্রত্যেক কর্মী, পালার ক্রমে: পালার কাজ, চাওয়া কাজ, চেয়ারে ব্যস্ত কি না, শিগগির বুকিং আছে কি না।
     *
     * @return list<array{professional_id: int, turns: int, requests: int, busy: bool, booked_soon: bool, last_done: int}>
     */
    public function turns(int $branchId): array
    {
        $now = CarbonImmutable::now();
        $rows = collect($this->store->day($branchId, $now->startOfDay()));
        $busy = $rows->where('state', self::SERVING)->pluck('professional_id')->filter()->map(fn ($id) => (int) $id)->all();
        $soon = array_map('intval', $this->store->bookedNear($branchId, $now, $now->addMinutes($this->averageMinutes($rows->all()))));

        $board = [];
        foreach ($this->onDuty($branchId, $now) as $p) {
            $mine = $rows->where('professional_id', $p)->where('state', self::DONE);
            $board[] = [
                'professional_id' => $p,
                'turns' => $mine->filter(fn ($t) => ! ($t['requested'] ?? false))->count(),
                'requests' => $mine->filter(fn ($t) => (bool) ($t['requested'] ?? false))->count(),
                'busy' => in_array($p, $busy, true),
                'booked_soon' => in_array($p, $soon, true),
                'last_done' => (int) ($mine->max(fn ($t) => $t['done_at']?->getTimestamp() ?? 0) ?? 0),
            ];
        }
        usort($board, fn (array $a, array $b) => [$a['turns'], $a['last_done'], $a['professional_id']] <=> [$b['turns'], $b['last_done'], $b['professional_id']]);

        return $board;
    }

    /**
     * অপেক্ষার সময় নতুন করে: খালি চেয়ার থাকলে প্রথমজন ০, তারপর প্রতি "চেয়ার-ভর্তি সারি"তে এক গড় সেবা।
     * চেয়ার = এখন কাজে থাকা কর্মী ([[ScheduleEngine]]); হিসাব না পেলে মডিউলের ধরা সংখ্যা।
     */
    public function refreshEtas(int $branchId): void
    {
        $now = CarbonImmutable::now();
        $rows = collect($this->store->day($branchId, $now->startOfDay()));
        $avg = $this->averageMinutes($rows->all());

        $busy = $rows->where('state', self::SERVING)->count();
        $staff = count($this->onDuty($branchId, $now));
        $chairs = max(1, $busy, $staff > 0 ? $staff : $this->store->defaultChairs());

        foreach ($this->waiting($branchId) as $i => $t) {
            $eta = (int) ceil(max(0, $i + $busy - $chairs + 1) * $avg / $chairs);
            if ((int) ($t['eta_min'] ?? -1) !== $eta) {
                $this->store->update((int) $t['id'], ['eta_min' => $eta]);
            }
        }
    }

    /**
     * এক সেবার গড় মিনিট — আজ তিনটার বেশি শেষ হলে তাদের গড়, নাহলে মডিউলের ধরা সংখ্যা; কম করে 5।
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function averageMinutes(array $rows): int
    {
        $done = collect($rows)->filter(fn ($t) => $t['state'] === self::DONE && $t['serving_at'] !== null && $t['done_at'] !== null)
            ->map(fn ($t) => (int) $t['serving_at']->diffInMinutes($t['done_at'], true));

        return max(5, $done->count() >= 3 ? (int) round($done->avg()) : $this->store->defaultServiceMinutes());
    }

    /** @return list<int> এখন কাজের সময়ের ভেতরে যাঁরা */
    private function onDuty(int $branchId, CarbonImmutable $now): array
    {
        return array_values(array_filter($this->store->professionals($branchId),
            fn (int $p) => $this->schedule->covers($p, $branchId, $now, $now->addMinute())));
    }

    /** @param list<string> $states @return array<string, mixed> */
    private function expect(int $id, array $states): array
    {
        $t = $this->store->lockedFind($id);
        if ($t === null || ! in_array($t['state'], $states, true)) {
            throw new QueueRefused('wrong_state', 'state', $t === null ? null : (int) $t['number']);
        }

        return $t;
    }

    private function branchOf(int $id): int
    {
        return (int) ($this->store->lockedFind($id)['branch_id'] ?? 0);
    }

    /** "W-09" — দিনের নম্বর দুই অঙ্কে */
    public static function token(int $number): string
    {
        return 'W-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
    }

    /** @return list<int> শূন্য বাদ, একবার করে */
    private static function ids(mixed $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $ids), fn (int $i) => $i > 0)));
    }

    public static function phone(mixed $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        return strlen($digits) >= 10 ? substr($digits, -11) : null;
    }

    private static function text(?string $value, int $max): ?string
    {
        return filled($value) ? mb_substr(trim((string) $value), 0, $max) : null;
    }
}
