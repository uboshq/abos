<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Jobs;

use App\Modules\Beauty\Pms\RoomCharges;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * ⭐ রুমের চার্জ PMS-এ পাঠানো (পরিকল্পনার সারি 95; [[RoomCharges::send()]]) — না পৌঁছালে বাড়তে-থাকা বিরতিতে আবার,
 *   [[RoomCharges::MAX_ATTEMPTS]] পর্যন্ত; চাবি প্রতিবার একই, তাই PMS-এ একবারই বসে।
 */
class SendRoomCharge implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** ⓘ আবার চেষ্টা নিজের হাতে (release) — কাজটা নিজে ভাঙে না */
    public int $tries = RoomCharges::MAX_ATTEMPTS;

    private const BACKOFF = [60, 300, 900, 1800, 3600];

    public function __construct(public readonly int $companyId, public readonly int $chargeId) {}

    public function handle(RoomCharges $charges): void
    {
        $again = RoomCharges::inCompany($this->companyId, fn (): bool => $charges->send($this->chargeId));
        if ($again && $this->job !== null) {
            $this->release(self::BACKOFF[min($this->attempts() - 1, count(self::BACKOFF) - 1)]);
        }
    }
}
