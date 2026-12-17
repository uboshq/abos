<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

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
    public function __construct(private readonly RestaurantOrders $orders) {}

    /** @param array{guest_name: string, guest_phone: string, party_size: int, starts_at: string, minutes?: int|null, table_id?: int|null, note?: string|null} $data */
    public function book(array $data, User $by): TableBooking
    {
        return DB::transaction(function () use ($data, $by): TableBooking {
            $startsAt = Carbon::parse($data['starts_at']);
            $minutes = (int) ($data['minutes'] ?? 90);
            $tableId = $data['table_id'] ?? null;

            if ($tableId !== null) {
                $this->guardTable((int) $tableId, (int) $data['party_size'], $startsAt, $minutes, null);
            }

            return TableBooking::query()->create([
                'company_id' => CompanyContext::id(), 'branch_id' => (int) CompanyContext::branchId(), 'table_id' => $tableId,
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
            $this->guardTable($tableId, $booking->party_size, $booking->starts_at, $booking->minutes, $booking->id);
            $booking->forceFill(['table_id' => $tableId])->save();
        });
    }

    /** ⭐ অতিথি এলেন — তাঁর টেবিলে অর্ডার খোলে, বুকিং "বসা"। */
    public function seat(TableBooking $booking, User $by): RestOrder
    {
        $this->guardBooked($booking);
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
        $booking->forceFill(['status' => $status])->save();
    }

    private function guardBooked(TableBooking $booking): void
    {
        if ($booking->status !== TableBooking::BOOKED) {
            throw ValidationException::withMessages(['booking' => __('restaurant::bookings.not_booked')]);
        }
    }

    private function guardTable(int $tableId, int $party, Carbon $startsAt, int $minutes, ?int $exceptId): void
    {
        $table = DiningTable::query()->where('branch_id', CompanyContext::branchId())->lockForUpdate()->findOrFail($tableId);
        if (! $table->is_active || $table->seats < $party) {
            throw ValidationException::withMessages(['table_id' => __('restaurant::bookings.too_small', ['seats' => $table->seats])]);
        }

        $endsAt = $startsAt->copy()->addMinutes($minutes);
        $clash = TableBooking::query()->where('table_id', $tableId)->where('status', TableBooking::BOOKED)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->where('starts_at', '<', $endsAt)
            ->get()->first(fn (TableBooking $b) => $b->endsAt()->gt($startsAt));

        if ($clash !== null) {
            throw ValidationException::withMessages(['table_id' => __('restaurant::bookings.clash', ['time' => $clash->starts_at->format('H:i'), 'name' => $clash->guest_name])]);
        }
    }
}
