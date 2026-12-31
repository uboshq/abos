<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * When an online payment that never got its final answer is asked about again (31 Dec 2026).
 *
 * The buyer paid but closed the browser, or our server lost the gateway's answer: nobody comes back to tell us, so the
 * gateway's own server is asked - five times, further and further apart, then never again. The row keeps how many times
 * (`rechecks`); [[claim()]] takes a step in one statement, so two runs together never ask twice.
 */
final class PaymentRecheckSteps
{
    /** @var list<int> minutes after the payment was started */
    public const MINUTES = [10, 30, 120, 720, 2880];

    /** older than this is never asked (the gateways keep a payment page open far shorter) */
    public const MAX_DAYS = 7;

    /** the text a payment row carries while the gateway's answer is awaited */
    public const WAITING = 'waiting: ';

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public static function due(Builder $query): Builder
    {
        return $query->where('created_at', '>', now()->subDays(self::MAX_DAYS))
            ->where(function (Builder $q): void {
                foreach (self::MINUTES as $done => $minutes) {
                    $q->orWhere(fn (Builder $w) => $w->where('rechecks', $done)->where('created_at', '<=', now()->subMinutes($minutes)));
                }
            });
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $row  the one row, by its key
     */
    public static function claim(Builder $row, int $done): bool
    {
        return $row->where('rechecks', $done)->update(['rechecks' => $done + 1, 'rechecked_at' => now()]) === 1;
    }

    public static function isLast(int $done): bool
    {
        return $done >= count(self::MINUTES) - 1;
    }
}
