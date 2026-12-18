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
