<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking;

use App\Core\Engines\Booking\Contracts\BookingStore;
use App\Core\Engines\Schedule\ScheduleEngine;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বুকিং ইঞ্জিন — খালি সময় খোঁজা আর বুক করা, এক জায়গায় (নকশার অংশ ৩; মালিক, ১৯ ডিসেম্বর ২০২৬: "কোর ইঞ্জিন")।
 *
 * ⓘ রিসেপশন, ওয়াক-ইন থেকে বুকিং, ওয়েব, অ্যাপ, API আর গুগল — সবাই কেবল এই দুই দরজা ডাকে: [[freeStarts()]] আর [[book()]]।
 * ⛔ দ্বৈত বুকিংয়ের তিন স্তরের দেয়াল: (১) শাখার সারি তালা, (২) প্রতি ঘরে এক সারি + unique সূচি (ডাটাবেস নিজে ফেরায়),
 *    (৩) একই চাবি দুবার এলে একই বুকিং (idempotency)।
 * ⓘ রং বসার মতো অপেক্ষার টুকরোয় কর্মী ছাড়া পান, চেয়ার/রুম ধরা থাকে (Phorest/Zenoti-র "processing time")।
 */
final class BookingEngine
{
    /** এক ঘর = ৫ মিনিট (নকশা)। */
    public const CELL = 5;

    public function __construct(
        private readonly BookingStore $store,
        private readonly ScheduleEngine $schedule,
    ) {}

    /**
     * দিনের খালি শুরুর সময় — প্রতিটার সঙ্গে ইঞ্জিন কোন কর্মী/রুম বসাত।
     *
     * @param  list<array{service_id:int, variant_id?:int|null, professional_id?:int|null}>  $lines
     * ⭐ snug (পরিকল্পনা §13 সারি ১৫, "গ্যাপ না রেখে"): সময়টা কর্মীর আগের বুকিং বা কাজের শুরুর ঠিক গায়ে, অথবা শেষটা পরের বুকিং বা কাজের শেষের
     *   ঠিক গায়ে — ডেস্ক এগুলো আগে দেখায়, যাতে দিনের মাঝে ১৫-২০ মিনিটের অকেজো ফাঁক না থাকে।
     *
     * @return list<array{starts_at: CarbonImmutable, lines: list<PlacedLine>, snug: bool}>
     */
    public function freeStarts(int $branchId, array $lines, CarbonImmutable $day, bool $parallel = false, int $step = self::CELL, int $limit = 200): array
    {
        $out = [];

        foreach ($this->schedule->branchOpen($branchId, $day) as [$open, $close]) {
            for ($t = self::ceilToCell($open); $t < $close && count($out) < $limit; $t = $t->addMinutes($step)) {
                $placed = $this->place($branchId, $lines, $t, $parallel);

                // ⛔ সব লাইনের শেষ — parallel-এ আগের লম্বা লাইনও বন্ধের পরে গড়াতে পারে (Tab2-র review)
                if ($placed !== null && max(array_map(static fn (PlacedLine $l) => $l->endsAt, $placed)) <= $close) {
                    $out[] = ['starts_at' => $t, 'lines' => $placed, 'snug' => $this->snug($branchId, $placed)];
                }
            }
        }

        return $out;
    }

    /** @param  list<PlacedLine>  $placed */
    private function snug(int $branchId, array $placed): bool
    {
        $first = $placed[0];
        if ($first->professionalId === null) {
            return false;
        }
        $pro = $first->professionalId;
        $start = $first->startsAt;
        $end = max(array_map(static fn (PlacedLine $l) => $l->endsAt, $placed));
        $taken = $this->store->takenCells($branchId, 'pro', [$pro], $start->subMinutes(self::CELL), $end->addMinutes(self::CELL))['pro:'.$pro] ?? [];
        $before = self::cells($start->subMinutes(self::CELL), $start)[0];
        $after = self::cells($end, $end->addMinutes(self::CELL))[0];

        return isset($taken[$before]) || isset($taken[$after])
            || ! $this->schedule->covers($pro, $branchId, $start->subMinutes(self::CELL), $start)
            || ! $this->schedule->covers($pro, $branchId, $end, $end->addMinutes(self::CELL));
    }

    /**
     * বুক করা — এক লেনদেনে: শাখা তালা → একই চাবি আগে এসেছে কি না → আবার যাচাই → বুকিং, লাইন আর ঘর লেখা।
     *
     * @throws SlotTaken সময়টা আর খালি না থাকলে
     */
    public function book(BookingRequest $request, string $idempotencyKey): int
    {
        try {
            return DB::transaction(function () use ($request, $idempotencyKey): int {
                $this->store->lockBranch($request->branchId);

                $earlier = $this->store->findByIdempotencyKey($request->branchId, $idempotencyKey);

                if ($earlier !== null) {
                    return $earlier;
                }

                $placed = $this->place($request->branchId, $request->lines, $request->startsAt, $request->parallel);

                if ($placed === null) {
                    throw new SlotTaken('slot_taken');
                }

                return $this->store->persist($request, $placed, $idempotencyKey);
            });
        } catch (QueryException $e) {
            // ⛔ দেয়ালের দ্বিতীয় স্তর — অন্য প্রক্রিয়া একই ঘর আগে লিখেছে (unique ভাঙা, SQLSTATE 23000)
            // ⓘ কেবল unique ভাঙা (MySQL 1062 / SQLite UNIQUE) — FK ভাঙা আসল ডাটা-ভুল, ঢাকা পড়বে না
            if ((string) $e->getCode() === '23000' && ((int) ($e->errorInfo[1] ?? 0) === 1062 || str_contains($e->getMessage(), 'UNIQUE constraint failed'))) {
                throw new SlotTaken('slot_taken', 0, $e);
            }

            throw $e;
        }
    }

    /**
     * লাইনগুলো বসানো — একটার পর একটা (বা সব একসাথে); না বসলে null।
     *
     * @param  list<array{service_id:int, variant_id?:int|null, professional_id?:int|null}>  $lines
     * @return list<PlacedLine>|null
     */
    public function place(int $branchId, array $lines, CarbonImmutable $start, bool $parallel = false): ?array
    {
        $usedPro = [];
        $usedRes = [];
        $room = null;

        return $this->placeInto($branchId, $lines, $start, $parallel, $usedPro, $usedRes, $room);
    }

    /**
     * ⭐ দলগত আর কাপল বুকিং (পরিকল্পনা §13 সারি ৮ আর ৯) — কয়েকজন অতিথি এক লেনদেনে, প্রত্যেকে নিজের বুকিং, একই group_key।
     *
     * ⓘ এক অতিথির কর্মী বা চেয়ার আরেকজনকে দেওয়া হয় না — সবার ধরা ঘর একসাথে গোনা হয় (বিয়ের দল: ৪ জনে ৪ কর্মী)।
     * ⭐ $sameRoom (কাপল/স্পা): প্রথম অতিথির রুম পরের অতিথিরাও পান, যদি রুমটার capacity অতিথির সংখ্যার সমান বা বেশি হয়;
     *    রুমের ঘর একবারই ধরা হয়, তাই রুমটা অন্য কেউ পায় না, আর দুজন সত্যিই একই রুমে।
     * ⛔ কেউ না বসলে কারও বুকিং হয় না (সবাই, নয়তো কেউ না) — দেয়াল আর idempotency [[book()]]-এর মতোই; চাবি অতিথি ধরে "$key:g<i>"।
     *
     * @param  list<BookingRequest>  $guests  একই শাখা
     * @return list<int>  বুকিংয়ের id, অতিথির ক্রমে
     *
     * @throws SlotTaken কেউ না বসলে
     */
    public function bookGroup(array $guests, bool $sameRoom, string $idempotencyKey): array
    {
        if (count($guests) < 2 || count(array_unique(array_map(static fn (BookingRequest $g): int => $g->branchId, $guests))) !== 1) {
            throw new \InvalidArgumentException('a group is two or more guests at one branch');
        }
        $branchId = $guests[0]->branchId;

        try {
            return DB::transaction(function () use ($guests, $sameRoom, $idempotencyKey, $branchId): array {
                $this->store->lockBranch($branchId);

                $earlier = $this->store->findByIdempotencyKey($branchId, $idempotencyKey.':g0');
                if ($earlier !== null) {
                    return array_values(array_filter(array_map(
                        fn (int $i): ?int => $this->store->findByIdempotencyKey($branchId, $idempotencyKey.':g'.$i),
                        array_keys($guests),
                    )));
                }

                $usedPro = [];
                $usedRes = [];
                $room = $sameRoom ? ['need' => count($guests), 'ids' => []] : null;
                $all = [];
                foreach ($guests as $guest) {
                    $placed = $this->placeInto($branchId, $guest->lines, $guest->startsAt, $guest->parallel, $usedPro, $usedRes, $room);
                    if ($placed === null) {
                        throw new SlotTaken('slot_taken');
                    }
                    $all[] = $placed;
                }

                $ids = [];
                foreach ($guests as $i => $guest) {
                    $ids[] = $this->store->persist($guest, $all[$i], $idempotencyKey.':g'.$i);
                }

                return $ids;
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' && ((int) ($e->errorInfo[1] ?? 0) === 1062 || str_contains($e->getMessage(), 'UNIQUE constraint failed'))) {
                throw new SlotTaken('slot_taken', 0, $e);
            }

            throw $e;
        }
    }

    /**
     * @param  list<array{service_id:int, variant_id?:int|null, professional_id?:int|null}>  $lines
     * @param  array<int, array<int, true>>  $usedPro  এই অনুরোধে (বা দলে) ইতিমধ্যে ধরা: proId => [cell => true]
     * @param  array<int, array<int, true>>  $usedRes  resId => [cell => true]
     * @param  array{need:int, ids: array<int, int>}|null  $room  কাপল: typeId => প্রথম অতিথির রুম
     * @return list<PlacedLine>|null
     */
    private function placeInto(int $branchId, array $lines, CarbonImmutable $start, bool $parallel, array &$usedPro, array &$usedRes, ?array &$room): ?array
    {
        $placed = [];
        $cursor = $start;

        foreach ($lines as $line) {
            $shape = $this->store->shape((int) $line['service_id'], $line['variant_id'] ?? null);
            $lineStart = $parallel ? $start : $cursor;
            $lineEnd = $lineStart->addMinutes($shape['total']);

            $proCells = [];
            $proWindows = [];
            foreach ($shape['segments'] as [$offset, $length, $needsPro]) {
                if ($needsPro && $length > 0) {
                    $a = $lineStart->addMinutes($offset);
                    $b = $a->addMinutes($length);
                    $proWindows[] = [$a, $b];
                    array_push($proCells, ...self::cells($a, $b));
                }
            }
            $resCells = self::cells($lineStart, $lineEnd);

            $asked = $line['professional_id'] ?? null;
            $pros = $asked !== null ? [(int) $asked] : $this->store->candidates($branchId, (int) $line['service_id'], $start);
            $taken = $this->store->takenCells($branchId, 'pro', $pros, $lineStart, $lineEnd);

            $pro = null;
            foreach ($pros as $candidate) {
                if ($this->proFits($candidate, $branchId, $proWindows, $proCells, $taken['pro:'.$candidate] ?? [], $usedPro[$candidate] ?? [])) {
                    $pro = $candidate;
                    break;
                }
            }

            if ($pro === null && $proCells !== []) {
                return null;
            }

            $resources = [];
            $shared = [];
            foreach ($shape['needs'] as $typeId => $qty) {
                $ids = $this->store->resources($branchId, (int) $typeId);
                $busy = $this->store->takenCells($branchId, 'resource', $ids, $lineStart, $lineEnd);

                // ⭐ কাপল: আগের অতিথির রুম — বাইরের কারও ধরা না থাকলেই চলবে; দলের নিজের ধরা ঘর আবার ধরা হয় না
                $mine = $room['ids'][(int) $typeId] ?? null;
                if ($mine !== null) {
                    if (! self::free($resCells, $busy['resource:'.$mine] ?? [], [])) {
                        return null;
                    }
                    $resources[] = $mine;
                    foreach ($resCells as $c) {
                        if (isset($usedRes[$mine][$c])) {
                            $shared[$mine.':'.$c] = true;
                        }
                    }

                    continue;
                }

                $got = 0;
                foreach ($ids as $rid) {
                    if ($got >= $qty) {
                        break;
                    }
                    if (self::free($resCells, $busy['resource:'.$rid] ?? [], $usedRes[$rid] ?? [])
                        && ($room === null || $qty !== 1 || $this->store->capacity($rid) >= $room['need'])) {
                        $resources[] = $rid;
                        $got++;
                        if ($room !== null && $qty === 1) {
                            $room['ids'][(int) $typeId] = $rid;
                        }
                    }
                }
                if ($got < $qty) {
                    return null;
                }
            }

            if ($pro !== null) {
                $usedPro[$pro] = ($usedPro[$pro] ?? []) + array_fill_keys($proCells, true);
            }
            foreach ($resources as $rid) {
                $usedRes[$rid] = ($usedRes[$rid] ?? []) + array_fill_keys($resCells, true);
            }

            $placed[] = new PlacedLine(
                serviceId: (int) $line['service_id'],
                variantId: $line['variant_id'] ?? null,
                professionalId: $pro,
                anyPro: $asked === null,
                resourceIds: $resources,
                startsAt: $lineStart,
                endsAt: $lineEnd,
                price: $shape['price'],
                proCells: $proCells,
                resourceCells: $resCells,
                sharedCells: $shared,
            );
            $cursor = $lineEnd;
        }

        return $placed;
    }

    /**
     * @param  list<array{0:CarbonImmutable,1:CarbonImmutable}>  $windows
     * @param  list<int>  $cells
     * @param  array<int,true>  $taken
     * @param  array<int,true>  $used
     */
    private function proFits(int $pro, int $branchId, array $windows, array $cells, array $taken, array $used): bool
    {
        foreach ($windows as [$a, $b]) {
            if (! $this->schedule->covers($pro, $branchId, $a, $b)) {
                return false;
            }
        }

        return self::free($cells, $taken, $used);
    }

    /**
     * @param  list<int>  $cells
     * @param  array<int,true>  $taken
     * @param  array<int,true>  $used
     */
    private static function free(array $cells, array $taken, array $used): bool
    {
        foreach ($cells as $c) {
            if (isset($taken[$c]) || isset($used[$c])) {
                return false;
            }
        }

        return true;
    }

    /** [from, to) জানালার ঘরগুলোর সংখ্যা (UTC মিনিট ÷ ঘর)। @return list<int> */
    public static function cells(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $first = intdiv($from->getTimestamp(), 60 * self::CELL);
        $last = intdiv($to->getTimestamp() - 1, 60 * self::CELL);

        return $last >= $first ? range($first, $last) : [];
    }

    /** ঘরের সংখ্যা থেকে সময় (UTC)। */
    public static function cellTime(int $cell): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampUTC($cell * 60 * self::CELL);
    }

    private static function ceilToCell(CarbonImmutable $t): CarbonImmutable
    {
        $size = 60 * self::CELL;
        $ts = $t->getTimestamp();

        return CarbonImmutable::createFromTimestampUTC((int) (ceil($ts / $size) * $size));
    }
}
