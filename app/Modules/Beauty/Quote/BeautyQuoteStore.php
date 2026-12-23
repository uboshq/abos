<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Quote;

use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Engines\Quote\Contracts\QuoteStore;
use App\Core\Engines\Quote\QuoteEngine;
use App\Core\Engines\Quote\QuoteRefused;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\Quote;
use App\Modules\Beauty\Models\QuoteInstallment;
use App\Modules\Beauty\Services\Digital\PayLinks;
use App\Modules\Beauty\Support\BranchClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটির টেবিলে কোটেশন ইঞ্জিনের দরজা ([[QuoteStore]]; সারি 52) — দাম বুকিংয়ের লাইন থেকে ([[PayLinks::priceOf()]]),
 * আগে জমা `deposit_paid`, টাকা নেওয়া D3-এর পে-লিংকে ([[PayLinks::send()]]) — লিংকের টাকা বুকিংয়ের জমায় ওঠে, যেমন আগে।
 */
final class BeautyQuoteStore implements QuoteStore
{
    public function __construct(
        private readonly PayLinks $links,
        private readonly OnlineMoneyBooks $books,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function booking(int $bookingId): ?array
    {
        $a = Appointment::query()->find($bookingId);
        if ($a === null) {
            return null;
        }
        $start = CarbonImmutable::parse((string) $a->getRawOriginal('starts_at'), 'UTC');

        return [
            'total' => bcadd($this->links->priceOf($a), '0', 2),
            'event_on' => BranchClock::dateOf((int) $a->branch_id, $start),
            'open' => in_array($a->state, [BookingFlow::REQUESTED, BookingFlow::CONFIRMED], true),
            'has_party' => $a->customer_id !== null,
            'paid_before' => bcadd((string) $a->deposit_paid, '0', 2),
        ];
    }

    public function hasPaidInstallment(int $bookingId): bool
    {
        return QuoteInstallment::query()
            ->whereIn('quote_id', Quote::query()->where('appointment_id', $bookingId)->where('state', '!=', QuoteEngine::REPLACED)->select('id'))
            ->where(fn ($w) => $w->whereNotNull('paid_at')->orWhereIn('pay_link_id', PayLink::query()->whereNotNull('paid_at')->select('id')))
            ->exists();
    }

    public function write(int $bookingId, string $total, string $validUntil, ?string $terms, array $installments, ?int $by): int
    {
        $a = Appointment::query()->lockForUpdate()->findOrFail($bookingId);
        $old = Quote::query()->where('appointment_id', $bookingId)->where('state', '!=', QuoteEngine::REPLACED)->pluck('id');
        if ($old->isNotEmpty()) {
            Quote::query()->whereIn('id', $old)->update(['state' => QuoteEngine::REPLACED, 'updated_at' => now()]);
            // ⓘ পুরনো কাগজের খোলা লিংক বন্ধ — গ্রাহক পুরনো অঙ্কে টাকা দিতে না পারেন
            PayLink::query()->whereIn('id', QuoteInstallment::query()->whereIn('quote_id', $old)->whereNotNull('pay_link_id')->select('pay_link_id'))
                ->whereNull('paid_at')->whereNull('cancelled_at')->update(['cancelled_at' => now(), 'updated_at' => now()]);
        }
        $n = Quote::query()->where('appointment_id', $bookingId)->count() + 1;

        $quote = Quote::query()->create([
            'branch_id' => $a->branch_id,
            'appointment_id' => $a->id,
            'number' => 'BQ-'.str_pad((string) $a->id, 5, '0', STR_PAD_LEFT).'-'.$n,
            'state' => QuoteEngine::OPEN,
            'total' => $total,
            'valid_until' => $validUntil,
            'terms' => $terms,
            'created_by' => $by,
        ]);
        foreach (array_values($installments) as $i => $row) {
            QuoteInstallment::query()->create(['quote_id' => $quote->id, 'seq' => $i + 1, 'due_on' => $row['due_on'], 'amount' => $row['amount']]);
        }

        return (int) $quote->id;
    }

    public function quote(int $quoteId): ?array
    {
        $q = Quote::query()->with('installments.payLink')->find($quoteId);
        if ($q === null) {
            return null;
        }

        return [
            'booking_id' => (int) $q->appointment_id,
            'state' => (string) $q->state,
            'valid_until' => $q->valid_until->toDateString(),
            'total' => bcadd((string) $q->total, '0', 2),
            'installments' => $q->installments->map(fn (QuoteInstallment $r): array => [
                'seq' => (int) $r->seq,
                'due_on' => $r->due_on->toDateString(),
                'amount' => bcadd((string) $r->amount, '0', 2),
                'paid' => $r->isPaid(),
                'link_open' => $r->payLink !== null && $r->payLink->isOpen(),
            ])->values()->all(),
        ];
    }

    public function markAccepted(int $quoteId, ?int $by): void
    {
        Quote::query()->whereKey($quoteId)->update(['state' => QuoteEngine::ACCEPTED, 'accepted_at' => now(), 'accepted_by' => $by, 'updated_at' => now()]);
    }

    public function sendLink(int $quoteId, int $seq, string $amount, string $dueOn, ?int $by): string
    {
        $q = Quote::query()->findOrFail($quoteId);
        $a = Appointment::query()->findOrFail($q->appointment_id);
        $phone = $a->customer_id === null ? '' : (string) DB::table('customers')->where('company_id', $a->company_id)->where('id', $a->customer_id)->value('phone');
        if ($phone === '') {
            throw new QuoteRefused('no_phone', 'quote');
        }
        try {
            $url = $this->links->send($a, PayLink::DEPOSIT, $amount, $phone, $by);
        } catch (ValidationException $e) {
            throw new QuoteRefused('link_refused:'.(string) collect($e->errors())->flatten()->first(), 'quote');
        }
        // ⓘ send() এইমাত্র যে লিংক খুলল — এই বুকিংয়ের সবশেষটা
        $link = PayLink::query()->where('appointment_id', $a->id)->latest('id')->value('id');
        QuoteInstallment::query()->where('quote_id', $quoteId)->where('seq', $seq)->update(['pay_link_id' => $link, 'updated_at' => now()]);

        return $url;
    }

    public function takeAtDesk(int $quoteId, int $seq, string $amount, int $moneyAccountId, ?int $by): void
    {
        $q = Quote::query()->findOrFail($quoteId);
        $a = Appointment::query()->lockForUpdate()->findOrFail($q->appointment_id);
        $row = QuoteInstallment::query()->where('quote_id', $quoteId)->where('seq', $seq)->lockForUpdate()->firstOrFail();

        $voucherId = null;
        if ($this->booksAreOn() && $a->customer_id !== null) {
            try {
                $this->books->assertMoneyAccount($moneyAccountId);
            } catch (ValidationException) {
                throw new QuoteRefused('money_account', 'money_account_id');
            }
            $voucher = $this->books->receipt([
                'trx_date' => now()->toDateString(),
                'branch_id' => $a->branch_id,
                'party_type' => 'customer',
                'party_id' => $a->customer_id,
                'instrument' => null,
                'instrument_no' => $q->number.'/'.$seq,
            ], $moneyAccountId, $amount, __('beauty::quote.desk_narration', ['number' => $q->number, 'seq' => $seq]));
            $voucherId = (int) $voucher->getKey();
        }

        // ⓘ খোলা লিংক বন্ধ — একই কিস্তি দুবার না আসে
        if ($row->pay_link_id !== null) {
            PayLink::query()->whereKey($row->pay_link_id)->whereNull('paid_at')->whereNull('cancelled_at')->update(['cancelled_at' => now(), 'updated_at' => now()]);
        }
        $row->update(['paid_at' => now(), 'paid_by' => $by, 'receipt_voucher_id' => $voucherId]);
        $a->forceFill(['deposit_paid' => bcadd((string) $a->deposit_paid, $amount, 4)])->save();
    }

    /** খাতা রাখার মডিউল চালু আর আছে কি না — D3-এর পে-লিংকের একই নিয়ম ([[PayLinks]]) */
    private function booksAreOn(): bool
    {
        $module = $this->modules->get('accounts');

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module) && $this->books->isAvailable();
    }

    public function lock(int $quoteId): void
    {
        Quote::acrossBranches()->whereKey($quoteId)->lockForUpdate()->value('id');
    }
}
