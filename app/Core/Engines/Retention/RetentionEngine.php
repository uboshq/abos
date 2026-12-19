<?php

declare(strict_types=1);

namespace App\Core\Engines\Retention;

use App\Core\Engines\Retention\Contracts\RetentionSource;
use App\Core\Services\SmsOutboxService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ গ্রাহক ধরে রাখার ইঞ্জিন — ভিজিটের পরে মতামত চাওয়া, আবার বুকিংয়ের তাগিদ, জন্মদিন/বিবাহবার্ষিকীর শুভেচ্ছা, হারানো গ্রাহককে ডাকা।
 *
 * নিয়ম (এক জায়গায়, প্রতিটা ধরনে একই):
 * - ⛔ SMS যায় কেবল [[SmsOutboxService]] দিয়ে (কোম্পানির নিজের ফোনের সারি); বাইরের কোনো পথ নয়।
 * - ⛔ বিজ্ঞাপন ([[Nudge::$promotional]]) সম্মতি ছাড়া নয় — বাদ পড়ে, কারণ "no_consent" লেখা থাকে।
 * - ⛔ নিজে-চলা ধরন কোম্পানি চালু না করলে কিছুই নয় ([[RetentionSource::on()]], ডিফল্ট বন্ধ)।
 * - একই চাবিতে একবারই — দুবার চললেও, দুটো ঘড়ি একসাথে চললেও (উৎসের অনন্য চাবি + এখানে আগে দেখা)।
 */
final class RetentionEngine
{
    public const REVIEW = 'review';

    public const REBOOK = 'rebook';

    public const GREETING = 'greeting';

    public const LAPSED = 'lapsed';

    /** ⭐ জন্মদিন/বিবাহবার্ষিকীর অফার — দিনের কয়েক দিন আগে, ছাড় বা ব্যক্তিগত কুপনসহ; বছরে একবার */
    public const OFFER = 'offer';

    /** ⭐ হারানো গ্রাহককে ফেরানোর অফার — তালিকা থেকে বাছাই বা নিজে-চলা; একজনকে ৯০ দিনে একবার */
    public const WINBACK = 'winback';

    /** নিজে-চলা ধরন — হারানো গ্রাহক কেবল হাতে, এক ক্লিকে ([[sendAll()]]) */
    public const AUTOMATIC = [self::REVIEW, self::REBOOK, self::GREETING, self::OFFER, self::WINBACK];

    public const BATCH = 500;

    public function __construct(
        private readonly RetentionSource $source,
        private readonly SmsOutboxService $sms,
    ) {}

    /**
     * এক ধরনের নিজে-চলা তাগিদ, এখনকার কোম্পানিতে।
     *
     * @return array<string, int> ফল => সংখ্যা
     */
    public function run(string $kind, ?CarbonImmutable $now = null): array
    {
        if (! in_array($kind, self::AUTOMATIC, true)) {
            throw new InvalidArgumentException("Not an automatic retention kind: {$kind}");
        }
        if (! $this->source->on($kind)) {
            return [];
        }

        return $this->sendAll($this->source->candidates($kind, $now ?? CarbonImmutable::now(), self::BATCH));
    }

    /**
     * @param  list<Nudge>  $nudges
     * @return array<string, int> ফল => সংখ্যা
     */
    public function sendAll(array $nudges): array
    {
        $tally = [];
        foreach ($nudges as $nudge) {
            $outcome = $this->send($nudge);
            $tally[$outcome] = ($tally[$outcome] ?? 0) + 1;
        }

        return $tally;
    }

    /** @return string sent | no_consent | no_phone | already | skipped */
    public function send(Nudge $nudge): string
    {
        try {
            return $this->sendOnce($nudge);
        } catch (UniqueConstraintViolationException) {
            // ⓘ আরেকটা ঘড়ি একই চাবি একই সময়ে লিখেছে — SMS-এর সারিও ফিরে গেছে (একই লেনদেন), দ্বিতীয়টা যায় না
            return 'already';
        }
    }

    private function sendOnce(Nudge $nudge): string
    {
        return DB::transaction(function () use ($nudge): string {
            if ($this->source->done($nudge->key)) {
                return 'already';
            }
            if ($nudge->promotional && ! $this->source->mayPromote($nudge->customerId)) {
                $this->source->record($nudge, 'no_consent', null);

                return 'no_consent';
            }
            $phone = trim((string) $nudge->phone);
            if ($phone === '') {
                $this->source->record($nudge, 'no_phone', null);

                return 'no_phone';
            }

            // ⓘ শেষ ধাপ উৎসের — অফারের কুপন এখানে তৈরি হয় (কেবল যাঁকে সত্যিই যাচ্ছে), আর ঠান্ডা-সময় তালার নিচে দেখা হয়
            $final = $this->source->finish($nudge);
            if ($final === null) {
                $this->source->record($nudge, 'skipped', null);

                return 'skipped';
            }

            $row = $this->sms->queue($phone, $final->body, 'ret.'.$final->kind, $final->customerId);
            $this->source->record($final, 'sent', (int) $row->id);

            return 'sent';
        });
    }
}
