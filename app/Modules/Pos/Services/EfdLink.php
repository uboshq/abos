<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Contracts\ReceiptFiscalMark;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Pos\Models\EfdDevice;
use App\Modules\Pos\Models\EfdSend;
use App\Modules\Pos\Support\EfdDrivers;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ EFD/SDC (NBR) সংযোগ — কাউন্টারের প্রতিটা বিল যন্ত্রে, তার লগ, আর রসিদে যন্ত্রের নম্বর/QR (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কোন যন্ত্র: বিল যিনি কাটলেন তাঁর খোলা শিফটের কাউন্টারের যন্ত্র, না থাকলে শাখার (till ফাঁকা) যন্ত্র; কোনোটা না থাকলে লগ নেই।
 * ⓘ আসল NBR API নেই — `manual` driver বিলকে "অপেক্ষায়" রাখে, যন্ত্রের ছাপা নম্বর লগে হাতে বসে ([[recordManual()]])।
 * ⛔ যন্ত্র ফেললেও বিক্রি আটকায় না — "ব্যর্থ" লেখা থাকে, ১০ মিনিট পরপর আবার চেষ্টা ([[EfdRetry]])।
 */
final class EfdLink implements ReceiptFiscalMark
{
    public function __construct(private readonly EfdDrivers $drivers) {}

    public function deviceFor(SalesInvoice $invoice): ?EfdDevice
    {
        if ($invoice->branch_id === null) {
            return null;
        }

        $tillId = $invoice->created_by === null ? null : CounterShift::query()->open()
            ->where('user_id', $invoice->created_by)->where('branch_id', $invoice->branch_id)
            ->latest('id')->value('cash_till_id');

        $devices = EfdDevice::query()->where('branch_id', $invoice->branch_id)->where('is_active', true)->get();

        return ($tillId !== null ? $devices->firstWhere('cash_till_id', (int) $tillId) : null)
            ?? $devices->whereNull('cash_till_id')->sortBy('id')->first();
    }

    /** ⓘ কেবল কাউন্টারের বিল (idempotency_key ভরা) — অফিসের চালানের বিল যন্ত্রে যায় না। */
    public function queue(SalesInvoice $invoice): ?EfdSend
    {
        if ($invoice->idempotency_key === null) {
            return null;
        }

        $device = $this->deviceFor($invoice);
        if ($device === null) {
            return null;
        }

        $send = EfdSend::query()->firstOrCreate(
            ['sales_invoice_id' => $invoice->id],
            ['company_id' => $invoice->company_id, 'branch_id' => $invoice->branch_id, 'device_id' => $device->id, 'status' => EfdSend::PENDING],
        );

        return $this->attempt($send);
    }

    public function attempt(EfdSend $send): EfdSend
    {
        if ($send->status === EfdSend::SENT) {
            return $send;
        }

        $device = $send->device;
        $invoice = $send->invoice;
        $send->forceFill(['attempts' => $send->attempts + 1, 'last_tried_at' => now()]);

        try {
            if ($device === null || $invoice === null || ! $device->is_active) {
                throw new \RuntimeException(__('pos::efd.device_off'));
            }

            $answer = $this->drivers->for($device->driver)->send($device, $invoice);

            if ($answer === null) {
                $send->forceFill(['status' => EfdSend::AWAITING, 'error' => null]);
            } else {
                $send->forceFill(['status' => EfdSend::SENT, 'efd_no' => $answer['efd_no'], 'error' => null, 'sent_at' => now(),
                    'qr_payload' => $answer['qr'] ?? $this->qrText($device, $invoice, $answer['efd_no'])]);
            }
        } catch (Throwable $e) {
            report($e);
            $send->forceFill(['status' => EfdSend::FAILED, 'error' => Str::limit($e->getMessage(), 290)]);
        }

        $send->save();

        return $send;
    }

    /** ⓘ ব্যর্থ আর আটকে থাকা "pending" — সর্বোচ্চ [[EfdSend::MAX_AUTO_ATTEMPTS]] বার; ফেরত: কয়টা চেষ্টা হলো। */
    public function retryDue(): int
    {
        $due = EfdSend::query()->with(['device', 'invoice'])
            ->where(fn ($q) => $q->where('status', EfdSend::FAILED)
                ->orWhere(fn ($p) => $p->where('status', EfdSend::PENDING)->where('created_at', '<=', now()->subMinutes(5))))
            ->where('attempts', '<', EfdSend::MAX_AUTO_ATTEMPTS)
            ->orderBy('id')->limit(200)->get();

        foreach ($due as $send) {
            $this->attempt($send);
        }

        return $due->count();
    }

    /** ⭐ হাতের যন্ত্র: যন্ত্রের ছাপা নম্বর (আর থাকলে QR-এর লেখা) লগে বসানো। ⛔ যা একবার "পাঠানো", তা আর বদলায় না। */
    public function recordManual(EfdSend $send, string $efdNo, ?string $qr, User $by): EfdSend
    {
        return DB::transaction(function () use ($send, $efdNo, $qr, $by): EfdSend {
            $locked = EfdSend::query()->with(['device', 'invoice'])->lockForUpdate()->findOrFail($send->id);

            if ($locked->status === EfdSend::SENT) {
                throw ValidationException::withMessages(['efd_no' => __('pos::efd.already_sent')]);
            }

            $efdNo = trim($efdNo);
            $qr = $qr !== null && trim($qr) !== '' ? trim($qr) : null;
            $locked->forceFill(['status' => EfdSend::SENT, 'efd_no' => $efdNo, 'error' => null, 'sent_at' => now(), 'recorded_by' => $by->id,
                'qr_payload' => $qr ?? ($locked->device && $locked->invoice ? $this->qrText($locked->device, $locked->invoice, $efdNo) : null)])->save();

            return $locked;
        });
    }

    public function forInvoice(int $invoiceId): ?array
    {
        $send = EfdSend::query()->where('company_id', CompanyContext::id())->where('sales_invoice_id', $invoiceId)
            ->where('status', EfdSend::SENT)->with('device')->first();

        if ($send === null || $send->efd_no === null) {
            return null;
        }

        return ['label' => __('pos::efd.receipt_label'), 'number' => (string) $send->efd_no,
            'device' => (string) $send->device?->device_no, 'qr' => $send->qr_payload];
    }

    /** ⓘ যন্ত্র QR না দিলে নিজেদের লেখা — যন্ত্র · নম্বর · বিল · টাকা · তারিখ। */
    private function qrText(EfdDevice $device, SalesInvoice $invoice, string $efdNo): string
    {
        return 'EFD:'.$device->device_no.';NO:'.$efdNo.';BILL:'.$invoice->document_no
            .';AMT:'.Money::format((string) $invoice->total, 2).';DT:'.$invoice->trx_date?->format('Y-m-d');
    }
}
