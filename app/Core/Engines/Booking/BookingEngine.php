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

    /** @var array<string, string> সারি 50-এর দামের memo — [[linePrice()]] */
    private array $prices = [];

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

                $placed = $this->place($request->branchId, $request->lines, $request->startsAt, $request->parallel, $request->sameRoom);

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
    public function place(int $branchId, array $lines, CarbonImmutable $start, bool $parallel = false, bool $sameRoom = false): ?array
    {
        // ⭐ কাপল/স্পা (পরিকল্পনা §13 সারি ৯): একসাথে-চলা লাইনগুলো একটাই রুম পায়, যার capacity লাইনের সংখ্যার সমান বা বেশি;
        //    রুমের ঘর একবারই ধরা হয় — রুমটা অন্য কেউ পায় না, আর দুজন সত্যিই একই রুমে
        $room = $sameRoom && $parallel && count($lines) > 1 ? ['need' => count($lines), 'ids' => []] : null;
        $placed = [];
        $usedPro = [];      // এই অনুরোধে ইতিমধ্যে ধরা: proId => [cell => true]
        $usedRes = [];      // resId => [cell => true]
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

                // ⭐ কাপল: আগের লাইনের রুম — বাইরের কারও ধরা না থাকলেই চলবে; এই বুকিংয়ের নিজের ধরা ঘর আবার লেখা হয় না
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
                // ⭐ সারি 50: দাম কর্মী বসার পরে — তাঁর স্তরের দাম (স্তরের সারি না থাকলে সাধারণ দাম); একই অনুরোধে memo
                price: $this->linePrice((int) $line['service_id'], $line['variant_id'] ?? null, $branchId, $pro),
                proCells: $proCells,
                resourceCells: $resCells,
                sharedCells: $shared,
            );
            $cursor = $lineEnd;
        }

        return $placed;
    }

    /**
     * খালি-সময় খোঁজা place()-কে দিনে 200 বার পর্যন্ত ডাকে — একই (সেবা, ভ্যারিয়েন্ট, শাখা, কর্মী)-র দাম একবারই পড়া হয়।
     * memo শুধু এই ইঞ্জিন-বস্তুর জীবনে (এক অনুরোধ); নতুন অনুরোধে নতুন দাম।
     */
    private function linePrice(int $serviceId, ?int $variantId, int $branchId, ?int $proId): string
    {
        $key = $serviceId.':'.($variantId ?? '-').':'.$branchId.':'.($proId ?? '-');

        return $this->prices[$key] ??= $this->store->linePrice($serviceId, $variantId, $branchId, $proId);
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
