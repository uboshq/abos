<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Services\EntryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ অপেক্ষার এন্ট্রি — কোড চেনা না গেলে পুরোটা থামে, কোড মেলালে পুরোটা ঢোকে (নমুনা v6; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ অর্ধেক কখনো নয় — ডিপোর বিলের মোট আর আমাদের মোট এক।
 * ⛔ ঢোকার সময় পুরো যাচাই আবার ([[EntryPayload]]) — মাঝে দোকান বন্ধ হলে বা দর বদলালে সেটাই মানা হয়।
 * ⓘ লেখক = চাবি যিনি বানিয়েছেন, এই কোম্পানির মানুষ হিসেবে — সরাসরি ঢোকা এন্ট্রির একই নিয়ম ([[ExternalApiController::store()]])।
 */
final class WaitingEntries
{
    public function __construct(
        private readonly EntryPayload $payload,
        private readonly EntryService $entries,
        private readonly CodeBook $codes,
        private readonly Webhooks $hooks,
    ) {}

    /** @param  array<string, mixed>  $in */
    public function hold(ApiKey $key, array $in, CodesNotMapped $why, ?string $idempotencyKey): WaitingEntry
    {
        return DB::transaction(function () use ($key, $in, $why, $idempotencyKey): WaitingEntry {
            $this->codes->remember($key, $why->missing);
            $row = new WaitingEntry([
                'api_key_id' => $key->id,
                'idempotency_key' => $idempotencyKey,
                'kind' => (string) $in['kind'],
                'entry_date' => (string) $in['entry_date'],
                'payload' => $in,
                'missing' => self::slim($why->missing),
            ]);
            $row->forceFill(['created_by' => $key->getAttribute('created_by')])->save();
            // ⭐ ওয়েবহুক "entry.waiting" — কোন কোডগুলো মেলাতে হবে ([[Webhooks]])
            $this->hooks->waiting($key, $row);

            return $row;
        });
    }

    /**
     * সরাসরি ঢোকা — চাবির সব যাচাই পার হলে। লেখক চাবির মানুষ; পর্দা থেকে ফাইল তুললে যিনি তুললেন ([[SalesFile::bring()]])।
     *
     * @param  array<string, mixed>  $data
     */
    public function land(ApiKey $key, array $data, ?User $by = null, ?string $idempotencyKey = null): Entry
    {
        $by ??= self::writer($key);
        $entry = $this->entries->submit($this->entries->save($data, $by), $by);
        // ⭐ ওয়েবহুক "entry.landed" — সরাসরি, ফাইল, শিট বা অপেক্ষার পরে, সব পথে একই খবর ([[Webhooks]])
        $this->hooks->landed($key, $entry, $idempotencyKey);

        return $entry;
    }

    /**
     * এই চাবির অপেক্ষার সব এন্ট্রি আবার দেখা — যার সব কোড এখন চেনা, সেটা ঢোকে।
     *
     * @return array{landed: int, waiting: int}
     */
    public function retry(ApiKey $key): array
    {
        $landed = 0;
        $ids = WaitingEntry::query()->where('api_key_id', $key->id)->where('status', 'waiting')->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            $done = DB::transaction(function () use ($id, $key): bool {
                $row = WaitingEntry::query()->lockForUpdate()->find($id);
                if ($row === null || $row->status !== 'waiting') {
                    return false;
                }
                try {
                    $data = $this->payload->resolve((array) $row->payload, self::source($key), $key->distributor_id, $key);
                } catch (CodesNotMapped $still) {
                    $this->codes->remember($key, $still->missing);
                    $row->forceFill(['missing' => self::slim($still->missing)])->save();

                    return false;
                } catch (ValidationException) {
                    // ⓘ কোড ছাড়া অন্য ভুল (যেমন দোকান বন্ধ হয়ে গেছে) — অপেক্ষাতেই থাকে, মানুষ দেখে বাদ দেন
                    return false;
                }
                $entry = $this->land($key, $data, null, $row->idempotency_key);
                $row->forceFill(['status' => 'landed', 'entry_id' => $entry->id, 'missing' => [], 'settled_at' => now()])->save();

                return true;
            });
            $landed += $done ? 1 : 0;
        }

        return ['landed' => $landed, 'waiting' => WaitingEntry::query()->where('api_key_id', $key->id)->where('status', 'waiting')->count()];
    }

    public function drop(WaitingEntry $row, string $reason, int $by): void
    {
        abort_if($row->status !== 'waiting', 409);
        $row->forceFill(['status' => 'dropped', 'drop_reason' => $reason, 'settled_at' => now(), 'settled_by' => $by, 'updated_by' => $by])->save();
        $this->hooks->dropped($row);
    }

    public static function source(ApiKey $key): string
    {
        return match (true) {
            $key->kind === 'abos' => 'abos',
            $key->distributor_id !== null => 'distributor',
            default => 'office',
        };
    }

    /** ⛔ চাবি যিনি বানিয়েছেন, এই কোম্পানির মানুষ হিসেবেই — অন্য কোম্পানির মানুষ নাম ধরে আসে না */
    public static function writer(ApiKey $key): User
    {
        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->findOrFail((int) $key->getAttribute('created_by'));
    }

    /**
     * @param  list<array{kind: string, code: string, name: ?string, phone: ?string, barcode: ?string}>  $missing
     * @return list<array{kind: string, code: string}>
     */
    private static function slim(array $missing): array
    {
        return array_map(fn (array $m) => ['kind' => $m['kind'], 'code' => $m['code']], $missing);
    }
}
