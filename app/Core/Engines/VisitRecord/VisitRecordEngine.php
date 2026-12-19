<?php

declare(strict_types=1);

namespace App\Core\Engines\VisitRecord;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\VisitRecord\Contracts\VisitRecordStore;
use App\Models\Attachment;
use Illuminate\Http\UploadedFile;

/**
 * ⭐ সেবার পরের নোট আর আগে/পরের ছবি (abos-64): কর্মী চেকআউটের আগে লাইনের নোট লেখেন, ছবি তোলেন।
 *
 * ⓘ ছবি কেবল [[AttachmentEngine::store()]] দিয়ে — private disk ('local' = storage/app/private), ধরন-পাহারা আর ছোট করা সেখানেই;
 *   সংযুক্তির ঘর `line_before` / `line_after`, id = সেবার লাইন।
 * ⛔ গ্রাহকের ছবির সম্মতি ("photo") না থাকলে ছবি নেওয়াই হয় না — ফাইল ডিস্কে পৌঁছানোর আগেই থামে।
 * ⓘ লাইনের বুকিং এসে গেছে বা সেবা চলছে/শেষ — তখনই; বাতিল/না-আসা বুকিংয়ে নয়।
 */
final class VisitRecordEngine
{
    public const SIDES = ['before', 'after'];

    public const OPEN_STATES = ['arrived', 'in_service', 'completed', 'partly_done'];

    public const MAX_PHOTOS = 4;

    public const NOTE_MAX = 1000;

    /** ⭐ মুখের চার্টের জায়গা (সারি 97) */
    public const ZONES = ['forehead', 'glabella', 'crows_feet_left', 'crows_feet_right', 'under_eye', 'cheek_left', 'cheek_right',
        'nasolabial', 'lips', 'chin', 'jawline', 'neck', 'other'];

    public const UNITS = ['u', 'ml', 'g', 'shots', 'pass'];

    public const MAX_POINTS = 20;

    public const POINT_NOTE_MAX = 200;

    /** @var array<string, list<string>> কেবল ছবি */
    public const IMAGES = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    public function __construct(private readonly VisitRecordStore $store, private readonly AttachmentEngine $attachments) {}

    public function note(int $lineId, ?string $note, ?int $by): void
    {
        $this->openLine($lineId);
        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > self::NOTE_MAX) {
            throw new VisitRecordRefused('too_long', 'note');
        }
        $this->store->writeNote($lineId, $note === '' ? null : $note, $by);
    }

    public function photo(int $lineId, string $side, UploadedFile $file, ?int $by): Attachment
    {
        if (! in_array($side, self::SIDES, true)) {
            throw new VisitRecordRefused('side', 'side');
        }
        $line = $this->openLine($lineId);
        if ($line['customer_id'] === null || ! $this->store->photoAllowed($line['customer_id'])) {
            throw new VisitRecordRefused('no_photo_consent', 'photo');
        }
        if ($this->store->photoCount($lineId, $side) >= self::MAX_PHOTOS) {
            throw new VisitRecordRefused('too_many', 'photo');
        }

        return $this->attachments->store($file, $this->store->module(), self::entity($side), $lineId, userId: $by, only: self::IMAGES);
    }

    /**
     * ⭐ ক্লিনিক্যালের মুখের চার্ট (পরিকল্পনা §13 সারি 97) — লাইনের সব জায়গা একবারে বদলে লেখা।
     * ⛔ কেবল ক্লিনিক্যাল সেবায় আর ক্লিনিক্যাল সুইচ চালু থাকলে; ⛔ বুকিংয়ে সই-করা লিখিত সম্মতি না থাকলে নয় (§2: লিখিত সম্মতি বাধ্যতামূলক);
     * ⓘ ব্যাচ দিলে সেটা সেই মালেরই হতে হবে। ⛔ রোগ নির্ণয় বা প্রেসক্রিপশন নয় (সারি 99) — যা দেওয়া হলো কেবল তার রেকর্ড।
     *
     * @param  list<array<string, mixed>>  $points  zone, product_id, batch_id, amount, unit, note
     */
    public function chart(int $lineId, array $points, ?int $by): int
    {
        $this->openLine($lineId);
        if (! $this->store->clinical($lineId)) {
            throw new VisitRecordRefused('not_clinical', 'chart');
        }
        if (! $this->store->treatmentConsent($lineId)) {
            throw new VisitRecordRefused('no_consent', 'chart');
        }

        $clean = [];
        foreach ($points as $p) {
            $amount = trim((string) ($p['amount'] ?? ''));
            $note = trim((string) ($p['note'] ?? ''));
            $product = (int) ($p['product_id'] ?? 0) ?: null;
            $batch = (int) ($p['batch_id'] ?? 0) ?: null;
            if ($amount === '' && $note === '' && $product === null) {
                continue; // ⓘ ফাঁকা সারি
            }
            if (! in_array($p['zone'] ?? null, self::ZONES, true)) {
                throw new VisitRecordRefused('zone', 'chart');
            }
            if ($amount !== '' && (! preg_match('/^\d{1,6}(\.\d{1,3})?$/', $amount) || bccomp($amount, '1000', 3) > 0)) {
                throw new VisitRecordRefused('amount', 'chart');
            }
            $unit = ($p['unit'] ?? null) ?: null;
            if ($unit !== null && ! in_array($unit, self::UNITS, true)) {
                throw new VisitRecordRefused('unit', 'chart');
            }
            if (mb_strlen($note) > self::POINT_NOTE_MAX) {
                throw new VisitRecordRefused('chart_too_long', 'chart');
            }
            if ($batch !== null && ($product === null || ! $this->store->batchOf($batch, $product))) {
                throw new VisitRecordRefused('batch', 'chart');
            }
            $clean[] = ['zone' => $p['zone'], 'product_id' => $product, 'batch_id' => $batch, 'amount' => $amount === '' ? null : $amount,
                'unit' => $unit, 'note' => $note === '' ? null : $note];
        }
        if (count($clean) > self::MAX_POINTS) {
            throw new VisitRecordRefused('chart_too_many', 'chart');
        }
        $this->store->writeChart($lineId, $clean, $by);

        return count($clean);
    }

    public static function entity(string $side): string
    {
        return 'line_'.$side;
    }

    /** @return array{id: int, state: string, customer_id: ?int} */
    private function openLine(int $lineId): array
    {
        $line = $this->store->line($lineId);
        if ($line === null) {
            throw new VisitRecordRefused('line', 'line');
        }
        if (! in_array($line['state'], self::OPEN_STATES, true)) {
            throw new VisitRecordRefused('not_open', 'line');
        }

        return $line;
    }
}
