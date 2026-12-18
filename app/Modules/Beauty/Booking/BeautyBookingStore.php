<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Booking;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\Contracts\BookingStore;
use App\Core\Engines\Pricing\PricingEngine;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\AppointmentState;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceVariant;
use Carbon\CarbonImmutable;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\ServiceNeed;
use App\Modules\Beauty\Models\ServiceSkill;
use App\Modules\Beauty\Models\SlotHold;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির টেবিলে বুকিং ইঞ্জিনের দরজা ([[BookingStore]]) — ইঞ্জিন Core-এ, এখানে কেবল পড়া-লেখা।
 */
final class BeautyBookingStore implements BookingStore
{
    public function __construct(private readonly PricingEngine $pricing) {}

    public function shape(int $serviceId, ?int $variantId): array
    {
        $service = Service::query()->findOrFail($serviceId);
        $extra = $variantId !== null ? ServiceVariant::query()->where('service_id', $serviceId)->findOrFail($variantId) : null;

        $prep = (int) $service->prep_min;
        $cleanup = (int) $service->cleanup_min;
        $work = max(0, (int) $service->duration_min + (int) ($extra?->extra_min ?? 0));

        // ⓘ প্রস্তুতি আর পরিষ্কারে কর্মী ব্যস্ত; processing-এর "wait" টুকরোয় কর্মী ছাড়া, চেয়ার ধরা
        $segments = [[0, $prep, true]];
        $offset = $prep;
        $pieces = is_array($service->processing) ? $service->processing : (json_decode((string) $service->processing, true) ?: []);

        if ($pieces === []) {
            $pieces = [['kind' => 'work', 'min' => $work]];
        }

        foreach ($pieces as $piece) {
            $len = (int) ($piece['min'] ?? 0);
            $segments[] = [$offset, $len, ($piece['kind'] ?? 'work') !== 'wait'];
            $offset += $len;
        }

        $segments[] = [$offset, $cleanup, true];

        $needs = ServiceNeed::query()->where('service_id', $serviceId)->pluck('qty', 'resource_type_id')
            ->map(fn ($q): int => (int) $q)->all();

        return [
            'segments' => $segments,
            'total' => $offset + $cleanup,
            'needs' => $needs,
            'price' => $this->pricing->servicePrice($serviceId, $variantId),
        ];
    }

    public function candidates(int $branchId, int $serviceId, CarbonImmutable $day): array
    {
        $needs = ServiceSkill::query()->where('service_id', $serviceId)->pluck('min_level', 'skill_id')->all();

        $query = Professional::query()->where('active', true)
            ->where(fn ($q) => $q->where('home_branch_id', $branchId)
                ->orWhereExists(fn ($s) => $s->from('bw_professional_branches as pb')
                    ->whereColumn('pb.professional_id', 'bw_professionals.id')->where('pb.branch_id', $branchId)
                    ->where(fn ($w) => $w->whereNull('pb.from')->orWhere('pb.from', '<=', $day->toDateString()))
                    ->where(fn ($w) => $w->whereNull('pb.to')->orWhere('pb.to', '>=', $day->toDateString()))));

        foreach ($needs as $skillId => $level) {
            $query->whereExists(fn ($s) => $s->from('bw_professional_skills as ps')
                ->whereColumn('ps.professional_id', 'bw_professionals.id')
                ->where('ps.skill_id', $skillId)->where('ps.level', '>=', $level)
                ->where(fn ($w) => $w->whereNull('ps.certified_until')->orWhere('ps.certified_until', '>=', $day->toDateString())));
        }

        return $query->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function resources(int $branchId, int $resourceTypeId): array
    {
        return Resource::query()->where('branch_id', $branchId)->where('type_id', $resourceTypeId)->where('active', true)
            ->where(fn ($q) => $q->whereNull('out_of_service_until')->orWhere('out_of_service_until', '<', now()))
            ->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function takenCells(int $branchId, string $holder, array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = SlotHold::query()->where('holder', $holder)->whereIn('holder_id', $ids)
            ->where('slot_minute', '>=', $from->utc()->toDateTimeString())->where('slot_minute', '<', $to->utc()->toDateTimeString())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()->utc()))
            ->get(['holder_id', 'slot_minute']);

        $out = [];
        foreach ($rows as $row) {
            $cell = BookingEngine::cells(CarbonImmutable::parse($row->slot_minute, 'UTC'), CarbonImmutable::parse($row->slot_minute, 'UTC')->addMinute())[0];
            $out[$holder.':'.$row->holder_id][$cell] = true;
        }

        return $out;
    }

    public function findByIdempotencyKey(int $branchId, string $key): ?int
    {
        $id = Appointment::query()->where('branch_id', $branchId)->where('idempotency_key', $key)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function lockBranch(int $branchId): void
    {
        DB::table('branches')->where('company_id', CompanyContext::id())->where('id', $branchId)->lockForUpdate()->first(['id']);
    }

    public function persist(BookingRequest $request, array $lines, string $idempotencyKey): int
    {
        $appointment = Appointment::query()->create([
            'branch_id' => $request->branchId,
            'customer_id' => $request->customerId,
            'channel' => $request->channel,
            'state' => $request->holdUntil !== null ? 'requested' : 'confirmed',
            'starts_at' => $lines[0]->startsAt->utc(),
            'ends_at' => max(array_map(fn ($l) => $l->endsAt, $lines))->utc(),
            'idempotency_key' => $idempotencyKey,
            'notes' => $request->notes,
            'created_by' => $request->createdBy,
        ]);

        AppointmentState::query()->create([
            'appointment_id' => $appointment->id, 'from' => null, 'to' => $appointment->state,
            'by' => $request->createdBy, 'at' => now()->utc(), 'reason' => $request->channel,
        ]);

        $expires = $request->holdUntil?->utc()->toDateTimeString();
        $companyId = (int) $appointment->company_id;

        foreach ($lines as $line) {
            $row = AppointmentLine::query()->create([
                'appointment_id' => $appointment->id, 'service_id' => $line->serviceId, 'variant_id' => $line->variantId,
                'professional_id' => $line->professionalId, 'starts_at' => $line->startsAt->utc(), 'ends_at' => $line->endsAt->utc(),
                'price' => $line->price, 'any_pro' => $line->anyPro,
            ]);

            $holds = [];
            $stamp = now()->utc()->toDateTimeString();
            if ($line->professionalId !== null) {
                foreach ($line->proCells as $cell) {
                    $holds[] = $this->hold($companyId, $request->branchId, 'pro', $line->professionalId, $cell, (int) $row->id, $expires, $stamp);
                }
            }
            foreach ($line->resourceIds as $rid) {
                foreach ($line->resourceCells as $cell) {
                    $holds[] = $this->hold($companyId, $request->branchId, 'resource', $rid, $cell, (int) $row->id, $expires, $stamp);
                }
            }

            // ⛔ ঘরের unique সূচি এখানে ভাঙলে ইঞ্জিন SlotTaken ছোড়ে — দেয়ালের দ্বিতীয় স্তর
            foreach (array_chunk($holds, 500) as $chunk) {
                SlotHold::query()->insert($chunk);
            }
        }

        return (int) $appointment->id;
    }

    public function lockedState(int $bookingId): string
    {
        return (string) Appointment::query()->whereKey($bookingId)->lockForUpdate()->valueOrFail('state');
    }

    public function writeState(int $bookingId, string $from, string $to, ?int $by, ?string $reason): void
    {
        $appointment = Appointment::query()->findOrFail($bookingId);
        $appointment->update(['state' => $to]);

        AppointmentState::query()->create([
            'appointment_id' => $bookingId, 'from' => $from, 'to' => $to, 'by' => $by, 'at' => now()->utc(), 'reason' => $reason,
        ]);
    }

    public function releaseHolds(int $bookingId): void
    {
        SlotHold::query()->whereIn('appointment_line_id', AppointmentLine::query()->where('appointment_id', $bookingId)->select('id'))->delete();
    }

    public function confirmHolds(int $bookingId): void
    {
        SlotHold::query()->whereIn('appointment_line_id', AppointmentLine::query()->where('appointment_id', $bookingId)->select('id'))
            ->update(['expires_at' => null]);
    }

    /** @return array<string, mixed> */
    private function hold(int $companyId, int $branchId, string $holder, int $holderId, int $cell, int $lineId, ?string $expires, string $stamp): array
    {
        return [
            'company_id' => $companyId, 'branch_id' => $branchId, 'holder' => $holder, 'holder_id' => $holderId,
            'slot_minute' => BookingEngine::cellTime($cell)->toDateTimeString(), 'appointment_line_id' => $lineId,
            'expires_at' => $expires, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => $stamp, 'updated_at' => $stamp,
        ];
    }
}
