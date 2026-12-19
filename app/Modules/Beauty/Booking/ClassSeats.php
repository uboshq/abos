<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Booking;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\Contracts\BookingStore;
use App\Core\Engines\Booking\PlacedLine;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ক্লাস বুকিং (পরিকল্পনা §13 সারি ১০) — যোগব্যায়াম/ওয়েলনেস ক্লাস, আসন সীমিত।
 *
 * ⓘ ক্লাস বসানো = বুকিং ইঞ্জিনে একটা ঘর-বুকিং (কর্মী আর রুম ধরে, দ্বৈত বুকিংয়ের দেয়াল একই)।
 * ⓘ আসন = অতিথির নিজের বুকিং, একই সময়ে, কর্মী = প্রশিক্ষক, কিন্তু কোনো ঘর ধরে না (ঘর ধরা আছে ক্লাসের নামে) —
 *   তাই বিল, মনে করানো, প্যাকেজ বা ক্লাস-ক্রেডিট আর সদস্যের সুবিধা আগের পথেই চলে।
 * ⛔ আসনের সীমা: ক্লাসের সারি তালা দিয়ে গোনা (বাতিল বাদে) — দুই রিসেপশন একসাথে শেষ আসন দিলে একজনই পান।
 * ⛔ একই অতিথি একই ক্লাসে দুবার নয়; একই ফর্ম দুবার = একই আসন।
 */
final class ClassSeats
{
    public function __construct(
        private readonly BookingEngine $engine,
        private readonly BookingStore $store,
        private readonly BookingFlow $flow,
    ) {}

    /** ক্লাস বসানো — কর্মী/রুম না পেলে ইঞ্জিনের SlotTaken। */
    public function schedule(int $companyId, int $branchId, int $serviceId, ?int $professionalId, CarbonImmutable $startsAt, int $seats, ?int $by, string $key): ClassSession
    {
        return DB::transaction(function () use ($companyId, $branchId, $serviceId, $professionalId, $startsAt, $seats, $by, $key): ClassSession {
            $hostId = $this->engine->book(new BookingRequest(
                companyId: $companyId, branchId: $branchId, customerId: null, channel: 'class', startsAt: $startsAt,
                lines: [['service_id' => $serviceId, 'professional_id' => $professionalId]], createdBy: $by,
                notes: __('beauty::desk.class.host_note'),
            ), 'class:'.$key);

            $existing = ClassSession::query()->where('appointment_id', $hostId)->first();
            if ($existing !== null) {
                return $existing;
            }

            $line = AppointmentLine::query()->where('appointment_id', $hostId)->orderBy('id')->firstOrFail();
            $host = Appointment::query()->findOrFail($hostId);

            return ClassSession::query()->create([
                'branch_id' => $branchId, 'service_id' => $serviceId, 'professional_id' => $line->professional_id,
                'appointment_id' => $hostId, 'starts_at' => $host->getRawOriginal('starts_at'), 'ends_at' => $host->getRawOriginal('ends_at'),
                'seats' => $seats, 'price' => $line->price, 'created_by' => $by,
            ]);
        });
    }

    /** আসনে বসা অতিথি (বাতিল বাদে)। */
    public function taken(ClassSession $class): int
    {
        return Appointment::query()->where('class_session_id', $class->id)->where('state', '!=', BookingFlow::CANCELLED)->count();
    }

    /** আসন দেওয়া — অতিথির নিজের বুকিং; ভরা থাকলে বা একই অতিথি আগেই থাকলে ফেরায়। */
    public function seat(ClassSession $class, int $customerId, ?int $by, string $key, ?CarbonImmutable $holdUntil = null): int
    {
        // ⓘ $holdUntil (Tab2, online seat with a deposit owed): the seat stays "requested" till the deposit is paid, like a web time
        return DB::transaction(function () use ($class, $customerId, $by, $key, $holdUntil): int {
            $locked = ClassSession::query()->whereKey($class->id)->lockForUpdate()->firstOrFail();

            $earlier = $this->store->findByIdempotencyKey((int) $locked->branch_id, 'class-seat:'.hash('sha256', $key));
            if ($earlier !== null) {
                return $earlier;
            }

            if ($locked->state !== ClassSession::OPEN) {
                throw ValidationException::withMessages(['phone' => __('beauty::desk.class.closed')]);
            }
            if (Appointment::query()->where('class_session_id', $locked->id)->where('customer_id', $customerId)->where('state', '!=', BookingFlow::CANCELLED)->exists()) {
                throw ValidationException::withMessages(['phone' => __('beauty::desk.class.already')]);
            }
            if ($this->taken($locked) >= (int) $locked->seats) {
                throw ValidationException::withMessages(['phone' => __('beauty::desk.class.full')]);
            }

            $starts = CarbonImmutable::parse((string) $locked->getRawOriginal('starts_at'), 'UTC');
            $ends = CarbonImmutable::parse((string) $locked->getRawOriginal('ends_at'), 'UTC');
            $request = new BookingRequest(
                companyId: (int) $locked->company_id, branchId: (int) $locked->branch_id, customerId: $customerId, channel: 'class',
                startsAt: $starts, lines: [['service_id' => (int) $locked->service_id, 'professional_id' => $locked->professional_id]], createdBy: $by,
                holdUntil: $holdUntil,
            );
            // ⓘ ঘর ধরে না — কর্মী আর রুম ক্লাসের ঘর-বুকিংয়ে ধরা
            $line = new PlacedLine(
                serviceId: (int) $locked->service_id, variantId: null, professionalId: $locked->professional_id !== null ? (int) $locked->professional_id : null,
                anyPro: false, resourceIds: [], startsAt: $starts, endsAt: $ends, price: (string) $locked->price, proCells: [], resourceCells: [],
            );

            $id = $this->store->persist($request, [$line], 'class-seat:'.hash('sha256', $key));
            Appointment::query()->whereKey($id)->update(['class_session_id' => $locked->id]);

            return $id;
        });
    }

    /** পুরো ক্লাস বাতিল — প্রতিটা আসন আর ঘর-বুকিং একই কারণে বাতিল, এক লেনদেনে (কর্মী আর রুম ছাড়া পায়)। */
    public function cancel(ClassSession $class, ?int $by, string $reason): void
    {
        DB::transaction(function () use ($class, $by, $reason): void {
            $locked = ClassSession::query()->whereKey($class->id)->lockForUpdate()->firstOrFail();
            if ($locked->state !== ClassSession::OPEN) {
                return;
            }
            $seats = Appointment::query()->where('class_session_id', $locked->id)
                ->whereNotIn('state', [BookingFlow::CANCELLED, BookingFlow::COMPLETED, BookingFlow::NO_SHOW])->pluck('id');
            foreach ($seats as $id) {
                $this->flow->move((int) $id, BookingFlow::CANCELLED, $by, $reason);
            }
            $this->flow->move((int) $locked->appointment_id, BookingFlow::CANCELLED, $by, $reason);
            $locked->forceFill(['state' => ClassSession::CANCELLED])->save();
        });
    }

    /** আসন ছাড়া — অতিথির বুকিং বাতিল (কারণসহ); আসনটা আবার খালি। */
    public function release(Appointment $seat, ?int $by, string $reason): void
    {
        $this->flow->move((int) $seat->id, BookingFlow::CANCELLED, $by, $reason);
    }
}
