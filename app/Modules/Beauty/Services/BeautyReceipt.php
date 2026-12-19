<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Tip;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির থার্মাল রসিদ (৫৮/৮০ মিমি; abos-64) — ছাপা [[\App\Core\Engines\Print\PrintEngine]]-এ, এখানে কেবল কাগজের তথ্য:
 *   প্রতি লাইনে কে করলেন ([[BillLine]]), টিপ আলাদা সারিতে ([[Tip]] — বিলের বাইরে, কর্মীর), প্যাকেজ/ওয়ালেটের বাকি জের
 *   ([[PrepaidEngine::balances()]]), পরের বুকিং, আর মতামতের QR।
 *
 * ⓘ মতামতের চাবি নির্দিষ্ট — বুকিংয়ের public_id আর অ্যাপের চাবি থেকে (HMAC), তাই আবার ছাপলেও একই QR; রাখা কেবল sha256
 *   (bw_reviews, B4-এর একই সারি — পরে SMS আর যায় না, কারণ সারিটা আছে)। ⛔ আগেই অন্য চাবিতে জিজ্ঞাসা গেছে বা উত্তর এসেছে → QR নেই।
 * ⓘ মতামত বুকিংয়ের — ওয়াক-ইন টোকেনের বিলে QR নেই (bw_reviews-এ বুকিং বাধ্যতামূলক)।
 */
final class BeautyReceipt
{
    public function __construct(private readonly PrepaidEngine $prepaid) {}

    /** @return array<string, mixed> */
    public function data(SalesInvoice $invoice): array
    {
        $invoice->loadMissing(['lines.product', 'customer', 'branch']);
        BillLine::rebind((int) $invoice->id); // ⓘ কাউন্টার লাইন নতুন করে লিখে থাকলে — আগে বাঁধা
        $who = BillLine::query()->where('sales_invoice_id', $invoice->id)->whereNotNull('professional_id')->pluck('professional_id', 'sales_invoice_line_id');
        $names = Professional::query()->whereIn('id', $who->values()->unique())->pluck('display_name', 'id');
        $bn = app()->getLocale() === 'bn';

        $lines = $invoice->lines->sortBy('line_no')->values()->map(fn ($l): array => [
            'name' => (string) ($bn ? ($l->product?->name_bn ?: $l->product?->name_en) : $l->product?->name_en),
            'qty' => (string) $l->qty,
            'amount' => (string) $l->amount,
            'by' => isset($who[$l->id]) ? (string) ($names[$who[$l->id]] ?? '') : null,
        ])->all();
        $tips = Tip::unposted()->where('sales_invoice_id', $invoice->id)->orderBy('id')->get(['professional_name', 'amount'])
            ->map(fn (Tip $t): array => ['name' => (string) $t->professional_name, 'amount' => (string) $t->amount])->all();
        $tipTotal = array_reduce($tips, fn (string $s, array $t) => bcadd($s, $t['amount'], 4), '0');

        $booking = $this->bookingOf((int) $invoice->id);
        $branchId = (int) $invoice->branch_id;
        $tz = (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
        $customerId = $invoice->customer_id !== null ? (int) $invoice->customer_id : null;

        return [
            'invoice' => $invoice,
            'paid' => in_array($invoice->status, DocumentStatus::POSTED, true),
            'at' => CarbonImmutable::parse((string) $invoice->getRawOriginal('created_at'), 'UTC')->setTimezone($tz),
            'lines' => $lines,
            'tips' => $tips,
            'tipTotal' => $tipTotal,
            'grand' => bcadd((string) $invoice->total, $tipTotal, 4),
            'prepaid' => $customerId === null ? [] : $this->prepaidLeft($customerId),
            'next' => $customerId === null ? null : $this->nextBooking($customerId, $booking?->id, $tz),
            'reviewUrl' => $booking === null || $customerId === null ? null : $this->reviewUrl($booking, $customerId),
        ];
    }

    /** বিলের বুকিং — বুকিং নিজে বিল জানে, নয়তো ভাগ করা বিলে লাইন জানে */
    private function bookingOf(int $invoiceId): ?Appointment
    {
        $id = Appointment::query()->where('sales_invoice_id', $invoiceId)->value('id')
            ?? AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->value('appointment_id');

        return $id === null ? null : Appointment::query()->find($id);
    }

    /** @return list<array{label: string, left: string}> চালু প্যাকেজের বাকি সেশন, ওয়ালেটের বাকি টাকা */
    private function prepaidLeft(int $customerId): array
    {
        $out = [];
        foreach ($this->prepaid->balances($customerId)['holdings'] as $h) {
            /** @var Holding $h */
            if ($h->state !== Holding::ACTIVE || (int) $h->customerId !== $customerId) {
                continue;
            }
            $out[] = match ($h->kind) {
                Holding::WALLET => ['label' => (string) ($h->label ?: __('beauty::foh.receipt.wallet')), 'left' => '৳'.\App\Core\Support\Money::format($h->left())],
                Holding::MEMBERSHIP => ['label' => (string) ($h->label ?: __('beauty::foh.receipt.membership')),
                    'left' => $h->expiresOn === null ? '' : __('beauty::foh.receipt.until', ['day' => $h->expiresOn->format('d/m/Y')])],
                default => ['label' => (string) ($h->label ?: __('beauty::foh.receipt.package')), 'left' => __('beauty::foh.receipt.sessions_left', ['n' => $h->unitsLeft, 'of' => $h->unitsTotal])],
            };
        }

        return $out;
    }

    /** @return array{at: string, service: string}|null */
    private function nextBooking(int $customerId, ?int $thisBooking, string $tz): ?array
    {
        $next = Appointment::query()->where('customer_id', $customerId)->when($thisBooking !== null, fn ($q) => $q->whereKeyNot($thisBooking))
            ->whereIn('state', [BookingFlow::REQUESTED, BookingFlow::CONFIRMED])
            ->where('starts_at', '>', now()->utc()->format('Y-m-d H:i:s'))->orderBy('starts_at')->first(['id', 'starts_at']);
        if ($next === null) {
            return null;
        }
        $serviceId = AppointmentLine::query()->where('appointment_id', $next->id)->orderBy('starts_at')->value('service_id');
        $service = $serviceId === null ? null : Service::query()->find($serviceId, ['name_en', 'name_bn']);

        return [
            'at' => CarbonImmutable::parse((string) $next->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz)->format('d/m/Y H:i'),
            'service' => (string) (app()->getLocale() === 'bn' ? ($service?->name_bn ?: $service?->name_en) : $service?->name_en),
        ];
    }

    private function reviewUrl(Appointment $booking, int $customerId): ?string
    {
        $token = self::reviewToken($booking);
        $hash = hash('sha256', $token);
        $row = Review::query()->where('appointment_id', $booking->id)->first(['id', 'token_hash', 'answered_at']);
        if ($row === null) {
            Review::query()->create(['branch_id' => (int) $booking->branch_id, 'customer_id' => $customerId, 'appointment_id' => (int) $booking->id,
                'token_hash' => $hash, 'asked_at' => now()]);
        } elseif ($row->answered_at !== null || ! hash_equals((string) $row->token_hash, $hash)) {
            return null;
        }

        return route('beauty.public.review', $token);
    }

    /** ৪০ অক্ষর, কেবল A–Z a–z 0–9 (দরজার আকার) — একই বুকিংয়ে সবসময় একই */
    public static function reviewToken(Appointment $booking): string
    {
        $raw = hash_hmac('sha256', 'beauty-review:'.$booking->public_id, (string) config('app.key'), true)
            .hash_hmac('sha256', 'beauty-review-2:'.$booking->public_id, (string) config('app.key'), true);

        return substr(preg_replace('/[^A-Za-z0-9]/', '', base64_encode($raw)) ?? '', 0, 40);
    }
}
