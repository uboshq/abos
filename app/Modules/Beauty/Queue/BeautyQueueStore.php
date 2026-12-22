<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Queue;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Queue\Contracts\QueueStore;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Modules\Beauty\Booking\BeautyBookingStore;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির লাইনের ডাটা — `bw_queue_tickets`, শিফটের কর্মী, SMS ([[QueueStore]]; module.php 'bindings')।
 * ⓘ হিসাব (ক্রম, পালা, অপেক্ষা) সব [[QueueEngine]]-এ; এখানে কেবল পড়া-লেখা।
 */
final class BeautyQueueStore implements QueueStore
{
    /** ⓘ অডিটের কাজের নাম — governance::action.bill_dropped */
    private const BILL_DROPPED = 'bill_dropped';

    /** ⓘ যে বুকিং এখনো চেয়ার ধরে আছে বা ধরবে — বাতিল, না-আসা আর শেষ বাদ */
    private const BOOKED = [BookingFlow::REQUESTED, BookingFlow::CONFIRMED, BookingFlow::ARRIVED, BookingFlow::IN_SERVICE];

    public function __construct(private readonly SettingsService $settings, private readonly BeautyBookingStore $booking) {}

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

    /** ⓘ বুকিংয়ের একই দক্ষতা-নিয়ম ([[BeautyBookingStore::candidates()]]) — প্রতিটা সেবার দক্ষদের মিল */
    public function canServe(int $branchId, array $serviceIds, CarbonImmutable $at): ?array
    {
        if ($serviceIds === []) {
            return null;
        }
        $able = null;
        foreach ($serviceIds as $serviceId) {
            $who = $this->booking->candidates($branchId, (int) $serviceId, $at);
            $able = $able === null ? $who : array_values(array_intersect($able, $who));
        }

        // ⓘ উপরে খালি তালিকা ফেরত গেছে, তাই লুপ অন্তত একবার চলে — $able এখানে কখনো null নয় (PHPStan L1)
        return array_map('intval', $able);
    }

    public function bookedNear(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return AppointmentLine::query()->whereNotNull('professional_id')
            // ⛔ বুকিংয়ের সময় UTC দেয়ালঘড়িতে রাখা — অ্যাপের ঘড়ি (Asia/Dhaka) সরাসরি দিলে 6 ঘণ্টা সরে যায়
            ->where('starts_at', '<', $to->utc()->toDateTimeString())->where('ends_at', '>', $from->utc()->toDateTimeString())
            ->whereExists(fn ($q) => $q->from('bw_appointments as a')->whereColumn('a.id', 'bw_appointment_lines.appointment_id')
                ->where('a.branch_id', $branchId)->whereIn('a.state', self::BOOKED))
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

    /**
     * ⓘ গত 30 দিনের শেষ-হওয়া টোকেন যার বিল বাতিল বা মোছা — ইতিহাসে আগে লেখা থাকলে বাদ ([[noteDroppedBill()]])।
     */
    public function droppedBills(int $branchId): array
    {
        $tickets = QueueTicket::query()->withoutGlobalScope('user-branch')->where('branch_id', $branchId)->where('state', QueueTicket::DONE)
            ->whereNotNull('sales_invoice_id')->whereDate('day', '>=', CarbonImmutable::today()->subDays(30)->toDateString())
            ->whereNotExists(fn ($q) => $q->from('audit_trails')->whereColumn('audit_trails.auditable_id', 'bw_queue_tickets.id')
                ->where('audit_trails.auditable_type', QueueTicket::class)->where('audit_trails.action', self::BILL_DROPPED))
            ->pluck('sales_invoice_id', 'id');
        if ($tickets->isEmpty()) {
            return [];
        }
        $dead = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereKey($tickets->values()->unique()->all())
            ->where(fn ($q) => $q->whereNotNull('deleted_at')->orWhere('status', DocumentStatus::CANCELLED))
            ->pluck('document_no', 'id');
        $out = [];
        foreach ($tickets as $id => $invoiceId) {
            if ($dead->has($invoiceId)) {
                $out[] = ['id' => (int) $id, 'bill' => (string) $dead[$invoiceId]];
            }
        }

        return $out;
    }

    public function noteDroppedBill(int $ticketId, string $bill): bool
    {
        return DB::transaction(function () use ($ticketId, $bill): bool {
            $t = QueueTicket::query()->withoutGlobalScope('user-branch')->lockForUpdate()->find($ticketId);
            // ⛔ একবারই — দুই পর্দা একসাথে খুললেও তালার পরে আবার দেখা
            if ($t === null || AuditTrail::query()->forRecord(QueueTicket::class, $ticketId)->where('action', self::BILL_DROPPED)->exists()) {
                return false;
            }
            $t->auditAction('bill_dropped', __('beauty::foh.queue.bill_dropped', ['bill' => $bill]));

            return true;
        });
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
            'eta_min' => $t->eta_min, 'service_ids' => array_map('intval', (array) $t->service_ids), 'requested' => (bool) $t->requested,
            'created_at' => $at($t->created_at), 'called_at' => $at($t->called_at),
            'serving_at' => $at($t->serving_at), 'done_at' => $at($t->done_at), 'left_at' => $at($t->left_at),
        ];
    }
}
