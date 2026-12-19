<?php

declare(strict_types=1);

namespace App\Modules\Beauty\VisitRecord;

use App\Core\Engines\VisitRecord\Contracts\VisitRecordStore;
use App\Core\Engines\VisitRecord\VisitRecordEngine;
use App\Models\Attachment;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — সেবার পরের নোট আর ছবির ডাটা-দরজা ([[VisitRecordEngine]]): নোট bw_appointment_lines-এ, ছবির সম্মতি
 *   [[CustomerProfiles::may()]] ("photo", সবচেয়ে নতুন কথা)।
 */
final class BeautyVisitRecordStore implements VisitRecordStore
{
    public const MODULE = 'beauty';

    public function line(int $lineId): ?array
    {
        $line = AppointmentLine::query()->find($lineId, ['id', 'appointment_id']);
        $booking = $line === null ? null : Appointment::query()->find($line->appointment_id, ['id', 'state', 'customer_id']);
        if ($booking === null) {
            return null;
        }

        return ['id' => (int) $line->id, 'state' => (string) $booking->state, 'customer_id' => $booking->customer_id !== null ? (int) $booking->customer_id : null];
    }

    public function photoAllowed(int $customerId): bool
    {
        $profiles = app(CustomerProfiles::class);

        return $profiles->may($profiles->current($customerId), 'photo');
    }

    public function writeNote(int $lineId, ?string $note, ?int $by): void
    {
        DB::transaction(function () use ($lineId, $note, $by): void {
            $line = AppointmentLine::query()->lockForUpdate()->findOrFail($lineId);
            $line->forceFill(['after_note' => $note, 'after_note_by' => $by, 'after_note_at' => now()])->save();
        });
    }

    public function photoCount(int $lineId, string $side): int
    {
        return self::photos([$lineId])->where('source_entity', VisitRecordEngine::entity($side))->count();
    }

    public function module(): string
    {
        return self::MODULE;
    }

    /**
     * পাতার জন্য — প্রতিটা লাইনের নোট, ছবি (আগে/পরে) আর ছবি নেওয়া চলে কি না।
     *
     * @param  list<int>  $lineIds
     * @return array<int, array{public_id: string, note: ?string, photos: list<array{id: string, side: string}>, photo_ok: bool}>
     */
    public static function forLines(array $lineIds, ?int $customerId): array
    {
        $photoOk = $customerId !== null && (new self)->photoAllowed($customerId);
        // ⛔ সম্মতি তুলে নিলে পুরনো ছবিও আর দেখানো নয় (Tab3-এর review, ১৯ ডিসেম্বর)
        $photos = $photoOk ? self::photos($lineIds)->orderBy('id')->get(['id', 'public_id', 'source_entity', 'source_entity_id'])->groupBy('source_entity_id') : collect();
        $out = [];
        foreach (AppointmentLine::query()->whereKey($lineIds)->get(['id', 'public_id', 'after_note']) as $l) {
            $out[(int) $l->id] = [
                'public_id' => (string) $l->public_id,
                'note' => $l->after_note,
                'photos' => collect($photos->get($l->id, []))->map(fn (Attachment $a) => ['id' => (string) $a->public_id, 'side' => substr((string) $a->source_entity, 5)])->values()->all(),
                'photo_ok' => $photoOk,
            ];
        }

        return $out;
    }

    /** @param  list<int>|\Illuminate\Support\Collection<int, int>  $lineIds */
    public static function photos(iterable $lineIds): \Illuminate\Database\Eloquent\Builder
    {
        return Attachment::query()->where('source_module', self::MODULE)
            ->whereIn('source_entity', array_map(fn (string $s) => VisitRecordEngine::entity($s), VisitRecordEngine::SIDES))
            ->whereIn('source_entity_id', collect($lineIds)->all());
    }
}
