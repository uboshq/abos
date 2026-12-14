<?php

declare(strict_types=1);

namespace App\Core\Platform\Billing;

use App\Core\Platform\Models\PlatformBillNotice;
use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * ⭐ বিলের খবর — ইমেইল আর ফোনে ভয়েস (মালিক, ১৫ ডিসেম্বর ২০২৬)।
 * ⓘ কাকে: কোম্পানির বিলের ইমেইল/ফোন, খালি হলে সুপার অ্যাডমিনের ইমেইল/মোবাইল।
 * ⓘ একই বিলে একই ধরনের খবর একই চ্যানেলে একবারই — খাতা [[PlatformBillNotice]] দেখে।
 */
final class BillNotifier
{
    public const KINDS = ['issued', 'due_soon', 'overdue'];

    public function __construct(private readonly VoiceCaller $voice) {}

    /** @return int কয়টা চ্যানেলে গেল */
    public function send(PlatformInvoice $invoice, string $kind, bool $again = false): int
    {
        [$email, $phone] = $this->contacts($invoice);
        $sent = 0;

        if ($again || ! $this->already($invoice, 'email', $kind)) {
            $sent += $this->email($invoice, $kind, $email) ? 1 : 0;
        }
        if ($again || ! $this->already($invoice, 'voice', $kind)) {
            $sent += $this->call($invoice, $kind, $phone) ? 1 : 0;
        }

        return $sent;
    }

    /** @return array{0: ?string, 1: ?string} */
    public function contacts(PlatformInvoice $invoice): array
    {
        $company = $invoice->company;
        $admin = DB::table('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
            ->where('company_user.company_id', $invoice->company_id)->where('company_user.is_active', true)
            ->orderBy('company_user.id')->first(['users.email', 'users.mobile']);

        return [
            $company?->billing_email ?: ($company?->email ?: $admin?->email),
            $company?->billing_phone ?: ($company?->phone ?: ($admin->mobile ?? null)),
        ];
    }

    private function already(PlatformInvoice $invoice, string $channel, string $kind): bool
    {
        return PlatformBillNotice::query()->where('platform_invoice_id', $invoice->id)
            ->where('channel', $channel)->where('kind', $kind)->whereIn('status', ['sent', 'logged'])->exists();
    }

    private function email(PlatformInvoice $invoice, string $kind, ?string $to): bool
    {
        if ($to === null || $to === '') {
            $this->log($invoice, 'email', $kind, null, 'skipped', __('platform.bill.no_email'));

            return false;
        }
        try {
            Notification::route('mail', $to)->notify(new BillMail($invoice, $kind));
            $this->log($invoice, 'email', $kind, $to, 'sent', null);

            return true;
        } catch (Throwable $e) {
            $this->log($invoice, 'email', $kind, $to, 'failed', mb_substr($e->getMessage(), 0, 480));

            return false;
        }
    }

    private function call(PlatformInvoice $invoice, string $kind, ?string $to): bool
    {
        if ($to === null || $to === '') {
            $this->log($invoice, 'voice', $kind, null, 'skipped', __('platform.bill.no_phone'));

            return false;
        }
        $message = __('platform.bill.voice_'.$kind, [
            'company' => $invoice->company?->name() ?? '',
            'amount' => Money::format($invoice->due(), 0),
            'due' => $invoice->due_on->format('d-m-Y'),
            'app' => config('app.name'),
        ], 'bn');
        try {
            $r = $this->voice->call($to, $message);
            $this->log($invoice, 'voice', $kind, $to, $r['status'], $r['detail'] ?? null);

            return in_array($r['status'], ['sent', 'logged'], true);
        } catch (Throwable $e) {
            $this->log($invoice, 'voice', $kind, $to, 'failed', mb_substr($e->getMessage(), 0, 480));

            return false;
        }
    }

    private function log(PlatformInvoice $invoice, string $channel, string $kind, ?string $to, string $status, ?string $detail): void
    {
        PlatformBillNotice::query()->create([
            'platform_invoice_id' => $invoice->id, 'channel' => $channel, 'kind' => $kind,
            'to' => $to, 'status' => $status, 'detail' => $detail,
        ]);
    }
}
