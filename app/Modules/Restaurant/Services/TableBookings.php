<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\TableBooking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ টেবিল বুকিং — নেওয়া, টেবিল দেওয়া, বসানো (অর্ডার খোলে), না-আসা, বাতিল (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 * ⛔ এক টেবিলে একই সময়ে দুটো বুকিং নয়; অতিথি আসনের চেয়ে বেশি হলে ঐ টেবিল নয়।
 */
final class TableBookings
{
    use ReadsTheRowUnderLock;

    public function __construct(private readonly RestaurantOrders $orders) {}

    /** @param array{guest_name: string, guest_phone: string, party_size: int, starts_at: string, minutes?: int|null, table_id?: int|null, note?: string|null} $data */
    public function book(array $data, User $by): TableBooking
    {
        return DB::transaction(function () use ($data, $by): TableBooking {
            $startsAt = Carbon::parse($data['starts_at']);
            $minutes = (int) ($data['minutes'] ?? 90);
            $tableId = $data['table_id'] ?? null;

            if ($tableId !== null) {
                $this->guardTable(RestaurantBranch::required(), (int) $tableId, (int) $data['party_size'], $startsAt, $minutes, null);
            }

            return TableBooking::query()->create([
                'company_id' => CompanyContext::id(), 'branch_id' => RestaurantBranch::required(), 'table_id' => $tableId,
                'guest_name' => trim($data['guest_name']), 'guest_phone' => trim($data['guest_phone']), 'party_size' => (int) $data['party_size'],
                'starts_at' => $startsAt, 'minutes' => $minutes, 'status' => TableBooking::BOOKED,
                'note' => $data['note'] ?? null, 'created_by' => $by->id,
            ]);
        });
    }

    public function assign(TableBooking $booking, int $tableId): void
    {
        $this->guardBooked($booking);
        DB::transaction(function () use ($booking, $tableId): void {
            $this->guardTable((int) $booking->branch_id, $tableId, $booking->party_size, $booking->starts_at, $booking->minutes, $booking->id);
            $booking->forceFill(['table_id' => $tableId])->save();
        });
    }

    /** ⭐ অতিথি এলেন — তাঁর টেবিলে অর্ডার খোলে, বুকিং "বসা"। */
    public function seat(TableBooking $booking, User $by): RestOrder
    {
        $this->guardBooked($booking);
        // ⓘ বসানো মানে এই শাখায় অর্ডার খোলা — অন্য শাখার বুকিং এখান থেকে বসে না
        if ((int) $booking->branch_id !== RestaurantBranch::required()) {
            throw ValidationException::withMessages(['branch' => __('restaurant::orders.no_branch')]);
        }
        if ($booking->table_id === null) {
            throw ValidationException::withMessages(['table_id' => __('restaurant::orders.table_needed')]);
        }

        return DB::transaction(function () use ($booking, $by): RestOrder {
            $order = $this->orders->open(['kind' => RestOrder::DINE_IN, 'table_id' => $booking->table_id, 'covers' => $booking->party_size,
                'guest_name' => $booking->guest_name, 'guest_phone' => $booking->guest_phone, 'note' => $booking->note], $by);
            $booking->forceFill(['status' => TableBooking::SEATED, 'order_id' => $order->id])->save();

            return $order;
        });
    }

    public function close(TableBooking $booking, string $status): void
    {
        $this->guardBooked($booking);
        if (! in_array($status, [TableBooking::NO_SHOW, TableBooking::CANCELLED], true)) {
            throw ValidationException::withMessages(['status' => __('restaurant::bookings.not_booked')]);
        }
        // ⓘ abos-64 (fc20) — একই সময়ে বসানো (টেবিলে আসা) বুকিং "আসেনি" হয়ে না যায়: তালা দিয়ে তাজা অবস্থা আবার দেখা
        DB::transaction(function () use ($booking, $status): void {
            $this->lockFresh($booking);
            $this->guardBooked($booking);
            $booking->forceFill(['status' => $status])->save();
        });
    }

    private function guardBooked(TableBooking $booking): void
    {
        if ($booking->status !== TableBooking::BOOKED) {
            throw ValidationException::withMessages(['booking' => __('restaurant::bookings.not_booked')]);
        }
    }

    private function guardTable(int $branchId, int $tableId, int $party, Carbon $startsAt, int $minutes, ?int $exceptId): void
    {
        $table = DiningTable::acrossBranches()->where('branch_id', $branchId)->lockForUpdate()->findOrFail($tableId);
        if (! $table->is_active || $table->seats < $party) {
            throw ValidationException::withMessages(['table_id' => __('restaurant::bookings.too_small', ['seats' => $table->seats])]);
        }

        $endsAt = $startsAt->copy()->addMinutes($minutes);
        $clash = TableBooking::acrossBranches()->where('table_id', $tableId)->where('status', TableBooking::BOOKED)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->where('starts_at', '<', $endsAt)
            ->get()->first(fn (TableBooking $b) => $b->endsAt()->gt($startsAt));

        if ($clash !== null) {
            throw ValidationException::withMessages(['table_id' => __('restaurant::bookings.clash', ['time' => $clash->starts_at->format('H:i'), 'name' => $clash->guest_name])]);
        }
    }
}
