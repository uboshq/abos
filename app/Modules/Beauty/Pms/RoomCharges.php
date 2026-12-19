<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Pms;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Jobs\SendRoomCharge;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\PmsLink;
use App\Modules\Beauty\Models\RoomCharge;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ হোটেলের স্পা — বিল রুমে (পরিকল্পনার সারি 95; CO, 19 Dec 2026)।
 *
 * ⓘ টাকার পথ কর্পোরেট বাকির মতোই ([[\App\Modules\Beauty\Customers\CorporateAccounts]]): বিলের গ্রাহক হোটেল (শাখার সংযোগে বাছা গ্রাহক),
 *   তাই বিল নিশ্চিত হলে টাকা হোটেলের পাওনায় (receivable) — নগদ নয়; রুম আর অতিথির নাম বিলের বর্ণনায় আর এখানে।
 * ⓘ ক্রম: বিল বানানোর সময় যাচাই আর লেখা ([[prepare()]], [[record()]]: held) → বিল নিশ্চিত হলে ([[confirmed()]]) PMS-এ পাঠানো,
 *   সারিতে ([[SendRoomCharge]]) — না পৌঁছালে আবার চেষ্টা; চাবি একই, তাই PMS-এ দুবার বসে না → দিন-শেষে মেলানোর তালিকা।
 * ⛔ ধরে রাখা বিল ফেলে দিলে কিছুই PMS-এ যায়নি (held থাকে, তালিকায় ওঠে না)।
 */
final class RoomCharges
{
    /** এর পরে আর আপনা-আপনি নয় — তালিকা থেকে হাতে "আবার পাঠাও" */
    public const MAX_ATTEMPTS = 6;

    public function __construct(private readonly PmsDrivers $drivers) {}

    /** শাখার চালু সংযোগ — বন্ধ বা নেই হলে null (ডিফল্ট বন্ধ) */
    public function forBranch(int $branchId): ?PmsLink
    {
        return PmsLink::query()->where('branch_id', $branchId)->where('enabled', true)->first();
    }

    /**
     * রুমে পাঠানোর আগে — শাখায় চালু, হোটেলের গ্রাহক বাছা, আর রুম-অতিথি মেলে (যাচাই করা গেলে)।
     *
     * @return array{link: PmsLink, customer_id: int, room: string, guest: string}
     */
    public function prepare(int $branchId, string $room, string $guest): array
    {
        $room = trim($room);
        $guest = trim(preg_replace('/\s+/u', ' ', $guest) ?? '');
        $link = $this->forBranch($branchId);
        if ($link === null || $link->hotel_customer_id === null) {
            throw ValidationException::withMessages(['room_no' => __('beauty::pms.off_here')]);
        }
        if ($room === '' || mb_strlen($room) > 20 || $guest === '' || mb_strlen($guest) > 120) {
            throw ValidationException::withMessages(['room_no' => __('beauty::pms.room_and_guest')]);
        }
        if ($this->drivers->for($link)->verifyGuest($link, $room, $guest) === false) {
            throw ValidationException::withMessages(['room_no' => __('beauty::pms.not_in_room', ['room' => $room, 'guest' => $guest])]);
        }

        return ['link' => $link, 'customer_id' => (int) $link->hotel_customer_id, 'room' => $room, 'guest' => $guest];
    }

    public function record(PmsLink $link, SalesInvoice $invoice, string $room, string $guest, ?int $appointmentId): RoomCharge
    {
        return RoomCharge::query()->create([
            'branch_id' => $link->branch_id, 'pms_link_id' => $link->id, 'sales_invoice_id' => $invoice->id, 'appointment_id' => $appointmentId,
            'room_no' => $room, 'guest_name' => $guest, 'state' => RoomCharge::HELD, 'idem_key' => 'bwroom-'.$invoice->public_id,
            'created_by' => auth()->id(),
        ]);
    }

    /** বিল নিশ্চিত — দাম বসে, পাঠানোর সারিতে ওঠে ([[\App\Modules\Beauty\Listeners\SendTheRoomChargeWhenTheBillIsConfirmed]]) */
    public function confirmed(int $invoiceId): void
    {
        $charge = DB::transaction(function () use ($invoiceId): ?RoomCharge {
            $charge = RoomCharge::query()->where('sales_invoice_id', $invoiceId)->lockForUpdate()->first();
            $invoice = SalesInvoice::query()->find($invoiceId);
            if ($charge === null || $charge->state !== RoomCharge::HELD || $invoice === null || ! in_array($invoice->status, DocumentStatus::POSTED, true)) {
                return null;
            }
            $charge->forceFill(['amount' => (string) $invoice->total, 'state' => RoomCharge::RETRYING])->save();

            return $charge;
        });
        if ($charge !== null) {
            SendRoomCharge::dispatch((int) $charge->company_id, (int) $charge->id);
        }
    }

    /**
     * একটা চেষ্টা — সারির কাজ আর তালিকার "আবার পাঠাও" দুটোই এটাই ডাকে।
     *
     * @return bool আবার চেষ্টার দরকার আছে কিনা
     */
    public function send(int $chargeId): bool
    {
        return DB::transaction(function () use ($chargeId): bool {
            $charge = RoomCharge::query()->lockForUpdate()->find($chargeId);
            if ($charge === null || $charge->state !== RoomCharge::RETRYING) {
                return false;
            }
            $link = PmsLink::query()->find($charge->pms_link_id);
            if ($link === null) {
                $charge->forceFill(['state' => RoomCharge::FAILED, 'last_error' => __('beauty::pms.off_here')])->save();

                return false;
            }
            $attempts = (int) $charge->attempts + 1;
            try {
                $result = $this->drivers->for($link)->post($link, $this->payload($charge));
            } catch (\Throwable $e) {
                report($e);
                $result = PmsResult::retry(mb_substr($e->getMessage(), 0, 250));
            }

            $fill = ['attempts' => $attempts, 'sent_at' => now()];
            if ($result->status === PmsResult::RETRY && $attempts < self::MAX_ATTEMPTS) {
                $charge->forceFill([...$fill, 'last_error' => $result->message])->save();

                return true;
            }
            $charge->forceFill(match ($result->status) {
                PmsResult::ACCEPTED => [...$fill, 'state' => RoomCharge::ACCEPTED, 'pms_ref' => $result->ref, 'last_error' => null, 'settled_at' => now()],
                PmsResult::SENT => [...$fill, 'state' => RoomCharge::SENT, 'pms_ref' => $result->ref, 'last_error' => null],
                default => [...$fill, 'state' => RoomCharge::FAILED, 'last_error' => $result->message],
            })->save();

            return false;
        });
    }

    /** তালিকার "আবার পাঠাও" — ব্যর্থ বা আটকে থাকা চার্জ, একই চাবিতে */
    public function retry(RoomCharge $charge): void
    {
        $ok = DB::transaction(function () use ($charge): bool {
            $locked = RoomCharge::query()->lockForUpdate()->find($charge->id);
            if ($locked === null || ! in_array($locked->state, [RoomCharge::FAILED, RoomCharge::RETRYING], true)) {
                return false;
            }
            $locked->forceFill(['state' => RoomCharge::RETRYING, 'attempts' => 0])->save();

            return true;
        });
        if (! $ok) {
            throw ValidationException::withMessages(['charge' => __('beauty::pms.cannot_retry')]);
        }
        $this->send((int) $charge->id);
    }

    /** হোটেলের ডেস্ক ফোলিওতে বসিয়েছেন (হাতে মেলানো) — PMS-এর নম্বর সহ */
    public function markAccepted(RoomCharge $charge, ?string $ref, ?int $by): void
    {
        $this->settle($charge, [RoomCharge::SENT, RoomCharge::FAILED, RoomCharge::RETRYING],
            ['state' => RoomCharge::ACCEPTED, 'pms_ref' => filled($ref) ? mb_substr((string) $ref, 0, 80) : $charge->pms_ref, 'last_error' => null, 'settled_at' => now(), 'settled_by' => $by]);
    }

    /** হোটেল নেয়নি — কারণ লেখা থাকে; টাকা তখনো হোটেলের পাওনায়, ঠিক করা Sales-এর ফেরত/বাতিলের পথে */
    public function markFailed(RoomCharge $charge, string $reason, ?int $by): void
    {
        $this->settle($charge, [RoomCharge::SENT, RoomCharge::RETRYING],
            ['state' => RoomCharge::FAILED, 'last_error' => mb_substr($reason, 0, 255), 'settled_at' => now(), 'settled_by' => $by]);
    }

    /**
     * PMS-এর ফিরতি খবর (HMAC-চিহ্নসহ, [[\App\Modules\Beauty\Http\Controllers\Api\PmsCallbackController]]) — একই খবর দুবার এলে কিছু বদলায় না।
     *
     * @return bool চার্জটা চেনা গেল কিনা
     */
    public function heard(PmsLink $link, string $key, string $status, ?string $ref, ?string $message): bool
    {
        $charge = RoomCharge::query()->where('pms_link_id', $link->id)->where('idem_key', $key)->first();
        if ($charge === null) {
            return false;
        }
        if ($status === 'accepted' && $charge->state !== RoomCharge::ACCEPTED) {
            $this->markAccepted($charge, $ref, null);
        } elseif ($status === 'rejected' && in_array($charge->state, [RoomCharge::SENT, RoomCharge::RETRYING], true)) {
            $this->markFailed($charge, (string) ($message ?: __('beauty::pms.pms_rejected')), null);
        }

        return true;
    }

    /** শাখার নতুন সংযোগ — ফিরতি খবরের দরজার টোকেন একবারই বানানো */
    public function linkFor(int $branchId): PmsLink
    {
        return PmsLink::query()->firstOrCreate(['branch_id' => $branchId], [
            'enabled' => false, 'driver' => PmsLink::MANUAL, 'callback_token' => 'P'.Str::upper(Str::random(31)), 'created_by' => auth()->id(),
        ]);
    }

    /** @param  list<string>  $from */
    private function settle(RoomCharge $charge, array $from, array $fill): void
    {
        DB::transaction(function () use ($charge, $from, $fill): void {
            $locked = RoomCharge::query()->lockForUpdate()->find($charge->id);
            if ($locked === null || ! in_array($locked->state, $from, true)) {
                throw ValidationException::withMessages(['charge' => __('beauty::pms.cannot_change')]);
            }
            $locked->forceFill($fill)->save();
        });
    }

    private function payload(RoomCharge $charge): RoomChargePayload
    {
        $invoice = SalesInvoice::query()->find($charge->sales_invoice_id);
        $currency = (string) (BranchProfile::query()->where('branch_id', $charge->branch_id)->value('currency') ?: 'BDT');
        $outlet = (string) \App\Models\Branch::query()->whereKey($charge->branch_id)->value('code');

        return new RoomChargePayload((string) $charge->idem_key, (string) $charge->room_no, (string) $charge->guest_name,
            (string) $charge->amount, $currency, (string) $invoice?->document_no, $outlet !== '' ? $outlet : (string) $charge->branch_id);
    }

    /** ⓘ এই কোম্পানির — সারির কাজ কোম্পানির প্রসঙ্গ বসিয়ে ডাকে */
    public static function inCompany(int $companyId, callable $fn): mixed
    {
        return CompanyContext::forCompany($companyId, $fn);
    }
}
