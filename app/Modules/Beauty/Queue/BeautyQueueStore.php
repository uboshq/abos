<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Queue;

use App\Core\Engines\Queue\Contracts\QueueStore;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\QueueTicket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির লাইনের ডাটা — `bw_queue_tickets`, শিফটের কর্মী, SMS ([[QueueStore]]; module.php 'bindings')।
 * ⓘ হিসাব (ক্রম, পালা, অপেক্ষা) সব [[QueueEngine]]-এ; এখানে কেবল পড়া-লেখা।
 */
final class BeautyQueueStore implements QueueStore
{
    public function __construct(private readonly SettingsService $settings) {}

    public function lockedMaxNumber(int $branchId, CarbonImmutable $day): int
    {
        return (int) $this->base($branchId, $day)->lockForUpdate()->max('number');
    }

    public function create(array $row): int
    {
        $row['services'] = array_values(array_filter((array) ($row['services'] ?? []), fn ($s) => filled($s)));
        $row['name'] = filled($row['name'] ?? null) ? mb_substr(trim((string) $row['name']), 0, 80) : null;

        return (int) QueueTicket::query()->create([
            ...array_intersect_key($row, array_flip((new QueueTicket)->getFillable())),
            'company_id' => CompanyContext::id(),
            'created_by' => $row['created_by'] ?? auth()->id(),
        ])->id;
    }

    public function lockedFind(int $id): ?array
    {
        $t = QueueTicket::query()->withoutGlobalScope('user-branch')->lockForUpdate()->find($id);

        return $t === null ? null : self::row($t);
    }

    public function update(int $id, array $changes): void
    {
        $t = QueueTicket::query()->withoutGlobalScope('user-branch')->findOrFail($id);
        // ⓘ অপেক্ষার মিনিট কেবল আঁকার জন্য — অডিটে প্রতিটা বদল সারি হয়ে ভিড় না করে
        if (array_keys($changes) === ['eta_min']) {
            $t->forceFill($changes)->saveQuietly();

            return;
        }
        $t->forceFill($changes)->save();
    }

    public function day(int $branchId, CarbonImmutable $day): array
    {
        return $this->base($branchId, $day)->orderBy('number')->get()->map(fn (QueueTicket $t) => self::row($t))->all();
    }

    public function countForPhone(int $branchId, CarbonImmutable $day, string $phone): int
    {
        return $this->base($branchId, $day)->where('phone', $phone)->count();
    }

    public function professionals(int $branchId): array
    {
        return \App\Modules\Beauty\Models\Shift::query()->where('branch_id', $branchId)->whereDate('date', CarbonImmutable::today()->toDateString())
            ->distinct()->pluck('professional_id')->map(fn ($id) => (int) $id)->all();
    }

    public function defaultServiceMinutes(): int
    {
        return (int) $this->settings->get('beauty.queue_avg_min', 20);
    }

    public function defaultChairs(): int
    {
        return (int) $this->settings->get('beauty.queue_chairs', 1);
    }

    public function announceCalled(array $ticket): void
    {
        // ⛔ মালিকের নিয়ম: চালু না করলে কোনো স্বয়ংক্রিয় SMS নয় — সেটিং beauty.queue_sms, ডিফল্ট বন্ধ (Tab3-এর review, ১৯ ডিসেম্বর)
        if (! (bool) app(\App\Core\Services\SettingsService::class)->get('beauty.queue_sms', false) || ($ticket['phone'] ?? null) === null) {
            return;
        }
        app(SmsOutboxService::class)->queue((string) $ticket['phone'],
            __('beauty::foh.queue.sms_called', ['token' => QueueEngine::token((int) $ticket['number']), 'station' => (string) ($ticket['station'] ?? '')]),
            'beauty.queue', (int) $ticket['id']);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<QueueTicket> */
    private function base(int $branchId, CarbonImmutable $day)
    {
        return QueueTicket::query()->withoutGlobalScope('user-branch')->where('branch_id', $branchId)->whereDate('day', $day->toDateString());
    }

    /** @return array<string, mixed> */
    public static function row(QueueTicket $t): array
    {
        $at = fn ($v) => $v === null ? null : CarbonImmutable::instance($v);

        return [
            'id' => (int) $t->id, 'branch_id' => (int) $t->branch_id, 'number' => (int) $t->number, 'state' => (string) $t->state,
            'priority' => (string) $t->priority, 'phone' => $t->phone, 'station' => $t->station,
            'professional_id' => $t->professional_id === null ? null : (int) $t->professional_id,
            'sales_invoice_id' => $t->sales_invoice_id === null ? null : (int) $t->sales_invoice_id,
            'eta_min' => $t->eta_min, 'created_at' => $at($t->created_at), 'called_at' => $at($t->called_at),
            'serving_at' => $at($t->serving_at), 'done_at' => $at($t->done_at), 'left_at' => $at($t->left_at),
        ];
    }
}
