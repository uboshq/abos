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
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2028-02-02 12:00'));
        $this->store = new MemoryQueue([1, 2, 3]);
        $hours = new class implements WorkingTimeSource
        {
            public function branchOpen(int $branchId, CarbonImmutable $day): array
            {
                return [[$day->setTime(9, 0), $day->setTime(21, 0)]];
            }

            public function professionalWindows(int $professionalId, int $branchId, CarbonImmutable $day): array
            {
                // ⓘ ৩ নম্বর কর্মীর শিফট বিকেলে — দুপুরে পালায় আসেন না
                return $professionalId === 3 ? [[$day->setTime(15, 0), $day->setTime(21, 0)]] : [[$day->setTime(9, 0), $day->setTime(18, 0)]];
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
