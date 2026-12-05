<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services\CompanyLink;

use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Purchase\Models\CompanyLink\CompanyLink;
use App\Modules\Purchase\Models\CompanyLink\LinkSend;
use App\Modules\Purchase\Models\Payment;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturnLine;
use Illuminate\Support\Carbon;

/**
 * ⭐ দিনের কেনা, বেচা আর পরিশোধ কোম্পানিতে — নমুনা v5 পর্দা ২৩–২৫ (পরিকল্পনা §১০; ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কী যায় (কেবল পাকা কাগজ — খসড়া, বাতিল কিছুই নয়):
 *   - প্রাইমারি: এই সরবরাহকারী থেকে সেদিনের প্রতিটা পাকা ক্রয়বিল → একটা করে এন্ট্রি, পণ্য ধরে (পরিমাণ + ফ্রি)।
 *   - IMS: সেদিনের সব পাকা বিক্রয়বিল − সেদিনের পাকা বিক্রয়-ফেরত, কোম্পানির পণ্য ধরে যোগফল → একটা এন্ট্রি।
 *     ⓘ কোনো পণ্যের ফেরত সেদিনের বিক্রির চেয়ে বেশি হলে (আগের দিনের মাল ফিরেছে) বাড়তিটা আলাদা "ফেরত" এন্ট্রিতে যায় —
 *       কোম্পানির নিয়ম "গেল − ফেরত" কখনো ঋণাত্মক নয়, আর ⛔ চুপচাপ বাদ দেওয়াও চলে না।
 *   - আদায়: এই সরবরাহকারীকে সেদিনের প্রতিটা পাকা পরিশোধ → একটা করে, টাকায়; পদ্ধতি চেক/হিসাবের ধরন থেকে।
 *     ⓘ দুই জায়গা: হিসাবের পরিশোধ ভাউচার (মালিক, ১৯ সেপ্টেম্বর ২০২৬: "পরিশোধ accounts-এর কাজ" — এখন এটাই) আর ক্রয়ের পুরনো
 *       পরিশোধ (ইতিহাসে থাকা)। ভাউচারে সরবরাহকারী মাথায় বা কোনো সারিতে থাকতে পারে — সারিতে থাকলে কেবল তাঁর সারির টাকা।
 * ⛔ টাকা পাঠানো হয় না পণ্যের সারিতে — কোম্পানি নিজের দরে হিসাব করে (কোম্পানির [[EntryPayload]])।
 * ⛔ একই কাগজ দুবার নয়: প্রতিটার নিজের চাবি (`সংযোগ:দিন:ধরন:কাগজ`); "গেছে" হলে আর যায় না, "ফেরানো/পৌঁছায়নি" হলে
 *   একই চাবিতে আবার যায় — কোম্পানিতে একটাই এন্ট্রি হয়।
 * ⛔ একটা কোম্পানির পণ্যও না মিললে সেদিনের IMS এখানেই আটকায়, কারণসহ খাতায় — অর্ধেক IMS কোম্পানির হিসাবে ভুল ছবি দিত।
 */
class TheDayGoesToTheCompany
{
    public function __construct(
        private readonly CompanyLinkClient $client,
        private readonly ProductMatcher $matcher,
    ) {}

    /**
     * কোন কোন দিন এখন যাবে — পাঠানোর সময় পেরোলে আজ, আর শেষ পাঠানোর পরের বাকি দিন (৭ দিন পর্যন্ত)।
     *
     * @return list<Carbon>
     */
    public function dueDays(CompanyLink $link, Carbon $now): array
    {
        $today = $now->copy()->startOfDay();
        $last = $now->format('H:i') >= $link->send_at ? $today : $today->copy()->subDay();
        $from = $today->copy()->subDays(CompanyLink::CATCH_UP_DAYS - 1);
        if ($link->last_sent_on !== null && $link->last_sent_on->copy()->addDay()->gt($from)) {
            $from = $link->last_sent_on->copy()->addDay()->startOfDay();
        }

        $days = [];
        for ($d = $from->copy(); $d->lte($last); $d->addDay()) {
            $days[] = $d->copy();
        }

        return $days;
    }

    /**
     * একটা দিন পাঠানো — যা আগে "গেছে", তা বাদে।
     *
     * @return list<LinkSend>
     */
    public function send(CompanyLink $link, Carbon $day): array
    {
        $date = $day->toDateString();
        $done = [];

        if ($link->remote_distributor_code === null) {
            return [$this->record($link, $date, 'secondary', null, null, $this->key($link, $date, 'secondary'), [], 'refused', null,
                __('purchase::company_link.error.not_tested'))];
        }

        if ($link->carries('primary')) {
            foreach ($this->bills($link, $date) as $bill) {
                $done[] = $this->primary($link, $date, $bill);
            }
        }
        if ($link->carries('secondary')) {
            array_push($done, ...$this->secondary($link, $date));
        }
        if ($link->carries('collection')) {
            foreach ($this->payments($link, $date) as $payment) {
                $done[] = $this->paid($link, $date, 'payment', (int) $payment->id);
            }
            foreach ($this->vouchers($link, $date) as $voucher) {
                $done[] = $this->paid($link, $date, 'voucher', (int) $voucher->id);
            }
        }

        return array_values(array_filter($done));
    }

    /** একটা সারি আবার — খাতার "আবার পাঠান"; "গেছে" হলে কিছুই করে না */
    public function resend(LinkSend $send): LinkSend
    {
        if ($send->status === 'sent') {
            return $send;
        }
        /** @var CompanyLink $link */
        $link = $send->link;
        $date = $send->for_date->toDateString();

        return match ($send->kind) {
            'primary' => $this->primary($link, $date, PurchaseBill::query()->findOrFail((int) $send->source_id)) ?? $send,
            'collection' => $this->paid($link, $date, (string) $send->source_type, (int) $send->source_id) ?? $send,
            default => collect($this->secondary($link, $date))->firstWhere('idempotency_key', $send->idempotency_key) ?? $send->refresh(),
        };
    }

    /** @return \Illuminate\Support\Collection<int, PurchaseBill> */
    private function bills(CompanyLink $link, string $date)
    {
        return PurchaseBill::query()->where('supplier_id', $link->supplier_id)->whereDate('trx_date', $date)
            ->whereIn('status', DocumentStatus::POSTED)->with('lines')->orderBy('id')->get();
    }

    /** @return \Illuminate\Support\Collection<int, Payment> */
    private function payments(CompanyLink $link, string $date)
    {
        return Payment::query()->where('supplier_id', $link->supplier_id)->whereDate('trx_date', $date)
            ->whereIn('status', DocumentStatus::POSTED)->orderBy('id')->get(['id']);
    }

    /** @return \Illuminate\Support\Collection<int, Voucher> পাকা পরিশোধ ভাউচার — সরবরাহকারী মাথায় বা কোনো সারিতে */
    private function vouchers(CompanyLink $link, string $date)
    {
        return Voucher::query()->ofType(Voucher::PAYMENT)->posted()->whereDate('trx_date', $date)
            ->where(fn ($q) => $q->where(fn ($h) => $h->where('party_type', 'supplier')->where('party_id', $link->supplier_id))
                ->orWhereHas('lines', fn ($l) => $l->where('party_type', 'supplier')->where('party_id', $link->supplier_id)))
            ->orderBy('id')->get(['id']);
    }

    private function primary(CompanyLink $link, string $date, PurchaseBill $bill): ?LinkSend
    {
        $key = $this->key($link, $date, 'primary', (int) $bill->id);
        if ($this->alreadySent($key)) {
            return null;
        }
        $label = (string) ($bill->getAttribute('document_no') ?? '');
        $codes = $this->matcher->codes($link);
        $lines = [];
        $missing = [];
        foreach ($bill->lines as $l) {
            $pid = (int) $l->getAttribute('product_id');
            if (! isset($codes[$pid])) {
                $missing[] = (string) ($l->product?->code ?? $pid);

                continue;
            }
            $lines[] = ['product' => $codes[$pid], 'qty' => $this->q($l->getAttribute('qty')), 'qty_free' => $this->q($l->getAttribute('free_qty') ?? '0')];
        }
        $payload = ['kind' => 'primary', 'mode' => 'product', 'entry_date' => $date, 'distributor' => $link->remote_distributor_code,
            'reference' => mb_substr((string) ($bill->getAttribute('supplier_bill_no') ?: $label), 0, 64), 'lines' => $lines];

        if ($missing !== []) {
            return $this->record($link, $date, 'primary', (int) $bill->id, $label, $key, $payload, 'refused', null,
                __('purchase::company_link.error.unmatched', ['codes' => implode(', ', array_unique($missing))]));
        }

        return $this->post($link, $date, 'primary', (int) $bill->id, $label, $key, $payload);
    }

    /** @return list<LinkSend> IMS, আর দরকার হলে বাড়তি ফেরতের এন্ট্রি */
    private function secondary(CompanyLink $link, string $date): array
    {
        $theirs = $this->matcher->companyProducts($link)->pluck('code', 'id');
        $codes = $this->matcher->codes($link);

        $sold = SalesInvoiceLine::query()->whereIn('product_id', $theirs->keys())
            ->whereHas('invoice', fn ($q) => $q->whereDate('trx_date', $date)->whereIn('status', DocumentStatus::POSTED))
            ->get(['product_id', 'qty', 'sales_invoice_id']);
        $back = SalesReturnLine::query()->whereIn('product_id', $theirs->keys())
            ->whereHas('return', fn ($q) => $q->whereDate('trx_date', $date)->whereIn('status', DocumentStatus::POSTED))
            ->get(['product_id', 'qty', 'sales_return_id']);

        if ($sold->isEmpty() && $back->isEmpty()) {
            return [];
        }

        $out = [];
        $byProduct = [];
        foreach ($sold as $l) {
            $byProduct[(int) $l->product_id]['qty'] = bcadd($byProduct[(int) $l->product_id]['qty'] ?? '0', (string) $l->qty, 3);
        }
        foreach ($back as $l) {
            $byProduct[(int) $l->product_id]['back'] = bcadd($byProduct[(int) $l->product_id]['back'] ?? '0', (string) $l->qty, 3);
        }
        ksort($byProduct);

        $label = __('purchase::company_link.ims_source', ['bills' => $sold->pluck('sales_invoice_id')->unique()->count(), 'returns' => $back->pluck('sales_return_id')->unique()->count()]);
        $key = $this->key($link, $date, 'secondary');
        $missing = array_values(array_map(fn ($pid) => (string) $theirs[$pid], array_filter(array_keys($byProduct), fn ($pid) => ! isset($codes[$pid]))));

        $lines = [];
        $extra = [];
        foreach ($byProduct as $pid => $row) {
            if (! isset($codes[$pid])) {
                continue;
            }
            $qty = $row['qty'] ?? '0';
            $backQty = $row['back'] ?? '0';
            $within = bccomp($backQty, $qty, 3) > 0 ? $qty : $backQty;
            if (bccomp($qty, '0', 3) > 0) {
                $lines[] = ['product' => $codes[$pid], 'qty' => $this->q($qty), 'qty_returned' => $this->q($within)];
            }
            $over = bcsub($backQty, $within, 3);
            if (bccomp($over, '0', 3) > 0) {
                $extra[] = ['product' => $codes[$pid], 'qty' => $this->q($over), 'reason' => 'other'];
            }
        }

        $payload = ['kind' => 'secondary', 'mode' => 'product', 'entry_date' => $date, 'distributor' => $link->remote_distributor_code, 'lines' => $lines];
        if ($missing !== []) {
            if (! $this->alreadySent($key)) {
                $out[] = $this->record($link, $date, 'secondary', null, $label, $key, $payload, 'refused', null,
                    __('purchase::company_link.error.unmatched', ['codes' => implode(', ', $missing)]));
            }

            return $out;
        }

        if ($lines !== [] && ! $this->alreadySent($key)) {
            $out[] = $this->post($link, $date, 'secondary', null, $label, $key, $payload);
        }
        $extraKey = $this->key($link, $date, 'return');
        if ($extra !== [] && ! $this->alreadySent($extraKey)) {
            $out[] = $this->post($link, $date, 'return', null, __('purchase::company_link.extra_returns'), $extraKey,
                ['kind' => 'return', 'mode' => 'product', 'entry_date' => $date, 'distributor' => $link->remote_distributor_code, 'lines' => $extra]);
        }

        return $out;
    }

    /** একটা পরিশোধ — `payment` (ক্রয়ের পুরনো) বা `voucher` (হিসাবের) */
    private function paid(CompanyLink $link, string $date, string $type, int $id): ?LinkSend
    {
        $key = $this->key($link, $date, 'collection', $id, $type === 'voucher' ? 'v' : 'p');
        if ($this->alreadySent($key)) {
            return null;
        }

        if ($type === 'voucher') {
            $v = Voucher::query()->with('lines')->findOrFail($id);
            $mine = $v->lines->filter(fn ($l) => $l->party_type === 'supplier' && (int) $l->party_id === $link->supplier_id);
            // ⓘ সারিতে সরবরাহকারী থাকলে কেবল তাঁর সারি (দেনা কমে = ডেবিট); নইলে মাথার পুরো টাকা
            $amount = $mine->isNotEmpty()
                ? $mine->reduce(fn (string $c, $l) => bcadd($c, bcsub((string) $l->debit, (string) $l->credit, 2), 2), '0')
                : bcadd((string) $v->getAttribute('amount'), '0', 2);
            $label = (string) $v->getAttribute('document_no');
            $method = $this->method($v->getAttribute('instrument'), $v->getAttribute('money_account_id'));
            $ref = (string) ($v->getAttribute('instrument_no') ?: $label);
        } else {
            $p = Payment::query()->findOrFail($id);
            $amount = bcadd((string) $p->getAttribute('amount'), '0', 2);
            $label = (string) $p->getAttribute('document_no');
            $method = $p->getAttribute('cheque_id') !== null ? 'cheque' : $this->method($p->getAttribute('instrument'), $p->getAttribute('account_id'));
            $ref = (string) ($p->getAttribute('instrument_no') ?: $label);
        }

        if (bccomp($amount, '0', 2) <= 0) {
            return null;
        }
        $payload = ['kind' => 'collection', 'mode' => 'value', 'entry_date' => $date, 'distributor' => $link->remote_distributor_code,
            'gross' => $amount, 'method' => $method, 'reference' => mb_substr($ref, 0, 64)];

        return $this->post($link, $date, 'collection', $id, $label, $key, $payload, $type);
    }

    /** চেক, নয়তো টাকার হিসাবের ধরন (নগদ/ব্যাংক/মোবাইল), না জানলে ব্যাংক */
    private function method(mixed $instrument, mixed $accountId): string
    {
        if ($instrument === 'cheque') {
            return 'cheque';
        }
        $kind = $accountId !== null ? Account::query()->whereKey((int) $accountId)->value('money_kind') : null;

        return in_array($kind, [Account::CASH, Account::BANK, Account::MFS], true) ? (string) $kind : 'bank';
    }

    /** @param  array<string, mixed>  $payload */
    private function post(CompanyLink $link, string $date, string $kind, ?int $sourceId, ?string $label, string $key, array $payload, ?string $sourceType = null): LinkSend
    {
        $r = $this->client->send($link, $key, $payload);
        $status = match (true) {
            $r['status'] === null || $r['status'] >= 500 || $r['status'] === 429 => 'failed',
            $r['status'] >= 200 && $r['status'] < 300 => 'sent',
            default => 'refused',
        };

        return $this->record($link, $date, $kind, $sourceId, $label, $key, $payload, $status, $r['status'], $r['error'],
            isset($r['body']['data']['id']) ? (string) $r['body']['data']['id'] : null, $sourceType);
    }

    /** @param  array<string, mixed>  $payload */
    private function record(CompanyLink $link, string $date, string $kind, ?int $sourceId, ?string $label, string $key, array $payload,
        string $status, ?int $http, ?string $message, ?string $remoteId = null, ?string $sourceType = null): LinkSend
    {
        $lines = (array) ($payload['lines'] ?? []);
        $qty = array_reduce($lines, fn (string $c, array $l) => bcadd($c, (string) $l['qty'], 3), '0');

        return LinkSend::query()->updateOrCreate(['idempotency_key' => $key], [
            'link_id' => $link->id, 'for_date' => $date, 'kind' => $kind, 'source_type' => $sourceType ?? ($kind === 'primary' ? 'bill' : null), 'source_id' => $sourceId, 'source_label' => $label,
            'lines' => count($lines), 'qty' => $qty, 'amount' => $payload['gross'] ?? null,
            'status' => $status, 'http_status' => $http, 'message' => $message !== null ? mb_substr($message, 0, 500) : null,
            'remote_id' => $remoteId, 'payload' => $payload, 'sent_at' => now(),
        ]);
    }

    private function alreadySent(string $key): bool
    {
        return LinkSend::query()->where('idempotency_key', $key)->where('status', 'sent')->exists();
    }

    /** সংযোগ:দিন:ধরন[:কাগজ] — ৬৪ অক্ষরের মধ্যে (কোম্পানির `Idempotency-Key` ঘর) */
    private function key(CompanyLink $link, string $date, string $kind, ?int $sourceId = null, string $prefix = ''): string
    {
        // ⓘ সংযোগের uuid-এর ১৬ অক্ষর (৬৪ বিটের এলোমেলো) + ১০ + ১০ + id — ৫০-এর নিচে
        return substr(str_replace('-', '', $link->public_id), 0, 16).':'.$date.':'.$kind.($sourceId !== null ? ':'.$prefix.$sourceId : '');
    }

    private function q(mixed $v): string
    {
        $s = bcadd((string) $v, '0', 3);

        return rtrim(rtrim($s, '0'), '.') ?: '0';
    }
}
