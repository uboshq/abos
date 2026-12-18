<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services;

use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\QueueTicket;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ওয়াক-ইন লাইনের একমাত্র দরজা — টোকেন দেওয়া, ডাকা, চেয়ারে বসানো, শেষ, চলে যাওয়া (বিউটি B0; নমুনা ট্যাব ২)।
 *
 * ⓘ অপেক্ষার সময়: সামনে কতজন × এক সেবার গড় ÷ কয়টা চেয়ার চলছে। গড় আজকের শেষ হওয়া সেবা থেকে (কমপক্ষে ৩টা হলে),
 *   নইলে সেটিং `beauty.queue_avg_min`। ⓘ বুকিং ইঞ্জিনের ([[Availability]]) খালি-সময় আসার পর এখানে সেটাই ডাকা হবে —
 *   নিজের ক্যালেন্ডার-হিসাব এখানে লেখা নিষেধ।
 */
final class QueueDesk
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * নতুন টোকেন — নম্বর শাখা + দিনে এক; দুই রিসেপশন একসাথে চাপলে unique দেয়ালে একজন ফেরে, আবার চেষ্টা করে।
     *
     * @param  array{name?: ?string, phone?: ?string, customer_id?: ?int, services?: list<string|array<string, mixed>>, professional_id?: ?int, priority?: ?string}  $data
     */
    public function issue(int $branchId, array $data, string $source = 'desk'): QueueTicket
    {
        $priority = in_array($data['priority'] ?? 'normal', QueueTicket::PRIORITIES, true) ? (string) ($data['priority'] ?? 'normal') : 'normal';
        $source = in_array($source, QueueTicket::SOURCES, true) ? $source : 'desk';
        $phone = $this->phone($data['phone'] ?? null);

        if ($source !== 'desk' && $phone !== null) {
            // ⛔ QR/ওয়েব থেকে এক ফোনে দিনে ৩টার বেশি নয় — দূর থেকে লাইন ভরিয়ে দেওয়া ঠেকাতে
            $today = QueueTicket::query()->withoutGlobalScope('user-branch')->where('branch_id', $branchId)
                ->whereDate('day', today())->where('phone', $phone)->count();
            if ($today >= 3) {
                throw ValidationException::withMessages(['phone' => __('beauty::foh.queue.too_many')]);
            }
        }

        for ($try = 0; ; $try++) {
            try {
                $ticket = DB::transaction(function () use ($branchId, $data, $priority, $source, $phone): QueueTicket {
                    $next = (int) QueueTicket::query()->withoutGlobalScope('user-branch')->where('branch_id', $branchId)
                        ->whereDate('day', today())->lockForUpdate()->max('number') + 1;

                    return QueueTicket::query()->create([
                        'company_id' => CompanyContext::id(),
                        'branch_id' => $branchId,
                        'day' => today()->toDateString(),
                        'number' => $next,
                        'customer_id' => $data['customer_id'] ?? null,
                        'name' => filled($data['name'] ?? null) ? mb_substr(trim((string) $data['name']), 0, 80) : null,
                        'phone' => $phone,
                        'services' => array_values(array_filter((array) ($data['services'] ?? []), fn ($s) => filled($s))),
                        'professional_id' => $data['professional_id'] ?? null,
                        'priority' => $priority,
                        'state' => QueueTicket::WAITING,
                        'source' => $source,
                        'created_by' => auth()->id(),
                    ]);
                });

                break;
            } catch (QueryException $e) {
                if ($try >= 4 || ! str_contains(strtolower($e->getMessage()), 'unique')) {
                    throw $e;
                }
            }
        }

        $this->refreshEtas($branchId);

        return $ticket->fresh();
    }

    /** ডাকা — টিভিতে "এখন ডাকা হচ্ছে", ফোন থাকলে SMS */
    public function call(QueueTicket $ticket, ?string $station = null): QueueTicket
    {
        $this->expect($ticket, QueueTicket::OPEN);
        $ticket->update(['state' => QueueTicket::CALLED, 'called_at' => now(), 'station' => $this->station($station) ?? $ticket->station]);

        if ($ticket->phone !== null) {
            app(SmsOutboxService::class)->queue($ticket->phone,
                __('beauty::foh.queue.sms_called', ['token' => $ticket->token(), 'station' => (string) ($ticket->station ?? '')]),
                'beauty.queue', (int) $ticket->id);
        }

        return $ticket;
    }

    /** চেয়ারে বসানো — সেবা চলছে */
    public function serve(QueueTicket $ticket, ?string $station = null, ?int $professionalId = null): QueueTicket
    {
        $this->expect($ticket, QueueTicket::OPEN);
        $ticket->update([
            'state' => QueueTicket::SERVING, 'serving_at' => now(), 'called_at' => $ticket->called_at ?? now(),
            'station' => $this->station($station) ?? $ticket->station, 'professional_id' => $professionalId ?? $ticket->professional_id,
        ]);
        $this->refreshEtas((int) $ticket->branch_id);

        return $ticket;
    }

    /** সেবা শেষ — বিল হলে তার নম্বর পাশে বসে ([[BeautyCheckout]]) */
    public function finish(QueueTicket $ticket, ?int $salesInvoiceId = null): QueueTicket
    {
        $this->expect($ticket, [QueueTicket::SERVING]);
        $ticket->update(['state' => QueueTicket::DONE, 'done_at' => now(), 'sales_invoice_id' => $salesInvoiceId ?? $ticket->sales_invoice_id]);
        $this->refreshEtas((int) $ticket->branch_id);

        return $ticket;
    }

    /** চলে গেছেন — কারণসহ; রিপোর্টে "হারানো ওয়াক-ইন" */
    public function leave(QueueTicket $ticket, ?string $reason = null): QueueTicket
    {
        $this->expect($ticket, QueueTicket::OPEN);
        $ticket->update(['state' => QueueTicket::LEFT, 'left_at' => now(), 'left_reason' => filled($reason) ? mb_substr(trim((string) $reason), 0, 120) : null]);
        $this->refreshEtas((int) $ticket->branch_id);

        return $ticket;
    }

    /**
     * আজকের লাইন — ডাকার ক্রমে (VIP → বয়স্ক → সাধারণ, তারপর নম্বর)।
     *
     * @return Collection<int, QueueTicket>
     */
    public function waiting(int $branchId): Collection
    {
        return $this->today($branchId)->whereIn('state', QueueTicket::OPEN)
            ->orderByRaw("CASE priority WHEN 'vip' THEN 0 WHEN 'elder' THEN 1 ELSE 2 END")
            ->orderBy('number')->get();
    }

    /**
     * পর্দার মাথার সংখ্যা — অপেক্ষায়, চলছে, শেষ, চলে গেছেন, গড় অপেক্ষা (মিনিট)।
     *
     * @return array{waiting: int, serving: int, done: int, left: int, avg_wait: int|null}
     */
    public function stats(int $branchId): array
    {
        $counts = $this->today($branchId)->selectRaw('state, COUNT(*) AS n')->groupBy('state')->pluck('n', 'state');
        $waits = $this->today($branchId)->whereNotNull('serving_at')->get(['created_at', 'serving_at'])
            ->map(fn (QueueTicket $t) => (int) $t->created_at?->diffInMinutes($t->serving_at, true));

        return [
            'waiting' => (int) ($counts[QueueTicket::WAITING] ?? 0) + (int) ($counts[QueueTicket::CALLED] ?? 0),
            'serving' => (int) ($counts[QueueTicket::SERVING] ?? 0),
            'done' => (int) ($counts[QueueTicket::DONE] ?? 0),
            'left' => (int) ($counts[QueueTicket::LEFT] ?? 0),
            'avg_wait' => $waits->isEmpty() ? null : (int) round($waits->avg()),
        ];
    }

    /** সামনে যাঁরা আছেন তাঁদের আনুমানিক অপেক্ষা নতুন করে — প্রতিটা বদলের পর */
    public function refreshEtas(int $branchId): void
    {
        $avg = $this->averageMinutes($branchId);
        $busy = (int) $this->today($branchId)->where('state', QueueTicket::SERVING)->count();
        $chairs = max(1, $busy, (int) $this->settings->get('beauty.queue_chairs', 1));

        // ⓘ খালি চেয়ার থাকলে প্রথমজন ০ মিনিট; তারপর প্রতি "চেয়ার-ভর্তি সারি"তে এক গড়-সেবার ভাগ
        foreach ($this->waiting($branchId)->values() as $i => $ticket) {
            $eta = (int) ceil(max(0, $i + $busy - $chairs + 1) * $avg / $chairs);
            if ((int) $ticket->eta_min !== $eta) {
                $ticket->forceFill(['eta_min' => $eta])->saveQuietly();
            }
        }
    }

    private function averageMinutes(int $branchId): int
    {
        $done = $this->today($branchId)->where('state', QueueTicket::DONE)->whereNotNull('serving_at')->whereNotNull('done_at')
            ->get(['serving_at', 'done_at'])->map(fn (QueueTicket $t) => (int) $t->serving_at?->diffInMinutes($t->done_at, true));

        return $done->count() >= 3 ? max(5, (int) round($done->avg())) : max(5, (int) $this->settings->get('beauty.queue_avg_min', 20));
    }

    /** @return \Illuminate\Database\Eloquent\Builder<QueueTicket> */
    private function today(int $branchId)
    {
        return QueueTicket::query()->withoutGlobalScope('user-branch')->where('branch_id', $branchId)->whereDate('day', today());
    }

    /** @param list<string> $states */
    private function expect(QueueTicket $ticket, array $states): void
    {
        if (! in_array($ticket->state, $states, true)) {
            throw ValidationException::withMessages(['state' => __('beauty::foh.queue.wrong_state', ['token' => $ticket->token()])]);
        }
    }

    private function station(?string $station): ?string
    {
        return filled($station) ? mb_substr(trim((string) $station), 0, 40) : null;
    }

    private function phone(mixed $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        return strlen($digits) >= 10 ? substr($digits, -11) : null;
    }
}
