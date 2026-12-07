<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ⭐ Google Sheet থেকে সরাসরি — মালিক, ৭ ডিসেম্বর ২০২৬: "অনেকেই সফটওয়্যারে করতে পারবে না, বুঝবে না, তখন তারা গুগল শিটে দিয়ে দিবে …
 *   গুগল শিট থেকে তুমি ডাটা কানেক্ট করে নিতে পারে যাতে … এই ব্যবস্থাও রাখবা।"
 *
 * ⓘ ডিপো শিটটা "লিংক থাকলে যে কেউ দেখতে পারবে" করে লিংক দেয় — Google-এর লগইন বা চাবি লাগে না; আমরা CSV হিসেবে পড়ি।
 *   কলাম বিক্রয়ের ফাইলের মতোই ([[SalesFile]]): আমাদের ছাঁচের নাম নিজে চেনা যায়, অন্যটা একবার মেলালে সংযোগে মনে থাকে।
 * ⓘ শিট দিনদিন বাড়ে — তাই ফাইলের মতো "পুরোটা নয়তো কিছুই নয়" নয়: প্রতিটা এন্ট্রি আলাদা (API-র মতো)। ভুল এন্ট্রি থামে কারণসহ,
 *   বাকিগুলো ঢোকে।
 * ⛔ একই এন্ট্রি দুবার নয়: পরিচয় (দিন + ডিস্ট্রিবিউটর + SR + দোকান) আর লেখার ছাপ `reference`-এ। ঢোকার পরে শিটে বদলালে নিজে বদলায় না
 *   (এন্ট্রি অনুমোদনের পথে গেছে) — "পরে বদলেছে" তালিকায় ওঠে, মানুষ দেখেন।
 * ⛔ কেবল docs.google.com — অন্য ঠিকানা আমাদের সার্ভার থেকে ডাকা হয় না (SSRF)।
 */
final class GoogleSheet
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly SalesFile $files,
        private readonly EntryPayload $payload,
        private readonly WaitingEntries $waiting,
    ) {}

    /**
     * লিংক → CSV-র ঠিকানা; Google Sheet-এর লিংক না হলে null।
     * …/spreadsheets/d/<id>/edit#gid=<gid> → …/d/<id>/export?format=csv&gid=<gid>; "ওয়েবে প্রকাশ" (…/d/e/<id>/pub) → output=csv।
     */
    public static function csvUrl(string $link): ?string
    {
        $link = trim($link);
        $parts = parse_url($link);
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'docs.google.com') {
            return null;
        }
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);
        $gid = (string) ($query['gid'] ?? '');
        if ($gid === '' && preg_match('/gid=(\d+)/', (string) ($parts['fragment'] ?? ''), $m) === 1) {
            $gid = $m[1];
        }
        if (preg_match('#^/spreadsheets/d/e/([A-Za-z0-9_-]{20,})/pub#', $path, $m) === 1) {
            return 'https://docs.google.com/spreadsheets/d/e/'.$m[1].'/pub?output=csv'.($gid !== '' ? '&gid='.$gid : '');
        }
        if (preg_match('#^/spreadsheets/d/([A-Za-z0-9_-]{20,})#', $path, $m) === 1) {
            return 'https://docs.google.com/spreadsheets/d/'.$m[1].'/export?format=csv'.($gid !== '' ? '&gid='.$gid : '');
        }

        return null;
    }

    /**
     * একবার টানা — ফল চাবিতে লেখা থাকে (`sheet_status`), পর্দা সেটাই দেখায়।
     *
     * @return array<string, mixed>
     */
    public function sync(ApiKey $key): array
    {
        $status = ['at' => now()->toIso8601String(), 'landed' => 0, 'waiting' => 0, 'stopped' => [], 'changed' => [], 'error' => null, 'missing' => []];
        $path = null;
        try {
            $url = self::csvUrl((string) $key->sheet_url);
            if ($url === null || ! $key->consentAllows() || $key->revoked_at !== null) {
                throw new SheetProblem(__('sales_intel::connect.sheet.bad_link'));
            }
            $response = Http::timeout(20)->connectTimeout(5)->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])->get($url);
            $body = (string) $response->body();
            if (! $response->successful() || str_contains(strtolower((string) $response->header('Content-Type')), 'text/html')) {
                throw new SheetProblem(__('sales_intel::connect.sheet.not_open'));
            }
            if (strlen($body) > self::MAX_BYTES) {
                throw new SheetProblem(__('sales_intel::connect.sheet.too_big'));
            }
            $path = tempnam(sys_get_temp_dir(), 'si-sheet-') ?: throw new SheetProblem('tmp');
            file_put_contents($path, $body);

            $map = $this->files->guess($this->files->headers($path), $key->file_columns);
            $status['missing'] = SalesFile::unmapped($map);
            if ($status['missing'] !== []) {
                throw new SheetProblem(__('sales_intel::connect.sheet.columns'));
            }
            $by = WaitingEntries::writer($key);
            foreach ($this->files->group($path, $map, 'secondary')['groups'] as $g) {
                $this->one($key, $g, $by, $status);
            }
        } catch (SheetProblem $p) {
            $status['error'] = $p->getMessage();
        } catch (Throwable $e) {
            report($e);
            $status['error'] = __('sales_intel::connect.sheet.failed');
        } finally {
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
        $status['stopped'] = array_slice($status['stopped'], 0, 30);
        $status['changed'] = array_slice($status['changed'], 0, 30);
        $key->forceFill(['sheet_synced_at' => now(), 'sheet_status' => $status])->saveQuietly();

        return $status;
    }

    /**
     * @param  array{lines: list<int>, in: array<string, mixed>, errors: list<string>}  $g
     * @param  array<string, mixed>  $status
     */
    private function one(ApiKey $key, array $g, \App\Models\User $by, array &$status): void
    {
        $in = $g['in'];
        $who = 'sheet:'.$key->id.':'.substr(hash('sha256', implode('|', [$in['entry_date'] ?? '?', $in['distributor'] ?? '', $in['sr'] ?? '', $in['outlet'] ?? ''])), 0, 12);
        $ref = $who.':'.substr(hash('sha256', json_encode($in['lines'])), 0, 12);
        $line = $g['lines'][0];

        $seen = Entry::query()->where('reference', 'like', $who.':%')->value('reference')
            ?? WaitingEntry::query()->where('api_key_id', $key->id)->where('idempotency_key', 'like', $who.':%')->value('idempotency_key');
        if ($seen !== null) {
            if ($seen !== $ref) {
                $status['changed'][] = ['line' => $line, 'date' => $in['entry_date'] ?? '—', 'distributor' => $in['distributor'] ?? '—'];
            }

            return;
        }

        $judged = $this->files->check($key, [$g])[0];
        if ($judged['will'] === 'stop') {
            $status['stopped'][] = ['line' => $line, 'why' => implode(' · ', $judged['why'])];

            return;
        }
        DB::transaction(function () use ($key, $in, $ref, $by, &$status): void {
            $in['reference'] = $ref;
            try {
                $data = $this->payload->resolve($in, WaitingEntries::source($key), $key->distributor_id, $key);
            } catch (CodesNotMapped $why) {
                $this->waiting->hold($key, $in, $why, $ref);
                $status['waiting']++;

                return;
            }
            $this->waiting->land($key, $data, $by);
            $status['landed']++;
        });
    }
}
