<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Models\Approval;
use App\Models\User;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Services\Connect\Webhooks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * এন্ট্রি রাখা, জমা আর সিদ্ধান্ত — সেলস ইন্টেলিজেন্স ধাপ ৩ (পরিকল্পনা §৪–৫; মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ── পথ ──────────────────────────────────────────────────────────────
 * খসড়া → জমা → (ইঞ্জিনের ধাপ / যাচাইকারী) → অনুমোদিত · সংশোধনে ফেরত · বাতিল (ফেরত আর বাতিলে কারণ লাগে)
 *
 * ── অনুমোদন ABOS-এর নিজের ইঞ্জিনে (পরিকল্পনা §৫) ───────────────────
 * জমায় [[ApprovalEngine::request()]]। ছক থাকলে ইনবক্সে যায়, সিদ্ধান্ত ফেরে [[decided()]]-এ (শ্রোতা)।
 * ⛔ ছক না থাকলে (`null`) **নিজে পাশ নয়** — মালিক, ২৬ সেপ্টেম্বর ২০২৬: টাকার কাগজে স্বয়ংক্রিয় অনুমোদন নেই। এন্ট্রি
 *    "জমা" থেকে যায়, আর `sales_intel.entry.approve` চাবির মানুষ [[decide()]]-এ সিদ্ধান্ত দেন (AM-এর দৈনিক যাচাই)।
 * ⛔ যিনি বানালেন তিনি নিজের এন্ট্রিতে সিদ্ধান্ত দেন না।
 *
 * ⛔ জমার পরে চুপচাপ বদল নয় — কেবল খসড়া বা সংশোধনে ফেরত এন্ট্রি বদলায় ([[Entry::isEditable()]])।
 */
final class EntryService
{
    public const MODULE = 'sales_intel';

    public const ACTION = 'entry';

    /** আদায়ের পথ — নগদ, ব্যাংক, মোবাইল ব্যাংকিং (বিকাশ/নগদ), চেক */
    public const METHODS = ['cash', 'bank', 'mfs', 'cheque'];

    public function __construct(
        private readonly EntryRules $rules,
        private readonly ApprovalEngine $engine,
    ) {}

    /**
     * খসড়া রাখা (নতুন বা বদল)।
     *
     * @param  array{kind: string, mode: string, entry_date: string, distributor_id: int, sr_member_id?: int|null, route_id?: int|null, outlet_id?: int|null,
     *               source: string, reference?: string|null, note?: string|null, outlet_count?: int|null,
     *               gross?: string|null, return?: string|null, discount?: string|null,
     *               lines?: list<array{product_id: int, qty: string|int|float, qty_returned?: string|int|float|null, qty_free?: string|int|float|null, rate: string|int|float, outlet_id?: int|null}>}  $data
     */
    public function save(array $data, User $by, ?Entry $entry = null): Entry
    {
        $kind = $data['kind'];
        $mode = $data['mode'];

        if ($entry !== null && ! $entry->isEditable()) {
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.entry_locked')]);
        }
        if (! in_array($kind, Entry::KINDS, true) || ! in_array($data['source'], Entry::SOURCES, true)) {
            throw ValidationException::withMessages(['kind' => __('sales_intel::message.entry_kind_unknown')]);
        }
        if (! $this->rules->allows($kind, $mode)) {
            throw ValidationException::withMessages(['mode' => __('sales_intel::message.entry_mode_closed')]);
        }
        if ($this->rules->mixesModes($kind, $mode, (int) $data['distributor_id'], $data['entry_date'], $entry?->id)) {
            throw ValidationException::withMessages(['mode' => __('sales_intel::message.entry_modes_mixed')]);
        }

        if ($kind === 'collection' && ! in_array($data['method'] ?? null, self::METHODS, true)) {
            throw ValidationException::withMessages(['method' => __('sales_intel::message.collection_method_needed')]);
        }

        try {
            $sums = match (true) {
                $mode === 'value' && $kind === 'collection' => EntryCalculator::byValue($data['gross'] ?? '0'),
                $mode === 'value' => EntryCalculator::byValue($data['gross'] ?? '0', $data['return'] ?? '0', $data['discount'] ?? '0'),
                $kind === 'delivery' => EntryCalculator::byDelivery($data['lines'] ?? []),
                $kind === 'return' => EntryCalculator::byReturn($data['lines'] ?? []),
                default => EntryCalculator::byProduct($data['lines'] ?? [], $data['discount'] ?? '0'),
            };
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['lines' => __('sales_intel::message.entry_numbers_wrong', ['why' => $e->getMessage()])]);
        }

        return DB::transaction(function () use ($data, $by, $entry, $mode, $sums): Entry {
            $entry ??= new Entry;
            // ⓘ কেবল মাথার ঘর — টাকা, সারি, পথ নিচে নিজে বসে; Eloquent কড়া, অজানা চাবি নিলে থামে
            $entry->fill(\Illuminate\Support\Arr::only($data, $entry->getFillable()));
            $entry->entry_date = Carbon::parse($data['entry_date']);
            $entry->forceFill([
                'status' => 'draft',
                'gross_amount' => $sums['gross'],
                'return_amount' => $sums['return'],
                'discount_amount' => $sums['discount'],
                'net_amount' => $sums['net'],
                'created_by' => $entry->exists ? $entry->getAttribute('created_by') : $by->id,
                // ⓘ আদায়: কীভাবে, কোন ব্যাংক; লেখা মাত্র "দাবি" — Finance মেলালে তবে গোনা ([[match()]])
                'method' => $data['kind'] === 'collection' ? $data['method'] : null,
                'bank_name' => $data['kind'] === 'collection' ? ($data['bank_name'] ?? null) : null,
                'match_status' => $data['kind'] === 'collection' ? 'claimed' : null,
                'matched_by' => null,
                'matched_at' => null,
            ])->save();

            $entry->lines()->delete();

            if ($mode === 'product') {
                foreach (array_values($data['lines'] ?? []) as $i => $line) {
                    $entry->lines()->create([
                        'product_id' => (int) $line['product_id'],
                        'outlet_id' => $line['outlet_id'] ?? null,
                        'rate' => (string) $line['rate'],
                        'qty' => (string) $line['qty'],
                        'qty_reached' => isset($line['qty_reached']) ? (string) $line['qty_reached'] : null,
                        'reason' => $line['reason'] ?? null,
                        'qty_returned' => (string) ($line['qty_returned'] ?? '0'),
                        'qty_free' => (string) ($line['qty_free'] ?? '0'),
                        'amount' => $sums['lines'][$i],
                        'line_no' => $i + 1,
                    ]);
                }
            }

            return $entry->refresh();
        });
    }

    /** জমা — ইঞ্জিনে অনুরোধ; ছক না থাকলে "জমা" থেকে যায়, যাচাইকারীর অপেক্ষায় */
    public function submit(Entry $entry, User $by): Entry
    {
        if (! $entry->isEditable()) {
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.entry_locked')]);
        }

        return DB::transaction(function () use ($entry, $by): Entry {
            $entry->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'decision_note' => null])->save();

            $this->engine->request(
                $entry,
                self::MODULE,
                self::ACTION,
                (string) $entry->net_amount,
                reason: __('sales_intel::message.entry_request', ['kind' => __('sales_intel::message.entry_kind.'.$entry->kind), 'date' => $entry->entry_date->format('d-m-Y')]),
                userId: (int) ($entry->getAttribute('created_by') ?? $by->id),
                matchOn: ['kind' => $entry->kind, 'mode' => $entry->mode, 'amount' => (string) $entry->net_amount],
            );

            return $entry->refresh();
        });
    }

    /**
     * যাচাইকারীর সিদ্ধান্ত — ইঞ্জিনের ছক না থাকলে (AM-এর দৈনিক যাচাই)।
     *
     * @param  'approved'|'returned'|'rejected'  $outcome
     */
    public function decide(Entry $entry, User $by, string $outcome, ?string $note = null): Entry
    {
        if (! $by->can('sales_intel.entry.approve')) {
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.entry_no_key')]);
        }
        if ((int) $entry->getAttribute('created_by') === (int) $by->id) {
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.entry_own')]);
        }
        if ($entry->status !== 'submitted') {
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.entry_not_waiting')]);
        }
        if ($this->openRequest($entry) !== null) {
            // ⓘ ছক আছে — সিদ্ধান্ত ইনবক্সে, এখানে নয় (দুই জায়গায় সিদ্ধান্ত মানে দুই রকম সত্য)
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.entry_in_inbox')]);
        }
        if (! in_array($outcome, ['approved', 'returned', 'rejected'], true)) {
            throw new InvalidArgumentException("unknown outcome {$outcome}");
        }
        if ($outcome !== 'approved' && trim((string) $note) === '') {
            throw ValidationException::withMessages(['decision_note' => __('sales_intel::message.entry_reason_needed')]);
        }

        $entry->forceFill(['status' => $outcome, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        // ⭐ বাইরের সফটওয়্যারের পাঠানো হলে তাদের খবর ("entry.decided"; নমুনা v6-এর পর্দা ২৭)
        app(Webhooks::class)->decided($entry);

        return $entry;
    }

    /** ইঞ্জিনের শেষ সিদ্ধান্ত এন্ট্রিতে বসানো ([[MoveTheEntryOnItsDecision]] শ্রোতা থেকে) */
    public function decided(Approval $approval): void
    {
        $entry = Entry::query()->find((int) $approval->approvable_id);

        if ($entry === null || $entry->status !== 'submitted') {
            return;
        }

        $status = match ((string) $approval->status) {
            Approval::APPROVED => 'approved',
            Approval::REJECTED => 'rejected',
            Approval::RETURNED => 'returned',
            default => null,
        };

        if ($status !== null) {
            $entry->forceFill(['status' => $status, 'decided_at' => now()])->save();
            // ⭐ বাইরের সফটওয়্যারের পাঠানো হলে তাদের খবর ("entry.decided"; নমুনা v6-এর পর্দা ২৭)
            app(Webhooks::class)->decided($entry);
        }
    }

    /**
     * আদায় ব্যাংকের সাথে মেলানো — Finance (`sales_intel.collection.match`); পরিকল্পনা §৪.৪, নমুনা v3-এর পর্দা ৯।
     * ⓘ "মিলেছে" হলে তবেই আদায় গোনা হয় ([[SalesIntelBoard::monthTotals()]])। "মেলেনি"-তে কারণ লাগে।
     * ⛔ যিনি আদায় লিখলেন তিনি নিজে মেলান না।
     */
    public function match(Entry $entry, User $by, bool $matched, ?string $note = null): Entry
    {
        if ($entry->kind !== 'collection') {
            throw new InvalidArgumentException('only a collection is matched with the bank');
        }
        if (! $by->can('sales_intel.collection.match')) {
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.match_no_key')]);
        }
        if ((int) $entry->getAttribute('created_by') === (int) $by->id) {
            throw ValidationException::withMessages(['entry' => __('sales_intel::message.entry_own')]);
        }
        if (! $matched && trim((string) $note) === '') {
            throw ValidationException::withMessages(['decision_note' => __('sales_intel::message.entry_reason_needed')]);
        }

        $entry->forceFill([
            'match_status' => $matched ? 'matched' : 'unmatched',
            'matched_by' => $by->id,
            'matched_at' => now(),
            'decision_note' => $matched ? $entry->getAttribute('decision_note') : $note,
        ])->save();

        return $entry;
    }

    private function openRequest(Entry $entry): ?Approval
    {
        return Approval::query()
            ->where('approvable_type', $entry->getMorphClass())
            ->where('approvable_id', $entry->id)
            ->where('module', self::MODULE)
            ->where('action', self::ACTION)
            ->where('status', Approval::PENDING)
            ->first();
    }
}
