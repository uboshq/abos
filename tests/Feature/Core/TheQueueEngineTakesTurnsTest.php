<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Queue\Contracts\QueueStore;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Engines\Queue\QueueRefused;
use App\Core\Engines\Schedule\Contracts\WorkingTimeSource;
use App\Core\Engines\Schedule\ScheduleEngine;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * ⭐ লাইন ইঞ্জিন, মডিউল ছাড়া — মেমরির দোকান দিয়ে (ইঞ্জিন কোনো মডিউলের নাম জানে না, তাই এভাবেই চলে)।
 *
 * দাবি: ডাকার ক্রম VIP → বয়স্ক → সাধারণ; পালা = আজ সবচেয়ে কম সেবা-দেওয়া খালি কর্মী, যিনি চেয়ারে ব্যস্ত তিনি নন,
 * শিফটের বাইরের কর্মী নন; অপেক্ষার সময় কাজে-থাকা কর্মীর সংখ্যায় ভাগ; অবস্থার বাইরে কাজ = "না" (wrong_state)।
 */
final class TheQueueEngineTakesTurnsTest extends TestCase
{
    private MemoryQueue $store;

    private QueueEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2028-02-02 12:00', 'Asia/Dhaka'));
        $this->store = new MemoryQueue([1, 2, 3]);
        $hours = new class implements WorkingTimeSource
        {
            /*
             * ⓘ আসল উৎসের মতো শাখার নিজের সময়ে ([[BeautyWorkingTime]]: তারিখ শাখার অঞ্চলে, তারপর ঘণ্টা) — ScheduleEngine দিন দেয় UTC-তে,
             *   তাই সোজা setTime(9) মানে UTC-র ৯টা = ঢাকার বিকেল ৩টা; দুপুর ১২টায় কেউ কাজে থাকত না (Mac run rt21re, ২১ ডিসেম্বর ২০২৬)
             */
            private function local(CarbonImmutable $day, int $hour): CarbonImmutable
            {
                return CarbonImmutable::parse($day->toDateString(), 'Asia/Dhaka')->setTime($hour, 0);
            }

            public function branchOpen(int $branchId, CarbonImmutable $day): array
            {
                return [[$this->local($day, 9), $this->local($day, 21)]];
            }

            public function professionalWindows(int $professionalId, int $branchId, CarbonImmutable $day): array
            {
                // ⓘ ৩ নম্বর কর্মীর শিফট বিকেলে — দুপুরে পালায় আসেন না
                return $professionalId === 3 ? [[$this->local($day, 15), $this->local($day, 21)]] : [[$this->local($day, 9), $this->local($day, 18)]];
            }
        };
        $this->engine = new QueueEngine($this->store, new ScheduleEngine($hours));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_priority_order_turns_and_waiting_time(): void
    {
        $a = $this->engine->issue(7, ['name' => 'A']);
        $b = $this->engine->issue(7, ['name' => 'B', 'priority' => 'vip']);
        $c = $this->engine->issue(7, ['name' => 'C', 'priority' => 'elder']);
        $this->assertSame([$b, $c, $a], array_column($this->engine->waiting(7), 'id'));
        // ⓘ দুজন কাজে, কেউ চেয়ারে নেই: প্রথম দুজন ০ মিনিট, তৃতীয়জন এক গড়ের অর্ধেক (২০ ÷ ২)
        $this->assertSame([0, 0, 10], array_map(fn ($t) => $t['eta_min'], $this->engine->waiting(7)));

        $this->assertSame($b, $this->engine->callNext(7, 'Chair 1'));
        $this->engine->serve($b);
        $this->assertSame(1, $this->store->rows[$b]['professional_id'], 'পালার প্রথম জন');
        $this->engine->serve($c);
        $this->assertSame(2, $this->store->rows[$c]['professional_id'], 'প্রথমজন ব্যস্ত — পরের জন; ৩ নম্বর শিফটের বাইরে');
        $this->assertNull($this->engine->nextProfessional(7), 'সবাই ব্যস্ত');

        $this->engine->finish($b);
        $this->assertSame(1, $this->engine->nextProfessional(7));

        $this->expectException(QueueRefused::class);
        $this->engine->finish($a);
    }

    /**
     * ⭐ সারি 25 (পরিকল্পনা §11): পালা দক্ষতা দেখে, সামনের বুকিং দেখে, আর গ্রাহকের চাওয়া কাজ পালায় গোনে না।
     */
    public function test_the_turn_skips_the_unskilled_and_the_booked_and_does_not_count_a_request(): void
    {
        // ⓘ সেবা 50 (রং) কেবল 2 নম্বর পারেন
        $this->store->skills = [50 => [2]];
        $colour = $this->engine->issue(7, ['name' => 'রং', 'service_ids' => [50]]);
        $this->engine->serve($colour);
        $this->assertSame(2, $this->store->rows[$colour]['professional_id'], '1 নম্বর পালায় আগে, কিন্তু রং পারেন না');

        // ⓘ গ্রাহক 1 নম্বরকে চাইলেন — কাজ হয়, পালায় গোনা হয় না
        $asked = $this->engine->issue(7, ['name' => 'চাওয়া', 'professional_id' => 1]);
        $this->assertTrue($this->store->rows[$asked]['requested']);
        $this->engine->serve($asked);
        $this->engine->finish($asked);
        $this->engine->finish($colour);
        $board = collect($this->engine->turns(7))->keyBy('professional_id');
        $this->assertSame([0, 1], [$board[1]['turns'], $board[1]['requests']]);
        $this->assertSame([1, 0], [$board[2]['turns'], $board[2]['requests']]);
        $this->assertSame(1, $this->engine->nextProfessional(7), 'চাওয়া কাজটা গোনা হয়নি — 1 নম্বরের পালা এখনো 0');

        // ⓘ 1 নম্বরের বুকিং আসছে — পালা 2 নম্বরে
        $this->store->booked = [1];
        $this->assertSame(2, $this->engine->nextProfessional(7));
        $this->assertTrue(collect($this->engine->turns(7))->firstWhere('professional_id', 1)['booked_soon']);
    }

    public function test_the_desk_cannot_seat_a_walk_in_with_someone_unskilled(): void
    {
        $this->store->skills = [50 => [2]];
        $t = $this->engine->issue(7, ['service_ids' => [50]]);

        try {
            $this->engine->serve($t, null, 1);
            $this->fail('রং না-পারা কর্মী চেয়ারে বসলেন');
        } catch (QueueRefused $e) {
            $this->assertSame(['not_skilled', 'professional_id'], [$e->reason, $e->field]);
        }
        $this->assertSame(QueueEngine::WAITING, $this->store->rows[$t]['state']);

        // ⓘ সেবা না বললে কোনো বাধা নেই (আগের মতো)
        $free = $this->engine->issue(7, ['services' => ['কাট']]);
        $this->engine->serve($free, null, 1);
        $this->assertSame(1, $this->store->rows[$free]['professional_id']);
    }

    public function test_a_phone_from_the_door_gets_three_tokens_a_day(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->engine->issue(7, ['phone' => '01711-000000'], 'qr');
        }
        $this->engine->issue(7, ['phone' => '01711-000000'], 'desk');

        try {
            $this->engine->issue(7, ['phone' => '01711000000'], 'web');
            $this->fail('চতুর্থ টোকেন ফোন থেকে');
        } catch (QueueRefused $e) {
            $this->assertSame(['too_many', 'phone'], [$e->reason, $e->field]);
        }
    }
}

/** মেমরির দোকান — কেবল এই টেস্টের */
final class MemoryQueue implements QueueStore
{
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    /** @var array<int, list<int>> সেবা => যাঁরা পারেন (নেই = সবাই) */
    public array $skills = [];

    /** @var list<int> যাঁদের বুকিং আসছে */
    public array $booked = [];

    /** @param list<int> $pros */
    public function __construct(private readonly array $pros) {}

    public function lockedMaxNumber(int $branchId, CarbonImmutable $day): int
    {
        return (int) collect($this->rows)->where('branch_id', $branchId)->max('number');
    }

    public function create(array $row): int
    {
        $id = count($this->rows) + 1;
        $this->rows[$id] = [
            'id' => $id, 'professional_id' => null, 'station' => null, 'eta_min' => null, 'created_at' => CarbonImmutable::now(),
            'called_at' => null, 'serving_at' => null, 'done_at' => null, 'left_at' => null, 'sales_invoice_id' => null, ...$row,
        ];

        return $id;
    }

    public function lockedFind(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function update(int $id, array $changes): void
    {
        $this->rows[$id] = [...$this->rows[$id], ...$changes];
    }

    public function day(int $branchId, CarbonImmutable $day): array
    {
        return array_values(array_filter($this->rows, fn ($r) => $r['branch_id'] === $branchId));
    }

    public function countForPhone(int $branchId, CarbonImmutable $day, string $phone): int
    {
        return count(array_filter($this->rows, fn ($r) => $r['phone'] === $phone));
    }

    public function professionals(int $branchId): array
    {
        return $this->pros;
    }

    public function canServe(int $branchId, array $serviceIds, CarbonImmutable $at): ?array
    {
        if ($serviceIds === []) {
            return null;
        }
        $able = $this->pros;
        foreach ($serviceIds as $id) {
            $able = array_values(array_intersect($able, $this->skills[$id] ?? $this->pros));
        }

        return $able;
    }

    public function bookedNear(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->booked;
    }

    public function defaultServiceMinutes(): int
    {
        return 20;
    }

    public function defaultChairs(): int
    {
        return 1;
    }

    public function announceCalled(array $ticket): void {}

    public function droppedBills(int $branchId): array
    {
        return [];
    }

    public function noteDroppedBill(int $ticketId, string $bill): bool
    {
        return false;
    }
}
