<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking;

use App\Core\Engines\Booking\Contracts\BookingStore;
use App\Core\Engines\Booking\Contracts\ServiceDone;
use App\Core\Engines\Booking\Contracts\SlotFreed;
use App\Core\Engines\Booking\Contracts\StartCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বুকিংয়ের অবস্থার একমাত্র দরজা — অন্য কেউ `state` ঘর লেখে না (নকশার অংশ ১.২)।
 *
 * অনুরোধ → নিশ্চিত → এসেছেন → সেবা চলছে → শেষ; পাশের পথ: বাতিল, আসেননি, সময় বদল, আংশিক।
 * ⓘ প্রতিটা বদল ইতিহাসে (কে, কখন, কেন); বাতিল/আসেননি/সময় বদলে ধরা ঘর ছাড়া পায়।
 */
final class BookingFlow
{
    public const REQUESTED = 'requested';
    public const CONFIRMED = 'confirmed';
    public const ARRIVED = 'arrived';
    public const IN_SERVICE = 'in_service';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';
    public const NO_SHOW = 'no_show';
    public const RESCHEDULED = 'rescheduled';
    public const PARTLY_DONE = 'partly_done';

    /** কোন অবস্থা থেকে কোথায় যাওয়া যায়। */
    public const MOVES = [
        self::REQUESTED => [self::CONFIRMED, self::CANCELLED, self::RESCHEDULED],
        self::CONFIRMED => [self::ARRIVED, self::CANCELLED, self::NO_SHOW, self::RESCHEDULED],
        self::ARRIVED => [self::IN_SERVICE, self::CANCELLED],
        self::IN_SERVICE => [self::COMPLETED, self::PARTLY_DONE],
        self::COMPLETED => [],
        self::PARTLY_DONE => [],
        self::CANCELLED => [],
        self::NO_SHOW => [],
        self::RESCHEDULED => [],
    ];

    /** যে অবস্থায় গেলে ঘর ছেড়ে দিতে হয়। */
    private const RELEASES = [self::CANCELLED, self::NO_SHOW, self::RESCHEDULED];

    public function __construct(private readonly BookingStore $store) {}

    public function move(int $bookingId, string $to, ?int $by = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($bookingId, $to, $by, $reason): void {
            $from = $this->store->lockedState($bookingId);

            if (! in_array($to, self::MOVES[$from] ?? [], true)) {
                throw ValidationException::withMessages(['state' => __('validation.in', ['attribute' => 'state'])]);
            }

            if (in_array($to, [self::CANCELLED, self::NO_SHOW], true) && blank($reason)) {
                throw ValidationException::withMessages(['reason' => __('validation.required', ['attribute' => 'reason'])]);
            }

            // ⛔ সেবা শুরুর আগে শেষ পাহারা (যেমন সম্মতি ফর্ম) — নিয়ম এক জায়গাতেই
            if ($to === self::IN_SERVICE && app()->bound(StartCheck::class)) {
                $blockers = app(StartCheck::class)->blockers($bookingId);
                if ($blockers !== []) {
                    throw ValidationException::withMessages(['state' => $blockers]);
                }
            }

            $this->store->writeState($bookingId, $from, $to, $by, $reason);

            if ($from === self::REQUESTED && $to === self::CONFIRMED) {
                $this->store->confirmHolds($bookingId);
            }

            if (in_array($to, self::RELEASES, true)) {
                $this->store->releaseHolds($bookingId);
            }

            // ⭐ সেবা শেষ — ব্যাকবারের মাল মজুদ থেকে (abos-64); জমা হওয়ার পরে, ভুলে সেবা/বিল থামে না
            if (in_array($to, [self::COMPLETED, self::PARTLY_DONE], true) && app()->bound(ServiceDone::class)) {
                DB::afterCommit(static function () use ($bookingId): void {
                    try {
                        app(ServiceDone::class)->done($bookingId);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            }

            // ⭐ ঘর খালি — অপেক্ষার তালিকা (abos-64); জমা হওয়ার পরেই, নইলে ফেরত-যাওয়া বাতিলের জন্য SMS চলে যেত
            if (in_array($to, [self::CANCELLED, self::NO_SHOW], true) && app()->bound(SlotFreed::class)) {
                DB::afterCommit(static function () use ($bookingId): void {
                    try {
                        app(SlotFreed::class)->freed($bookingId);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            }
        });
    }

    public function canMove(string $from, string $to): bool
    {
        return in_array($to, self::MOVES[$from] ?? [], true);
    }
}
