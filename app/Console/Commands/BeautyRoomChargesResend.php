<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Beauty\Jobs\SendRoomCharge;
use App\Modules\Beauty\Models\RoomCharge;
use Illuminate\Console\Command;

/**
 * ⭐ হোটেলের স্পা (পরিকল্পনার সারি 95) — PMS-এ এখনো না-পৌঁছানো রুমের চার্জ আবার সারিতে, প্রতি 10 মিনিটে।
 * ⓘ সারির নিজের আবার-চেষ্টা থাকে ([[SendRoomCharge]]); এটা জাল — সারি সিঙ্ক্রোনাস বা কাজ হারালে চার্জ আটকে থাকে না।
 *   চাবি একই, তাই দুটো একসাথে চললেও PMS-এ একবারই বসে; চেষ্টা শেষ হলে চার্জ "ব্যর্থ", তখন আর নয়।
 */
final class BeautyRoomChargesResend extends Command
{
    protected $signature = 'beauty:room-charges-resend';

    protected $description = 'Beauty spa: queue again each room charge the hotel PMS has not taken yet';

    public function handle(): int
    {
        $queued = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$queued, $companyId): void {
                RoomCharge::query()->where('state', RoomCharge::RETRYING)
                    ->where(fn ($q) => $q->whereNull('sent_at')->orWhere('sent_at', '<', now()->subMinutes(10)))
                    ->orderBy('id')->limit(200)->pluck('id')
                    ->each(function ($id) use (&$queued, $companyId): void {
                        SendRoomCharge::dispatch((int) $companyId, (int) $id);
                        $queued++;
                    });
            });
        }
        $this->info("room charges queued: {$queued}");

        return self::SUCCESS;
    }
}
