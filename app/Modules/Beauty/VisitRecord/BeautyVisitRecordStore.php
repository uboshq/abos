<?php

declare(strict_types=1);

namespace App\Modules\Beauty\VisitRecord;

use App\Core\Engines\VisitRecord\Contracts\VisitRecordStore;
use App\Core\Engines\VisitRecord\VisitRecordEngine;
use App\Models\Attachment;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\FaceChartPoint;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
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

    /** ⓘ দুই চাবি: কোম্পানির ক্লিনিক্যাল সুইচ (beauty.clinical, ডিফল্ট বন্ধ — প্রতিটা সেলুন ক্লিনিক নয়, §12) আর সেবার ক্লিনিক্যাল দাগ */
    public function clinical(int $lineId): bool
    {
        if (! (bool) app(\App\Core\Services\SettingsService::class)->get('beauty.clinical', false)) {
            return false;
        }
        $serviceId = AppointmentLine::query()->whereKey($lineId)->value('service_id');

        return $serviceId !== null && (bool) Service::query()->whereKey($serviceId)->value('clinical');
    }

    public function treatmentConsent(int $lineId): bool
    {
        $bookingId = AppointmentLine::query()->whereKey($lineId)->value('appointment_id');

        return $bookingId !== null && Consent::query()->withoutGlobalScope('user-branch')->where('appointment_id', $bookingId)->whereNotNull('signed_at')->exists();
    }

    public function batchOf(int $batchId, int $productId): bool
    {
        return Batch::query()->whereKey($batchId)->where('product_id', $productId)->exists();
    }

    public function writeChart(int $lineId, array $points, ?int $by): void
    {
        DB::transaction(function () use ($lineId, $points, $by): void {
            AppointmentLine::query()->lockForUpdate()->findOrFail($lineId);
            // ⓘ একটা একটা করে মোছা — প্রতিটা মোছা অডিটে থাকে
            foreach (FaceChartPoint::query()->where('appointment_line_id', $lineId)->get() as $old) {
                $old->delete();
            }
            foreach ($points as $p) {
                FaceChartPoint::query()->create([...$p, 'appointment_line_id' => $lineId, 'created_by' => $by]);
            }
        });
    }

    /**
     * পাতার জন্য মুখের চার্ট — ক্লিনিক্যাল না হলে null। ⛔ জায়গাগুলো কেবল যিনি দেখতে পারেন ($allowed) তাঁর জন্য।
     *
     * @return array{consent: bool, allowed: bool, points: list<array<string, mixed>>, products: array<int, string>, batches: array<int, string>}|null
     */
    public static function chartFor(int $lineId, bool $allowed): ?array
    {
        $self = new self;
        if (! $self->clinical($lineId)) {
            return null;
        }
        $serviceId = (int) AppointmentLine::query()->whereKey($lineId)->value('service_id');
        $productIds = ServiceRecipe::query()->where('service_id', $serviceId)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $points = $allowed ? FaceChartPoint::query()->where('appointment_line_id', $lineId)->orderBy('id')->get()
            ->map(fn (FaceChartPoint $p) => ['zone' => $p->zone, 'product_id' => $p->product_id, 'batch_id' => $p->batch_id,
                'amount' => $p->amount === null ? null : rtrim(rtrim((string) $p->amount, '0'), '.'), 'unit' => $p->unit, 'note' => $p->note])->all() : [];
        $productIds = array_values(array_unique([...$productIds, ...array_filter(array_column($points, 'product_id'))]));

        return [
            'consent' => $self->treatmentConsent($lineId),
            'allowed' => $allowed,
            'points' => $points,
            'products' => Product::query()->whereKey($productIds)->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn'])
                ->mapWithKeys(fn (Product $p) => [(int) $p->id => $p->code.' - '.$p->name()])->all(),
            'batches' => Batch::query()->whereIn('product_id', $productIds)->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', now()->toDateString())
                ->orWhereIn('id', array_filter(array_column($points, 'batch_id'))))->orderBy('batch_no')->get(['id', 'batch_no', 'expiry_date'])
                ->mapWithKeys(fn (Batch $b) => [(int) $b->id => $b->batch_no.($b->expiry_date ? ' · '.$b->expiry_date->toDateString() : '')])->all(),
        ];
    }

    /**
     * পাতার জন্য — প্রতিটা লাইনের নোট, ছবি (আগে/পরে) আর ছবি নেওয়া চলে কি না।
     *
     * @param  list<int>  $lineIds
     * @return array<int, array{public_id: string, note: ?string, photos: list<array{id: string, side: string}>, photo_ok: bool, chart: array<string, mixed>|null}>
     */
    public static function forLines(array $lineIds, ?int $customerId, bool $chartAllowed = false): array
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
                'chart' => self::chartFor((int) $l->id, $chartAllowed),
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
