<?php

declare(strict_types=1);

namespace App\Core\Engines\Rota;

use App\Core\Engines\Rota\Contracts\RotaStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ রোস্টার ইঞ্জিন — কে কোন শাখায় কোন দিন কখন (মালিকের পরিকল্পনা ৩: "শিফট, বিরতি, ছুটি (HR থেকে), সাময়িক অন্য শাখায় বদলি"):
 *   · শিফট বসানো/বদল: সময় ঠিক, বিরতি শিফটের ভেতরে আর একটার ওপর আরেকটা নয়; একই দিনে অন্য শাখার শিফটের সঙ্গে মেলে না (বদলি = অন্য শাখায় শিফট);
 *     ছুটির দিনে নয়; বদলালে আগের বুকিং নতুন সময়ের বাইরে পড়লে নয়;
 *   · শিফট তোলা: সেদিনের বুকিং থাকলে নয়;
 *   · সপ্তাহ নকল: আগের সপ্তাহের শিফট পরের সপ্তাহে — ছুটি, মেলা-না-মেলা শিফট আর আগে থেকে বসানো দিন বাদ।
 * ⓘ ইঞ্জিন কোনো মডিউলের নাম জানে না; ডাটা [[Contracts\RotaStore]] দিয়ে। খালি সময়ের হিসাব [[\App\Core\Engines\Schedule\ScheduleEngine]]-এর।
 */
final class RotaEngine
{
    public function __construct(private readonly RotaStore $store) {}

    /** @param list<array{0: string, 1: string}> $breaks */
    public function put(int $professionalId, int $branchId, string $date, string $start, string $end, array $breaks, ?int $by): void
    {
        self::day($date);
        [$s, $e] = [self::minutes($start), self::minutes($end)];
        if ($e <= $s) {
            throw new RotaRefused('bad_time');
        }
        $clean = [];
        foreach ($breaks as $b) {
            [$bs, $be] = [self::minutes((string) ($b[0] ?? '')), self::minutes((string) ($b[1] ?? ''))];
            if ($be <= $bs || $bs < $s || $be > $e) {
                throw new RotaRefused('bad_break', ['break' => ($b[0] ?? '').'–'.($b[1] ?? '')]);
            }
            $clean[] = [$bs, $be];
        }
        usort($clean, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        for ($i = 1; $i < count($clean); $i++) {
            if ($clean[$i][0] < $clean[$i - 1][1]) {
                throw new RotaRefused('bad_break', ['break' => self::hm($clean[$i][0]).'–'.self::hm($clean[$i][1])]);
            }
        }

        DB::transaction(function () use ($professionalId, $branchId, $date, $s, $e, $clean, $by): void {
            if ($this->store->onLeave($professionalId, $date)) {
                throw new RotaRefused('on_leave');
            }
            foreach ($this->store->shiftsOn($professionalId, $date) as $other) {
                if ($other['branch_id'] !== $branchId && self::minutes($other['start']) < $e && $s < self::minutes($other['end'])) {
                    throw new RotaRefused('overlap', ['from' => $other['start'], 'to' => $other['end']]);
                }
            }
            $outside = $this->store->bookingsOutside($professionalId, $branchId, $date, self::hm($s), self::hm($e),
                array_map(fn (array $b): array => [self::hm($b[0]), self::hm($b[1])], $clean));
            if ($outside > 0) {
                throw new RotaRefused('bookings_outside', ['n' => (string) $outside]);
            }
            $this->store->save($professionalId, $branchId, $date, self::hm($s), self::hm($e), array_map(fn (array $b): array => [self::hm($b[0]), self::hm($b[1])], $clean), $by);
        });
    }

    public function remove(int $professionalId, int $branchId, string $date): bool
    {
        self::day($date);

        return DB::transaction(function () use ($professionalId, $branchId, $date): bool {
            $n = $this->store->bookingsOutside($professionalId, $branchId, $date, null, null);
            if ($n > 0) {
                throw new RotaRefused('bookings_outside', ['n' => (string) $n]);
            }

            return $this->store->delete($professionalId, $branchId, $date);
        });
    }

    /**
     * এক সপ্তাহের শিফট আরেক সপ্তাহে (একই বার)। যা বসানো যায় না (ছুটি, অন্য শাখায় মেলা, আগে থেকে আছে) তা বাদ, গোনা হয়।
     *
     * @return array{copied: int, skipped: int}
     */
    public function copyWeek(int $branchId, CarbonImmutable $fromMonday, CarbonImmutable $toMonday, ?int $by): array
    {
        $fromMonday = $fromMonday->startOfWeek();
        $toMonday = $toMonday->startOfWeek();
        $shifts = $this->store->shiftsBetween($branchId, $fromMonday, $fromMonday->addDays(6));
        if ($shifts === []) {
            throw new RotaRefused('nothing_to_copy');
        }
        $already = [];
        foreach ($this->store->shiftsBetween($branchId, $toMonday, $toMonday->addDays(6)) as $t) {
            $already[$t['professional_id'].'|'.$t['date']] = true;
        }
        $copied = 0;
        $skipped = 0;
        $shift = (int) $fromMonday->diffInDays($toMonday, false);
        foreach ($shifts as $sh) {
            $date = CarbonImmutable::parse($sh['date'])->addDays($shift)->toDateString();
            if (isset($already[$sh['professional_id'].'|'.$date])) {
                $skipped++;

                continue;
            }
            try {
                $this->put($sh['professional_id'], $branchId, $date, $sh['start'], $sh['end'], $sh['breaks'], $by);
                $copied++;
            } catch (RotaRefused) {
                $skipped++;
            }
        }

        return ['copied' => $copied, 'skipped' => $skipped];
    }

    /**
     * সপ্তাহের ছক: কর্মী × দিন — শিফট, ছুটি, নইলে বন্ধ।
     *
     * @return array{days: list<string>, people: list<array{id: int, name: string, home_branch_id: ?int, cells: array<string, array{kind: string, start?: string, end?: string, breaks?: list<array{0: string, 1: string}>, minutes?: int}>, minutes: int}>}
     */
    public function week(int $branchId, CarbonImmutable $monday): array
    {
        $monday = $monday->startOfWeek();
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = $monday->addDays($i)->toDateString();
        }
        $byKey = [];
        foreach ($this->store->shiftsBetween($branchId, $monday, $monday->addDays(6)) as $sh) {
            $byKey[$sh['professional_id'].'|'.$sh['date']] = $sh;
        }
        $people = [];
        foreach ($this->store->people($branchId, $monday, $monday->addDays(6)) as $p) {
            $cells = [];
            $total = 0;
            foreach ($days as $d) {
                $sh = $byKey[$p['id'].'|'.$d] ?? null;
                if ($sh !== null) {
                    $m = self::minutes($sh['end']) - self::minutes($sh['start']);
                    foreach ($sh['breaks'] as $b) {
                        $m -= self::minutes($b[1]) - self::minutes($b[0]);
                    }
                    $total += $m;
                    $cells[$d] = ['kind' => 'shift', 'start' => $sh['start'], 'end' => $sh['end'], 'breaks' => $sh['breaks'], 'minutes' => $m];
                } elseif ($this->store->onLeave($p['id'], $d)) {
                    $cells[$d] = ['kind' => 'leave'];
                } else {
                    $elsewhere = array_filter($this->store->shiftsOn($p['id'], $d), fn (array $o): bool => $o['branch_id'] !== $branchId);
                    $cells[$d] = $elsewhere !== [] ? ['kind' => 'elsewhere'] : ['kind' => 'off'];
                }
            }
            $people[] = $p + ['cells' => $cells, 'minutes' => $total];
        }

        return ['days' => $days, 'people' => $people];
    }

    /** "H:i" → দিনের মিনিট; ভুল হলে bad_time */
    public static function minutes(string $hm): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:\d{2})?$/', trim($hm), $m) !== 1) {
            throw new RotaRefused('bad_time');
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    public static function hm(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private static function day(string $date): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || CarbonImmutable::createFromFormat('Y-m-d', $date)?->toDateString() !== $date) {
            throw new RotaRefused('bad_time');
        }
    }
}
