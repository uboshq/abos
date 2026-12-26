<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\PartyRegistry;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\IssuedNumber;
use App\Modules\Accounts\Models\Account;
use App\Core\Contracts\NoteTarget;
use App\Modules\Accounts\Models\Note;
use App\Modules\Accounts\Models\NoteLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ডেবিট ও ক্রেডিট নোট — মানচিত্র §৭।
 *
 * ── ⚠️ হিসাবের দিকটা ফেরতের কাগজের হুবহু, কেবল মাল ছাড়া ────────────
 * ইচ্ছাকৃতভাবে: বিক্রয় ফেরত আর ক্রেডিট নোট বইয়ে একই জিনিস বলে — গ্রাহকের
 * কাছে আমাদের পাওনা কমল। ⓘ পার্থক্য কেবল গুদামে, আর নোটে গুদাম ছোঁয়া
 * হয় না। ⛔ দুইটা আলাদা হিসাবের ছক বানালে একই ঘটনা দুই খাতে বসত, আর
 * বছর শেষে "বিক্রয় ফেরত" সংখ্যাটা অর্ধেক সত্য বলত।
 */
final class NoteService
{
    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly PostingEngine $posting,
        private readonly NoteAccounts $accounts,
    ) {}

    /**
     * খসড়া নোট — বইয়ে কিছুই যায় না।
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Note
    {
        // ⭐ সারির নোট — নকশা v5 (২৩ নভেম্বর ২০২৬); একটা অঙ্কের পুরনো পথ (API, পুরনো পরীক্ষা) নিচে আগের মতো
        if (is_array($data['lines'] ?? null)) {
            return $this->createWithLines($data);
        }

        $direction = (string) $data['direction'];

        $this->assertDirection($direction);
        [$kind, $controlId, $otherId] = $this->resolve($direction, $data);

        $amount = $this->money($data['amount'] ?? '0');
        $tax = $this->money($data['tax_amount'] ?? '0');

        // ⭐ বিপরীতের বিল যাচাই, আর ভ্যাট খালি হলে বিলের হারে (বিক্রয় পরিকল্পনা §৬, ৬ অক্টোবর ২০২৬)
        $target = $this->target($kind, $data);

        if ($target !== null) {
            $rate = $target->noteTaxRate();
            $typed = trim((string) ($data['tax_amount'] ?? ''));

            if ($typed === '' && bccomp($rate, '0', 6) > 0) {
                $tax = $this->round2(bcmul($amount, $rate, 6));
            } elseif (bccomp($tax, bcadd($this->round2(bcmul($amount, $rate, 6)), '0.01', 4), 4) > 0) {
                throw ValidationException::withMessages(['tax_amount' => __('accounts::note.tax_over_rate', [
                    'rate' => rtrim(rtrim(bcmul($rate, '100', 2), '0'), '.'),
                    'no' => $target->noteTargetNumber(),
                ])]);
            }

            $this->assertRoom($data['direction'] ?? '', $target, bcadd($amount, $tax, 4));
            $data['against_type'] = $target->noteTargetType();
            $data['against_id'] = (int) $target->getKey();
            $data['against_no'] = $target->noteTargetNumber();
        } else {
            /*
             * ⛔ বাঁধন কেবল খুঁজে পাওয়া বিল থেকে — ডাকনেওয়ালার পাঠানো `against_type`/`against_id` নয় (fe, ২৫ অক্টোবর ২০২৬)। ⓘ নোট এখন
             * বাঁধা বিলের বাকি কমায় ([[SalesInvoice::notedAmount()]]); বানানো আইডি দিয়ে অন্য কারো বিলের বাকি কমানো যেত। বিল না মিললে
             * `against_no`-এর লেখা কেবল রেফারেন্স (গ্রাহক নয় এমন পক্ষে), কিছুতে বাঁধা নয়।
             */
            $data['against_type'] = null;
            $data['against_id'] = null;
        }

        // ⓘ ভ্যাট কেবল কেনা-বেচার পক্ষে (গ্রাহক, সরবরাহকারী) — সেবাদাতা আর ব্যক্তির সমন্বয়ে ভ্যাটের খাত নেই
        if (bccomp($tax, '0', 4) > 0 && ! in_array($kind, [Note::KIND_CUSTOMER, Note::KIND_SUPPLIER], true)) {
            throw ValidationException::withMessages(['tax_amount' => __('accounts::note.tax_only_trade')]);
        }

        if (bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('accounts::note.amount_must_be_positive'),
            ]);
        }

        return DB::transaction(function () use ($data, $direction, $amount, $tax, $kind, $controlId, $otherId) {
            /*
             * ⚠️ নম্বরটা লেনদেনের **ভিতরে** নেওয়া হয় — বাইরে নিলে সেভ
             * ভেঙে গেলে নম্বরটা পুড়ে যেত, আর ক্রমে একটা ফাঁক থাকত যার
             * কোনো ব্যাখ্যা নেই ([[NumberSeriesEngine::next()]])।
             */
            $documentNo = $this->numbers->next($direction === Note::CREDIT ? 'CN' : 'DN');

            $note = Note::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $documentNo,
                'trx_date' => $data['trx_date'],
                'direction' => $direction,
                'note_type' => $direction === Note::CREDIT ? Note::TYPE_CN : ($kind === Note::KIND_CUSTOMER ? Note::TYPE_CDN : Note::TYPE_DN),
                'party_type' => Note::KINDS[$kind],
                'party_id' => (int) $data['party_id'],
                'party_kind' => $kind,
                'control_account_id' => $controlId,
                'other_account_id' => $otherId,
                'against_type' => ($data['against_type'] ?? '') ?: null,
                'against_id' => ($data['against_id'] ?? null) ?: null,
                'against_no' => ($data['against_no'] ?? '') ?: null,
                'amount' => $amount,
                'tax_amount' => $tax,
                'total' => bcadd($amount, $tax, 4),
                'reason' => $data['reason'],
                'narration' => ($data['narration'] ?? '') ?: null,
                'status' => DocumentStatus::DRAFT,
                'created_by' => auth()->id(),
            ]);

            IssuedNumber::query()
                ->where('document_no', $documentNo)
                ->whereNull('source_id')
                ->update(['source_type' => $note->sourceType(), 'source_id' => $note->id]);

            return $note;
        });
    }

    /**
     * ⭐ পক্ষের ধরন আর দুই খাত — মালিক, ৩ অক্টোবর ২০২৬: *"সব পক্ষেই ডেবিট ক্রেডিট হয়, দুই পক্ষেরই লাগে"*।
     *
     * ⓘ ধরন না দিলে আগের নিয়ম — ক্রেডিট গ্রাহকের, ডেবিট সরবরাহকারীর (পুরনো ফর্ম আর API)। পক্ষটা সত্যিই ঐ ধরনের
     * আর এই কোম্পানির ([[NoteAccounts::kindMatches()]]); খাত না দিলে একমাত্র চলতি খাতটা, একাধিক হলে বাছতে বলে।
     * ⛔ তালিকার বাইরের খাত কখনো নয় — ফর্ম এড়িয়ে পাঠালেও।
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: int, 2: int}
     */
    private function resolve(string $direction, array $data): array
    {
        $kind = (string) ($data['party_kind'] ?? '');

        if ($kind === '') {
            $kind = $direction === Note::CREDIT ? Note::KIND_CUSTOMER : Note::KIND_SUPPLIER;
        }

        $partyId = (int) ($data['party_id'] ?? 0);

        if (! array_key_exists($kind, Note::KINDS) || ! $this->accounts->kindMatches($kind, $partyId)
            || (filled($data['party_type'] ?? null) && $data['party_type'] !== Note::KINDS[$kind])) {
            throw ValidationException::withMessages(['party_id' => __('accounts::note.party_not_found')]);
        }

        $controls = $this->accounts->controls($kind, $partyId);

        if ($controls->isEmpty()) {
            throw ValidationException::withMessages(['control_account_id' => __('accounts::note.control_none')]);
        }

        $controlId = (int) ($data['control_account_id'] ?? 0) ?: (int) $this->accounts->defaultControl($kind, $partyId);

        if ($controlId === 0) {
            throw ValidationException::withMessages(['control_account_id' => __('accounts::note.control_choose')]);
        }

        if (! $controls->contains('id', $controlId)) {
            throw ValidationException::withMessages(['control_account_id' => __('accounts::note.account_not_allowed')]);
        }

        $otherId = (int) ($data['other_account_id'] ?? 0)
            ?: (in_array($kind, [Note::KIND_CUSTOMER, Note::KIND_SUPPLIER], true) ? (int) $this->accounts->defaultOther($kind, $direction, $partyId) : 0);

        if ($otherId === 0) {
            throw ValidationException::withMessages(['other_account_id' => __('accounts::note.other_choose')]);
        }

        if (! $this->accounts->others($kind, $direction)->contains('id', $otherId)) {
            throw ValidationException::withMessages(['other_account_id' => __('accounts::note.account_not_allowed')]);
        }

        return [$kind, $controlId, $otherId];
    }

    /**
     * ⭐ নোটটা বইয়ে বসে।
     *
     * ── দুই দিকের দুই দাখিলা ────────────────────────────────────────
     * **ক্রেডিট নোট** (গ্রাহককে):
     *   Dr বিক্রয় ফেরত ৪১১০ · Dr ভ্যাট ২১২০ / Cr প্রাপ্য ১১১০ (গ্রাহক)
     *
     * **ডেবিট নোট** (সরবরাহকারীকে):
     *   Dr প্রদেয় ২১১১ (সরবরাহকারী) / Cr ক্রয়ের দামের ফারাক ৫১৫০ · Cr ভ্যাট ২১২০
     *
     * ⓘ দুইটাই ঐ মডিউলের ফেরতের কাগজ যা করে তার হুবহু — কেবল মালের
     * সারিগুলো নেই, কারণ মাল নড়েনি।
     */
    /**
     * @param  bool  $signedOnItsList  ⭐ সই আগেই পড়েছে নোটের তালিকায় — ড্যামেজ পাস (DMP), একটা সইয়ে সব পার্টির নোট
     *                                ([[DamagePassService::post()]]; মালিক, ২৫ ডিসেম্বর ২০২৬)। ⛔ অন্য কেউ এটা `true` পাঠায় না।
     */
    public function confirm(Note $note, bool $signedOnItsList = false): Note
    {
        if (! $note->isDraft()) {
            throw ValidationException::withMessages([
                'status' => __('accounts::note.only_a_draft_can_be_confirmed'),
            ]);
        }

        /*
         * ⭐ সই — গ১, Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬ ([[AccountsSignature]])।
         *
         * ⛔ আগে নোট সই ছাড়াই খাতায় বসত: গ্রাহকের পাওনা কমানো বা সরবরাহকারীর দেনা কমানো — টাকা নড়ে, অথচ ভাউচারের
         * সইয়ের নিয়ম এখানে পৌঁছাত না। ⓘ থামলে নোটটা খসড়াই থাকে; শেষ সই পড়লে
         * [[FinishTheAccountsPaperOnTheLastSignature]] এই মেথডটাই আবার ডাকে, আর তখন সই পাওয়া বলে এগোয়।
         */
        // ⛔ সই চাওয়ার আগেই জায়গা আবার মাপা — খসড়ার পরে অন্য ফেরত বা নোট বসে থাকতে পারে; মালিকের সইয়ের পরে থামা নয়
        $this->assertLinesStillFit($note);

        if (! $signedOnItsList && $this->waitsForASignature($note)) {
            return $note;
        }

        return DB::transaction(function () use ($note) {
            /*
             * ⛔ সারি তালা দিয়ে অবস্থা আবার পড়া — Accounts-Finance অডিট ম২, ৪ অক্টোবর ২০২৬। ⚠️ একসাথে "বাতিল" আর
             * "পাকা" হলে দুটোই খসড়া দেখত: খাতায় বসত, অথচ কাগজ "বাতিল"। ⓘ দ্বিতীয়জন অপেক্ষা করে আসল অবস্থা দেখেন।
             */
            if ($this->lockedStatus($note) !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => __('accounts::note.only_a_draft_can_be_confirmed'),
                ]);
            }

            // ⭐ খসড়ার পরে বিলে ফেরত বা আরেকটা ক্রেডিট বসে থাকতে পারে — পাকা করার সময় আবার মাপা
            $target = null;

            if (filled($note->against_no)) {
                $target = $this->findTarget((string) $note->against_no, (string) $note->party_type, (int) $note->party_id);

                if ($target !== null) {
                    $this->assertRoom((string) $note->direction, $target, $note->grandTotal(), (int) $note->id);
                }
            }

            $hasLines = $note->lines()->exists();

            /*
             * ⭐ "মাল ফেরত" সারির ফেরতের কাগজ — আগে, একই লেনদেনে (নকশা v5)। ⛔ ঐ সারির টাকা আর মাল ফেরতের কাগজ তোলে; নোটের দাখিলায়
             * ঐ সারি নেই ([[NotePosting]]), তাই টাকা দুবার ওঠে না।
             */
            if ($hasLines) {
                $this->assertLinesStillFit($note);
                $this->returnTheGoods($note, $target);
            }

            // ⭐ সরবরাহকারীর ডেবিট নোট — দামের ছাড় মজুদের স্তরেও, খাতার Cr ১১২০ ঠিক ততটা (মজুদ-মূল্য = খাতা)
            if ($hasLines && $note->type() === Note::TYPE_DN) {
                $this->revalueTheStock($note, $target, -1, $note->trx_date->toDateString());
            }

            $lines = $hasLines
                ? app(NotePosting::class)->lines($note, $this->accounts->of($note)['control'])
                : $this->lines($note);

            // ⓘ কেবল ফেরতের সারি থাকলে নোটের নিজের দাখিলা নেই — ফেরতের কাগজই সব তুলেছে
            if ($lines !== []) {
                $this->posting->post(
                    sourceType: $note->sourceType(),
                    sourceId: $note->id,
                    trxDate: $note->trx_date,
                    lines: $lines,
                    documentNo: $note->document_no,
                    branchId: $note->branch_id,
                );
            }

            $note->forceFill([
                'status' => DocumentStatus::CONFIRMED,
                'confirmed_by' => auth()->id(),
                'confirmed_at' => Carbon::now(),
            ])->save();

            return $note->refresh();
        });
    }

    /**
     * বাতিল — বসে যাওয়া দাখিলা ফিরিয়ে নেওয়া হয়।
     *
     * ⚠️ কারণ বাধ্যতামূলক: কারণ ছাড়া বাতিল করা কাগজ পরে কেউ ব্যাখ্যা
     * করতে পারে না, আর নোট এমনিতেই একটা ব্যাখ্যার কাগজ।
     */
    /**
     * @param  string|null  $paperNo  উল্টো সারির কাগজ-নম্বর — উল্টো কাগজ (REV-…) হলে তারটা ([[AccountsReversalService]])
     */
    public function cancel(Note $note, string $reason, ?string $paperNo = null): Note
    {
        if ($note->isCancelled()) {
            return $note;
        }

        return DB::transaction(function () use ($note, $reason, $paperNo) {
            // ⛔ আসল অবস্থা, তালা দিয়ে (ম২) — মাঝে পাকা হলে দাখিলা ফেরাতেই হবে, আর দুইবার বাতিলে দুইবার উল্টানো নয়
            $status = $this->lockedStatus($note);

            if ($status === DocumentStatus::CANCELLED) {
                return $note->refresh();
            }

            $note->status = $status;

            /*
             * ⓘ ফেরানোর তারিখ **আজ**, কাগজের তারিখ নয় — বন্ধ হয়ে যাওয়া
             * মাসে ফিরিয়ে নিলে ঐ মাসের বন্ধ করা হিসাব বদলে যেত।
             */
            /*
             * ⭐ নোটের ফেরতের কাগজও ফেরে — মাল আর খাতা দুটোই (নকশা v5)। ⓘ নোটের নিজের দাখিলা না থাকলে (কেবল ফেরতের সারি)
             * উল্টানোর কিছু নেই।
             */
            if ($note->isConfirmed()) {
                $this->cancelTheReturns($note, $reason);
                $this->restoreTheStock($note, $reason);
            }

            if ($note->isConfirmed() && \App\Models\LedgerEntry::query()->where('source_type', $note->sourceType())->where('source_id', $note->id)->exists()) {
                $this->posting->reverse(
                    sourceType: $note->sourceType(),
                    sourceId: $note->id,
                    reversalDate: Carbon::today(),
                    reason: $reason,
                    documentNo: $paperNo,
                );
            }

            $note->forceFill([
                'status' => DocumentStatus::CANCELLED,
                'cancel_reason' => $reason,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => Carbon::now(),
            ])->save();

            return $note->refresh();
        });
    }

    /**
     * ⭐ সারির নোট — ক্রেডিট নোট, গ্রাহকের ডেবিট নোট, সরবরাহকারীর ডেবিট নোট (মালিকের নকশা v5, ২৩ নভেম্বর ২০২৬)।
     *
     * ⓘ খসড়া — খাতায় কিছুই যায় না। সারির যাচাই [[NoteLineBuilder]]-এ; ভাগ থেকেই দিক আর পক্ষের ধরনের তালিকা ([[Note::TYPE_KINDS]])।
     * ⛔ নোটের `amount/tax_amount/total` কেবল নোটের নিজের সারির — "মাল ফেরত" সারি ফেরতের কাগজের ভাগ (`returned_total`)।
     *
     * @param  array<string, mixed>  $data
     */
    private function createWithLines(array $data): Note
    {
        $type = (string) ($data['note_type'] ?? '');

        if (! array_key_exists($type, Note::TYPES)) {
            throw ValidationException::withMessages(['note_type' => __('accounts::note.unknown_direction')]);
        }

        $direction = Note::TYPES[$type];
        $kind = (string) ($data['party_kind'] ?? '') ?: Note::TYPE_KINDS[$type][0];

        if (! in_array($kind, Note::TYPE_KINDS[$type], true)) {
            throw ValidationException::withMessages(['party_kind' => __('accounts::note.party_not_found')]);
        }

        $data['direction'] = $direction;
        $data['party_kind'] = $kind;

        [$kind, $controlId] = $this->resolveControl($kind, $data);

        $target = $this->target($kind, $data);
        $supplierNote = $type === Note::TYPE_DN && filled($data['supplier_note_no'] ?? null) && filled($data['supplier_note_date'] ?? null);
        $built = app(NoteLineBuilder::class)->build($type, $kind, $target, (array) $data['lines'], $supplierNote, null);

        if ($target !== null) {
            $this->assertRoom($direction, $target, bcadd($built['total'], $built['returned'], 4));
        }

        return DB::transaction(function () use ($data, $type, $direction, $kind, $controlId, $built, $target, $supplierNote) {
            $documentNo = $this->numbers->next($direction === Note::CREDIT ? 'CN' : 'DN');

            $note = Note::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $documentNo,
                'trx_date' => $data['trx_date'] ?? Carbon::today()->toDateString(),
                'direction' => $direction,
                'note_type' => $type,
                'party_type' => Note::KINDS[$kind],
                'party_id' => (int) $data['party_id'],
                'party_kind' => $kind,
                'control_account_id' => $controlId,
                'other_account_id' => $built['first_account_id'] ?? ($built['lines'][0]['account_id'] ?? null),
                'against_type' => $target?->noteTargetType(),
                'against_id' => $target === null ? null : (int) $target->getKey(),
                'against_no' => $target?->noteTargetNumber() ?? (trim((string) ($data['against_no'] ?? '')) ?: null),
                'supplier_note_no' => $supplierNote ? trim((string) $data['supplier_note_no']) : null,
                'supplier_note_date' => $supplierNote ? $data['supplier_note_date'] : null,
                'amount' => $built['amount'],
                'tax_amount' => $built['tax'],
                'total' => $built['total'],
                'returned_total' => $built['returned'],
                'reason' => in_array($data['reason'] ?? null, Note::REASONS, true) ? $data['reason'] : 'other',
                'narration' => trim((string) ($data['narration'] ?? '')) ?: null,
                'status' => DocumentStatus::DRAFT,
                'created_by' => auth()->id(),
            ]);

            foreach ($built['lines'] as $line) {
                $note->lines()->create([...$line, 'company_id' => $note->company_id]);
            }

            IssuedNumber::query()
                ->where('document_no', $documentNo)
                ->whereNull('source_id')
                ->update(['source_type' => $note->sourceType(), 'source_id' => $note->id]);

            return $note->load('lines');
        });
    }

    /**
     * পক্ষটা সত্যিই এই ধরনের আর এই কোম্পানির; পক্ষের খাত — [[resolve()]]-এর প্রথম অর্ধেক।
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: int}
     */
    private function resolveControl(string $kind, array $data): array
    {
        $partyId = (int) ($data['party_id'] ?? 0);

        if (! $this->accounts->kindMatches($kind, $partyId)) {
            throw ValidationException::withMessages(['party_id' => __('accounts::note.party_not_found')]);
        }

        $controls = $this->accounts->controls($kind, $partyId);

        if ($controls->isEmpty()) {
            throw ValidationException::withMessages(['control_account_id' => __('accounts::note.control_none')]);
        }

        $controlId = (int) ($data['control_account_id'] ?? 0) ?: (int) $this->accounts->defaultControl($kind, $partyId);

        if ($controlId === 0 || ! $controls->contains('id', $controlId)) {
            throw ValidationException::withMessages(['control_account_id' => __('accounts::note.control_choose')]);
        }

        return [$kind, $controlId];
    }

    /** ⭐ ক্রেডিট নোটের সই — মালিকের ছাড়ের ছক (প্রতিটা কোম্পানিতে বসানো, OwnerSignsDiscounts) */
    public const DISCOUNT_MODULE = 'sales';

    public const DISCOUNT_ACTION = 'discount';

    /**
     * ⭐ কার সই লাগবে — ক্রেডিট নোট মালিকের ছাড়ের ছকে, বাকি নোট হিসাবের নোটের ছকে (নকশা v5)।
     *
     * ⛔ ক্রেডিট নোট গ্রাহককে ছাড় — মালিকের নিয়ম (১ অক্টোবর ২০২৬): *"বিলে কোনো ছাড় মালিকের অনুমতি ছাড়া দিতে পারবে না"*;
     * সীমা নেই, আর ছক না থাকলে ছাড় যায় না (fail-closed)। ⓘ অঙ্ক = নোট + ফেরতের ভাগ — মালিক পুরো সিদ্ধান্তে সই দেন।
     * ⓘ সই পড়লে [[FinishTheAccountsPaperOnTheLastSignature]] এই নোটটাই পাকা করে। পুরনো এক-অঙ্কের নোট আগের পথে।
     */
    private function waitsForASignature(Note $note): bool
    {
        if ($note->type() !== Note::TYPE_CN || ! $note->lines()->exists()) {
            return app(AccountsSignature::class)->holds($note, AccountsSignature::NOTE,
                bcadd((string) $note->amount, (string) ($note->tax_amount ?? '0'), 4), $note->narration);
        }

        $amount = $note->grandTotal();
        $engine = app(\App\Core\Engines\Approval\ApprovalEngine::class);

        // ⓘ কোম্পানি অনুমোদন বন্ধ রাখলে নোট সই ছাড়াই পাকা ([[ApprovalEngine::isSwitchedOff()]])
        if ($engine->latestFor($note, self::DISCOUNT_ACTION) === null && $engine->isSwitchedOff(self::DISCOUNT_MODULE, self::DISCOUNT_ACTION)) {
            return false;
        }
        if ($engine->latestFor($note, self::DISCOUNT_ACTION) === null
            && $engine->firstSigner(self::DISCOUNT_MODULE, self::DISCOUNT_ACTION, $amount, class_basename(Note::class)) === null) {
            throw ValidationException::withMessages(['status' => __('accounts::note.discount_no_signer')]);
        }

        return app(\App\Core\Engines\Approval\DocumentApproval::class)
            ->stopping($note, self::DISCOUNT_MODULE, self::DISCOUNT_ACTION, $amount, $note->narration) !== null;
    }

    /**
     * ⭐ "মাল ফেরত" সারিগুলোর ফেরতের কাগজ — বিলের মডেল বানায় আর পাকা করে ([[\App\Core\Contracts\ReturnsGoodsForNotes]])।
     *
     * ⓘ ফেরতের কাগজ যে অঙ্কে তুলল, নোটের সারিও সেই অঙ্কে বসে — পর্দা, ছাপা আর খাতা একই কথা বলে।
     */
    private function returnTheGoods(Note $note, ?NoteTarget $target): void
    {
        $moved = $note->lines()->where('goods_moved', true)->whereNull('return_id')->get();

        if ($moved->isEmpty()) {
            return;
        }

        if (! $target instanceof \App\Core\Contracts\ReturnsGoodsForNotes) {
            throw ValidationException::withMessages(['lines' => __('accounts::note.return_needs_bill')]);
        }

        /*
         * ⛔ নোটের অনুমোদন থাকলে তবেই সেটা ফেরতেরও অনুমোদন। নোটের ছক না থাকলে নোট বিনা অনুমোদনে পোস্ট হয় — তখন "উপরে অনুমোদিত"
         * বললে ফেরতের নিজের ছক (ক্রয় ফেরত / বিক্রয় ফেরত) এড়িয়ে মাল বেরিয়ে যেত।
         */
        $action = $note->type() === Note::TYPE_CN ? self::DISCOUNT_ACTION : AccountsSignature::NOTE;
        $approved = app(\App\Core\Engines\Approval\ApprovalEngine::class)->latestFor($note, $action)?->status === \App\Models\Approval::APPROVED;

        try {
            $made = $target->noteReturnGoods(
                $moved->map(fn (NoteLine $l) => ['line_id' => (int) $l->source_line_id, 'product_id' => (int) $l->product_id, 'qty' => (string) $l->qty])->values()->all(),
                $note->trx_date->toDateString(),
                (string) ($note->narration ?? ''),
                (string) $note->document_no,
                $approved,
            );
        } catch (\App\Core\Engines\Approval\HeldForApproval) {
            // ⓘ ফেরতের অনুরোধ এই লেনদেনেই মুছে যায় — "অপেক্ষায়" বললে কেউ কোনোদিন অনুমোদন দিতে পারত না
            throw ValidationException::withMessages(['status' => __('accounts::note.return_needs_its_approval')]);
        }

        // ⓘ ফেরতের সারি নোটের সারির একই ক্রমে বানানো — ক্রম ধরে মেলানো, যাতে একই বিলের সারি দুবার এলেও প্রতিটা নিজের অঙ্ক পায়
        $made['lines'] = array_values($made['lines']);
        $returned = '0';

        foreach ($moved->values() as $i => $line) {
            $share = $made['lines'][$i] ?? null;
            $amount = $share === null ? (string) $line->amount : bcadd((string) $share['amount'], '0', 4);
            $tax = $share === null ? (string) $line->vat_amount : bcadd((string) $share['tax'], '0', 4);

            $line->forceFill([
                'amount' => $amount,
                'vat_amount' => $tax,
                'total' => bcadd($amount, $tax, 4),
                'rate' => bccomp((string) $line->qty, '0', 4) > 0 ? bcdiv($amount, (string) $line->qty, 4) : (string) $line->rate,
                'return_type' => $made['type'],
                'return_id' => $made['id'],
                'return_no' => $made['no'],
            ])->save();

            $returned = bcadd($returned, bcadd($amount, $tax, 4), 4);
        }

        $note->forceFill(['returned_total' => $returned])->save();
    }

    /**
     * ⛔ নোটের সারিগুলো এখনো বিলের জায়গায় ধরে কি না — তৈরির একই মাপে, নোট নিজেকে বাদ দিয়ে ([[NoteLineBuilder::build()]])।
     */
    private function assertLinesStillFit(Note $note): void
    {
        $lines = $note->lines()->get();

        if ($lines->isEmpty() || blank($note->against_no)) {
            return;
        }

        $target = $this->findTarget((string) $note->against_no, (string) $note->party_type, (int) $note->party_id);

        if ($target === null) {
            return;
        }

        // ⓘ কেবল এখনো ফেরতের কাগজ না-পাওয়া সারি — পাকা হয়ে যাওয়া সারি তাদের ফেরতের কাগজেই গোনা
        $input = $lines->filter(fn (NoteLine $l) => $l->line_type === NoteLine::PRODUCT && $l->return_id === null)
            ->map(fn (NoteLine $l) => ['type' => NoteLine::PRODUCT, 'source_line_id' => $l->source_line_id, 'qty' => (string) $l->qty,
                'rate' => (string) $l->rate, 'amount' => (string) $l->amount, 'goods_moved' => (bool) $l->goods_moved])
            ->values()->all();

        if ($input !== []) {
            app(NoteLineBuilder::class)->build($note->type(), (string) ($note->party_kind ?: Note::KIND_CUSTOMER), $target, $input, false, (int) $note->id);
        }
    }

    /**
     * ⭐ সরবরাহকারীর ডেবিট নোটের দামের ছাড় মজুদের দামের স্তরে — কমানো (`-1`, পাকা হলে) বা ফেরানো (`+1`, বাতিলে)।
     *
     * ⓘ পাকা হলে প্রতিটা সারিতে লেখা থাকে স্তর যতটা কমল (`stock_value`, Cr ১১২০ ঠিক এটা) আর এককপ্রতি কমা (`revalue_unit`);
     * বাতিলে একই এককপ্রতি অঙ্কে ফেরে।
     *
     * @return string  তাকের মালের দাম যতটা বদলাল, সব সারি মিলে
     */
    private function revalueTheStock(Note $note, ?NoteTarget $target, int $sign, string $date): string
    {
        if (! $target instanceof \App\Core\Contracts\RevaluesStockForNotes) {
            return '0';
        }

        $lines = $note->lines()->where('line_type', NoteLine::PRODUCT)->where('goods_moved', false)->whereNotNull('source_line_id')->get()
            ->filter(fn (NoteLine $l) => $sign < 0 || $l->revalue_unit !== null)->values();

        if ($lines->isEmpty()) {
            return '0';
        }

        $moved = $target->noteRevalueStock($lines->map(fn (NoteLine $l) => [
            'line_id' => (int) $l->source_line_id,
            'product_id' => (int) $l->product_id,
            'amount' => (string) $l->amount,
            'per_unit' => $sign > 0 ? (string) $l->revalue_unit : null,
        ])->all(), $sign, $date, (string) $note->document_no);

        $total = '0';

        foreach ($lines as $i => $line) {
            $shelf = bcadd((string) ($moved[$i]['shelf'] ?? '0'), '0', 4);
            $total = bcadd($total, $shelf, 4);

            if ($sign < 0) {
                $amount = (string) $line->amount;
                $shelf = bccomp($shelf, $amount, 4) > 0 ? $amount : $shelf;
                $line->forceFill([
                    'stock_value' => $shelf,
                    'revalue_unit' => (string) ($moved[$i]['per_unit'] ?? '0'),
                    'stock_share' => bccomp($amount, '0', 4) > 0 ? bcdiv($shelf, $amount, 6) : '0',
                ])->save();
            }
        }

        return $total;
    }

    /**
     * ⭐ বাতিলে মজুদের স্তর ফেরানো — আর পাকা হওয়ার পরে যে মাল বিক্রি হয়ে গেছে, তার ভাগ খরচে (মালিকের নির্দেশ, ২৩ নভেম্বর ২০২৬)।
     *
     * ⓘ খাতার উল্টো দাখিলা Dr ১১২০ ফেরায় পাকা হওয়ার দিনের পুরো অঙ্ক; স্তর ফেরে কেবল তাকে এখনো যা আছে তার উপর। মাঝে বিক্রি
     * হওয়া মালের ভাগ কম দামে খরচে গেছে — সেটুকু Cr ১১২০ / Dr ৫১৫০ (`note:restock`), যাতে মজুদ-মূল্য আর খাতা আবার এক।
     */
    private function restoreTheStock(Note $note, string $reason): void
    {
        if ($note->type() !== Note::TYPE_DN) {
            return;
        }

        $posted = (string) $note->lines()->whereNotNull('stock_value')->sum('stock_value');

        if (bccomp($posted, '0', 4) <= 0) {
            return;
        }

        $restored = $this->revalueTheStock($note, $this->targetOf($note), 1, Carbon::today()->toDateString());
        $gap = bcsub($posted, $restored, 4);

        if (bccomp($gap, '0', 4) === 0) {
            return;
        }

        $inventory = StandardChart::accountFor(StandardChart::INVENTORY)->id;
        $variance = StandardChart::accountFor(StandardChart::PURCHASE_PRICE_VARIANCE)->id;
        $amount = bccomp($gap, '0', 4) > 0 ? $gap : bcmul($gap, '-1', 4);
        $narration = $note->document_no.' — '.$reason;

        $this->posting->post(
            sourceType: $note->sourceType().':restock',
            sourceId: $note->id,
            trxDate: Carbon::today(),
            lines: bccomp($gap, '0', 4) > 0
                ? [['account_id' => $variance, 'debit' => $amount, 'narration' => $narration], ['account_id' => $inventory, 'credit' => $amount, 'narration' => $narration]]
                : [['account_id' => $inventory, 'debit' => $amount, 'narration' => $narration], ['account_id' => $variance, 'credit' => $amount, 'narration' => $narration]],
            documentNo: $note->document_no,
            branchId: $note->branch_id,
        );
    }

    /** নোট বাতিল — তার ফেরতের কাগজও বাতিল (বিলের মডেল আগে বাতিল হওয়া কাগজে কিছু করে না) */
    private function cancelTheReturns(Note $note, string $reason): void
    {
        $links = $note->lines()->whereNotNull('return_id')->get(['return_type', 'return_id'])
            ->unique(fn (NoteLine $l) => $l->return_type.':'.$l->return_id);

        if ($links->isEmpty() || blank($note->against_type)) {
            return;
        }

        $class = app(\App\Core\Engines\Drill\DrillResolver::class)->map()[(string) $note->against_type] ?? null;

        if (! is_string($class) || ! is_subclass_of($class, \App\Core\Contracts\ReturnsGoodsForNotes::class)) {
            return;
        }

        foreach ($links as $link) {
            $class::noteCancelReturn((string) $link->return_type, (int) $link->return_id, $reason);
        }
    }

    /**
     * ⭐ "⇣ মূল বিল থেকে আনুন" — এই পক্ষের এই নম্বরের পাকা বিলের সারি (নকশা v5)।
     *
     * @return array{no: string, issued_at: string|null, room: string|null, lines: list<array<string, mixed>>}|null
     */
    public function billFor(string $type, string $kind, int $partyId, string $number): ?array
    {
        if (! array_key_exists($type, Note::TYPES) || ! array_key_exists($kind, Note::KINDS) || trim($number) === '') {
            return null;
        }

        $target = $this->findTarget(trim($number), Note::KINDS[$kind], $partyId);

        if (! $target instanceof \App\Core\Contracts\NoteTargetLines) {
            return null;
        }

        return [
            'no' => $target->noteTargetNumber(),
            'issued_at' => $target->noteTargetIssuedAt()?->format('d M Y · H:i'),
            'room' => Note::TYPES[$type] === Note::CREDIT ? $target->noteCreditRoom() : null,
            'lines' => $target->noteTargetLines(),
        ];
    }

    /** ⓘ ছাপার জন্য — নোটের বাঁধা বিল (মূসক-৬.৭/৬.৮-এর মূল চালানপত্রের ক্রমিক, তারিখ ও সময়) */
    public function targetOf(Note $note): ?NoteTarget
    {
        return blank($note->against_no) ? null
            : $this->findTarget((string) $note->against_no, (string) $note->party_type, (int) $note->party_id);
    }

    /** নোটের অবস্থা, সারি তালা দিয়ে (ম২) */
    private function lockedStatus(Note $note): string
    {
        return (string) Note::query()->withoutGlobalScopes()->whereKey($note->getKey())->lockForUpdate()->value('status');
    }

    /**
     * দাখিলা — এক নিয়ম, সব পক্ষে (সমন্বয়কের ঠিক করা হিসাব, ৩ অক্টোবর ২০২৬; [[NoteAccounts]])।
     *
     *   ক্রেডিট নোট:  Dr অন্য পাশ (টাকা) · Dr ভ্যাট (থাকলে)  /  Cr পক্ষের খাত (মোট, পক্ষসহ)
     *   ডেবিট নোট:    Dr পক্ষের খাত (মোট, পক্ষসহ)  /  Cr অন্য পাশ (টাকা) · Cr ভ্যাট (থাকলে)
     *
     * ⓘ পুরনো দুই পথ (গ্রাহকের ক্রেডিট, সরবরাহকারীর ডেবিট) হুবহু এর ভেতরেই — একই খাত, একই সারি।
     *
     * @return list<array<string, mixed>>
     */
    private function lines(Note $note): array
    {
        ['control' => $control, 'other' => $other] = $this->accounts->of($note);
        $hasTax = bccomp((string) $note->tax_amount, '0', 4) > 0;
        $side = $note->isCredit() ? 'debit' : 'credit';
        $flip = $note->isCredit() ? 'credit' : 'debit';

        $party = [
            'account_id' => $control->id,
            $flip => (string) $note->total,
            'party_type' => $note->party_type,
            'party_id' => $note->party_id,
            'narration' => $note->narration,
        ];

        $lines = [['account_id' => $other->id, $side => (string) $note->amount, 'narration' => $note->narration]];

        if ($hasTax) {
            $lines[] = ['account_id' => $this->account(StandardChart::VAT_PAYABLE)->id, $side => (string) $note->tax_amount, 'narration' => $note->narration];
        }

        return $note->isCredit() ? [...$lines, $party] : [$party, ...$lines];
    }

    /**
     * ⚠️ খাতটা কোড ধরে খোঁজা হয়, id হাতে লেখা হয় না — প্রতিটা কোম্পানির
     * ছকে একই খাতের id আলাদা।
     */
    private function account(string $code): Account
    {
        // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
        return StandardChart::accountFor($code);
    }

    private function assertDirection(string $direction): void
    {
        if (! in_array($direction, Note::DIRECTIONS, true)) {
            throw ValidationException::withMessages([
                'direction' => __('accounts::note.unknown_direction'),
            ]);
        }
    }

    /**
     * ⭐ নোটের বিপরীতের পাকা কাগজ — বিক্রয় পরিকল্পনা §৬, ৬ অক্টোবর ২০২৬ ([[\App\Core\Contracts\NoteTarget]])।
     *
     * ⓘ নম্বর না দিলে কোনো বিল নয় (সাধারণ সমন্বয়, বছরশেষের ছাড় — আগের মতো চলে)। ⛔ গ্রাহকের নোটে নম্বর দিলে সেটা
     * এই গ্রাহকেরই পাকা বিল হতে হবে — ভুল নম্বর, অন্যের বিল বা বাতিল বিল থামে। অন্য পক্ষে কাগজ না মিললে আগের মতো
     * খালি লেখা থাকে (তাদের কাগজ এখনো চুক্তিতে নেই)।
     *
     * @param  array<string, mixed>  $data
     */
    private function target(string $kind, array $data): ?\App\Core\Contracts\NoteTarget
    {
        $number = trim((string) ($data['against_no'] ?? ''));

        if ($number === '') {
            return null;
        }

        $target = $this->findTarget($number, Note::KINDS[$kind], (int) ($data['party_id'] ?? 0));

        if ($target === null && $kind === Note::KIND_CUSTOMER) {
            throw ValidationException::withMessages(['against_no' => __('accounts::note.against_not_found', ['no' => $number])]);
        }

        return $target;
    }

    /** ⓘ `drill_sources`-এর যে কাগজ চুক্তিটা মানে, তাদের কাছে জিজ্ঞেস — Accounts কোনো মডিউলের নাম জানে না */
    private function findTarget(string $number, string $partyType, int $partyId): ?\App\Core\Contracts\NoteTarget
    {
        foreach (app(\App\Core\Engines\Drill\DrillResolver::class)->map() as $class) {
            if (is_string($class) && is_subclass_of($class, \App\Core\Contracts\NoteTarget::class)) {
                $found = $class::noteTargetFor($number, $partyType, $partyId);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /** ⛔ ক্রেডিট নোট বিলের বাকি জায়গার বেশি নয় — মোট থেকে ফেরত আর আগের ক্রেডিট বাদে */
    private function assertRoom(string $direction, \App\Core\Contracts\NoteTarget $target, string $total, ?int $exceptNoteId = null): void
    {
        if ($direction !== Note::CREDIT) {
            return;
        }

        $room = $target->noteCreditRoom($exceptNoteId);

        if (bccomp($total, $room, 4) > 0) {
            throw ValidationException::withMessages(['amount' => __('accounts::note.credit_over_room', [
                'no' => $target->noteTargetNumber(),
                'room' => \App\Core\Support\Money::format($room),
            ])]);
        }
    }

    private function round2(string $value): string
    {
        return bcadd($value, bccomp($value, '0', 6) >= 0 ? '0.005' : '-0.005', 2);
    }

    private function money(mixed $value): string
    {
        return bcadd((string) ($value === '' ? '0' : $value), '0', 4);
    }
}
