<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\SalesIntel\Models\BankLine;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * জমা ব্যাংকের সাথে মেলানো — নমুনা v4-এর পর্দা ১৬ (মালিক "ok", ৫ ডিসেম্বর ২০২৬; পরিকল্পনা §৪.৪)।
 *
 * বাঁয়ে SR-এর দাবি (আদায়ের এন্ট্রি, `match_status` claimed/unmatched), ডানে ব্যাংকের বিবরণী ([[BankLine]])।
 *  · প্রস্তাব: টাকা হুবহু এক, আর দাবির রেফারেন্স বিবরণীর বিবরণে আছে (ফাঁকা আর বড়-ছোট হাতের অক্ষর বাদ দিয়ে)। একটা সারির
 *    একাধিক দাবি মিললে (বা একটা দাবির একাধিক সারি) প্রস্তাব নয় — মানুষ হাতে বাছেন।
 *  · পাকা: Finance (`sales_intel.collection.match`) — তখনই দাবি "মিলেছে" ([[EntryService::match()]]), আর সারি সেই দাবির।
 *    ⛔ যিনি আদায় লিখলেন তিনি নিজে পাকা করেন না; ⛔ টাকা না মিললে জোড়া নয়; ⛔ এক সারি এক দাবি, দুবার নয় (সারি তালা দিয়ে)।
 *  · "এই মডিউলের নয়" — কোম্পানির অন্য টাকা (যেমন ভেতরের বদলি); জোড়ার তালিকা থেকে সরে।
 *  · বিবরণী আনা (CSV): তারিখ, বিবরণ, জমা — সব-বা-কিছুই-না; শূন্য/খরচের সারি বাদ; একই ফাইল আবার আনলে একই সারি দুবার নয়।
 */
final class BankMatching
{
    public function __construct(private readonly EntryService $entries) {}

    /**
     * বিবরণী আনা।
     *
     * @param  list<list<string|null>>  $rows  [তারিখ (YYYY-MM-DD বা DD-MM-YYYY), বিবরণ, জমা]
     * @return array{added: int, skipped: int}
     */
    public function import(string $bank, array $rows, User $by): array
    {
        $bank = trim($bank);
        if ($bank === '' || mb_strlen($bank) > 120) {
            throw ValidationException::withMessages(['bank_name' => __('sales_intel::reconcile.bank_needed')]);
        }

        $ready = [];
        $errors = [];
        $skipped = 0;
        $seen = [];
        foreach ($rows as $i => $cells) {
            $cells = array_map(fn ($c) => trim((string) $c, " \t\n\r\0\x0B\u{FEFF}"), $cells);
            if (array_filter($cells, fn ($c) => $c !== '') === []) {
                continue;
            }
            [$date, $text, $amount] = $cells + [null, null, null];
            $amount = str_replace(',', '', (string) $amount);
            if ($i === 0 && ! is_numeric($amount)) {
                continue; // ⓘ মাথার সারি
            }
            if ($amount === '' || (is_numeric($amount) && bccomp($amount, '0', Money::SCALE) <= 0)) {
                $skipped++; // ⓘ খরচ বা শূন্য — এই মেলানোর নয়

                continue;
            }
            $day = $this->date((string) $date);
            if ($day === null || ! preg_match('/^\d{1,14}(\.\d{1,4})?$/', $amount) || $text === '' || mb_strlen((string) $text) > 255) {
                $errors[] = __('sales_intel::reconcile.bad_row', ['row' => $i + 1]);

                continue;
            }

            // ⓘ একই ফাইলে হুবহু একই দুটো সারি সত্যিই থাকতে পারে (একই দিনে একই টাকা দুবার) — কততম, সেটাও ছাপে
            $key = $day.'|'.$text.'|'.Money::of($amount);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $ready[] = [$day, (string) $text, Money::of($amount), hash('sha256', CompanyContext::id().'|'.$bank.'|'.$key.'|'.$seen[$key])];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => $errors]);
        }
        if ($ready === []) {
            throw ValidationException::withMessages(['file' => __('sales_intel::reconcile.empty')]);
        }

        return DB::transaction(function () use ($bank, $ready, $by, $skipped): array {
            $have = BankLine::query()->whereIn('fingerprint', array_column($ready, 3))->pluck('fingerprint')->flip();
            $added = 0;
            foreach ($ready as [$day, $text, $amount, $print]) {
                if (isset($have[$print])) {
                    $skipped++;

                    continue;
                }
                BankLine::query()->create(['bank_name' => $bank, 'txn_date' => $day, 'description' => $text, 'amount' => $amount, 'fingerprint' => $print, 'created_by' => $by->id]);
                $added++;
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }

    /**
     * প্রস্তাবিত জোড়া — বিবরণীর সারি → দাবি।
     *
     * @param  Collection<int, BankLine>  $lines
     * @param  Collection<int, Entry>  $claims
     * @return array<int, int> সারির id → এন্ট্রির id
     */
    public function proposals(Collection $lines, Collection $claims): array
    {
        $norm = fn (?string $s) => mb_strtoupper(preg_replace('/\s+/u', '', (string) $s) ?? '');
        $candidates = [];
        foreach ($lines->where('status', 'open') as $line) {
            $text = $norm($line->description);
            foreach ($claims as $claim) {
                $ref = $norm($claim->reference);
                if ($ref !== '' && mb_strlen($ref) >= 4 && str_contains($text, $ref) && bccomp((string) $claim->net_amount, (string) $line->amount, Money::SCALE) === 0) {
                    $candidates[(int) $line->id][] = (int) $claim->id;
                }
            }
        }

        // ⓘ দুই দিক থেকেই একক হলে তবেই প্রস্তাব
        $perEntry = [];
        foreach ($candidates as $lineId => $ids) {
            foreach ($ids as $id) {
                $perEntry[$id][] = $lineId;
            }
        }
        $out = [];
        foreach ($candidates as $lineId => $ids) {
            if (count($ids) === 1 && count($perEntry[$ids[0]]) === 1) {
                $out[$lineId] = $ids[0];
            }
        }

        return $out;
    }

    /** জোড়া পাকা — একটা সারি আর একটা দাবি */
    public function confirm(BankLine $line, Entry $entry, User $by): void
    {
        DB::transaction(function () use ($line, $entry, $by) {
            $line = BankLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $entry = Entry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($line->status !== 'open') {
                throw ValidationException::withMessages(['line' => __('sales_intel::reconcile.line_taken')]);
            }
            if ($entry->kind !== 'collection' || ! in_array($entry->status, ['submitted', 'approved'], true)
                || ! in_array($entry->getAttribute('match_status'), ['claimed', 'unmatched'], true)) {
                throw ValidationException::withMessages(['entry' => __('sales_intel::reconcile.claim_closed')]);
            }
            if (BankLine::query()->where('entry_id', $entry->id)->exists()) {
                throw ValidationException::withMessages(['entry' => __('sales_intel::reconcile.claim_taken')]);
            }
            if (bccomp((string) $entry->net_amount, (string) $line->amount, Money::SCALE) !== 0) {
                throw ValidationException::withMessages(['entry' => __('sales_intel::reconcile.amount_differs', [
                    'claim' => Money::format($entry->net_amount), 'bank' => Money::format($line->amount)])]);
            }

            $this->entries->match($entry, $by, true);
            $line->forceFill(['status' => 'matched', 'entry_id' => $entry->id, 'matched_by' => $by->id, 'matched_at' => now()])->save();
        });
    }

    /**
     * সব প্রস্তাব পাকা — সব-বা-কিছুই-না।
     *
     * @param  array<int, int>  $pairs  সারির id → এন্ট্রির id
     */
    public function confirmAll(array $pairs, User $by): int
    {
        return DB::transaction(function () use ($pairs, $by) {
            foreach ($pairs as $lineId => $entryId) {
                $this->confirm(BankLine::query()->findOrFail($lineId), Entry::query()->findOrFail($entryId), $by);
            }

            return count($pairs);
        });
    }

    /** "এই মডিউলের নয়" — বা ভুল হলে আবার খোলা */
    public function setOurs(BankLine $line, bool $ours, User $by): void
    {
        if (! $by->can('sales_intel.collection.match')) {
            throw ValidationException::withMessages(['line' => __('sales_intel::message.match_no_key')]);
        }

        DB::transaction(function () use ($line, $ours) {
            $line = BankLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($line->status === 'matched') {
                throw ValidationException::withMessages(['line' => __('sales_intel::reconcile.line_taken')]);
            }
            $line->forceFill(['status' => $ours ? 'open' : 'not_ours'])->save();
        });
    }

    private function date(string $value): ?string
    {
        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y'] as $format) {
            $d = \DateTime::createFromFormat('!'.$format, $value);
            if ($d !== false && $d->format($format) === $value) {
                return Carbon::instance($d)->toDateString();
            }
        }

        return null;
    }
}
