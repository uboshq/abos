<?php

declare(strict_types=1);

namespace App\Core\Engines\Enrolment;

use App\Core\Engines\Enrolment\Contracts\EnrolmentStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ ভর্তি ইঞ্জিন — কোর্সের ব্যাচে ভর্তি থেকে সার্টিফিকেট (বিউটি একাডেমি, পরিকল্পনা ১৭; Service Mgt):
 *   · ভর্তি: আসন খালি, ব্যাচ বন্ধ নয়, একই ছাত্র দুবার নয়; ফি − ছাড় কিস্তিতে মাসে মাসে (শেষ কিস্তিতে পয়সার বাকি);
 *   · আদায়: বাকির বেশি নয়; কিস্তিতে পুরনো থেকে; ব্যাচ চলাকালে আগাম দায়ে, শেষের পরে সরাসরি আয়ে;
 *   · হাজিরা: ব্যাচের দিনের ভেতরে, দিনে একবার (আবার দিলে বদলায়);
 *   · সার্টিফিকেট: হাজিরা কোর্সের ন্যূনতম % ছুঁলে আর ফি পুরো পেলে, একবারই, নম্বরসহ;
 *   · ব্যাচ শেষ: আগাম ফি আয়ে (IFRS 15 — সেবা দেওয়া শেষে)।
 * ⓘ ইঞ্জিন কোনো মডিউলের নাম জানে না; ডাটা [[Contracts\EnrolmentStore]] দিয়ে।
 */
final class EnrolmentEngine
{
    private const SCALE = 4;

    public function __construct(private readonly EnrolmentStore $store) {}

    public function enrol(int $batchId, int $studentId, string $discount, ?int $by): int
    {
        if (! is_numeric($discount) || bccomp($discount, '0', self::SCALE) < 0) {
            throw new EnrolmentRefused('bad_amount');
        }

        return DB::transaction(function () use ($batchId, $studentId, $discount, $by): int {
            $b = $this->store->batch($batchId) ?? throw new EnrolmentRefused('closed');
            if ($b['state'] === 'closed') {
                throw new EnrolmentRefused('closed');
            }
            if ($b['active'] >= $b['capacity']) {
                throw new EnrolmentRefused('full', ['n' => (string) $b['capacity']]);
            }
            if ($this->store->isEnrolled($batchId, $studentId)) {
                throw new EnrolmentRefused('already');
            }
            if (bccomp($discount, $b['fee'], self::SCALE) > 0) {
                throw new EnrolmentRefused('bad_amount');
            }

            return $this->store->createEnrolment($batchId, $studentId, $b['fee'], bcadd($discount, '0', self::SCALE),
                self::schedule(bcsub($b['fee'], $discount, self::SCALE), max(1, $b['installments']), CarbonImmutable::parse($b['starts_on'])), $by);
        });
    }

    /** @return string আদায়ের সূত্র */
    public function pay(int $enrolmentId, string $amount, int $moneyAccountId, ?int $by, ?string $key = null): string
    {
        if (! is_numeric($amount) || bccomp($amount, '0', self::SCALE) <= 0) {
            throw new EnrolmentRefused('bad_amount');
        }

        return DB::transaction(function () use ($enrolmentId, $amount, $moneyAccountId, $by, $key): string {
            $e = $this->store->enrolment($enrolmentId) ?? throw new EnrolmentRefused('not_active');
            // ⓘ ফর্মে দুবার চাপা — ভর্তির সারির তালার পরে দেখা, তাই একসাথে দুই ডাকও একটাই আদায় (Tab2-এর review, CO ১৯ ডিসেম্বর)
            if ($key !== null && ($done = $this->store->paymentByKey($enrolmentId, $key)) !== null) {
                return $done;
            }
            if ($e['state'] === 'dropped') {
                throw new EnrolmentRefused('not_active');
            }
            $left = bcsub($e['net'], $e['paid'], self::SCALE);
            if (bccomp($amount, $left, self::SCALE) > 0) {
                throw new EnrolmentRefused('too_much', ['left' => $left]);
            }
            $closed = ($this->store->batch($e['batch_id'])['state'] ?? 'closed') === 'closed';

            return $this->store->takePayment($enrolmentId, bcadd($amount, '0', self::SCALE), $moneyAccountId, $closed, $by, $key);
        });
    }

    /** এক দিনের হাজিরা — ব্যাচের সব চালু ভর্তি; তালিকায় থাকলে উপস্থিত। @param list<int> $present @return int কয়জন */
    public function mark(int $batchId, string $date, array $present): int
    {
        $b = $this->store->batch($batchId) ?? throw new EnrolmentRefused('closed');
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date);
        if ($day === false || $day->toDateString() !== $date || $date < $b['starts_on'] || ($b['ends_on'] !== null && $date > $b['ends_on']) || $day->isAfter(CarbonImmutable::today())) {
            throw new EnrolmentRefused('bad_date');
        }
        $ids = $this->store->activeEnrolments($batchId);
        DB::transaction(function () use ($ids, $date, $present): void {
            foreach ($ids as $id) {
                $this->store->saveAttendance($id, $date, in_array($id, $present, true));
            }
        });

        return count($ids);
    }

    public function certify(int $enrolmentId, ?CarbonImmutable $on = null): string
    {
        return DB::transaction(function () use ($enrolmentId, $on): string {
            $e = $this->store->enrolment($enrolmentId) ?? throw new EnrolmentRefused('not_active');
            if ($e['certificate_no'] !== null) {
                throw new EnrolmentRefused('certified', ['no' => $e['certificate_no']]);
            }
            if ($e['state'] !== 'active') {
                throw new EnrolmentRefused('not_active');
            }
            $b = $this->store->batch($e['batch_id']);
            ['present' => $p, 'days' => $d] = $this->store->attendance($enrolmentId);
            $rate = $d === 0 ? '0' : bcdiv(bcmul((string) $p, '100', 4), (string) $d, 2);
            if (bccomp($rate, (string) ($b['min_attendance'] ?? '0'), 2) < 0) {
                throw new EnrolmentRefused('attendance_short', ['got' => $rate, 'need' => (string) $b['min_attendance']]);
            }
            $left = bcsub($e['net'], $e['paid'], self::SCALE);
            if (bccomp($left, '0', self::SCALE) > 0) {
                throw new EnrolmentRefused('fees_due', ['left' => $left]);
            }

            return $this->store->certify($enrolmentId, ($on ?? CarbonImmutable::today())->toDateString());
        });
    }

    public function drop(int $enrolmentId): void
    {
        DB::transaction(function () use ($enrolmentId): void {
            $e = $this->store->enrolment($enrolmentId) ?? throw new EnrolmentRefused('not_active');
            if ($e['state'] !== 'active') {
                throw new EnrolmentRefused('not_active');
            }
            $this->store->setEnrolmentState($enrolmentId, 'dropped');
        });
    }

    /**
     * ছেড়ে যাওয়া ছাত্রের অগ্রিম ফেরত — ভাগে ভাগে, ফেরতযোগ্যের বেশি নয়; ভ্যাট আনুপাতিক (শেষ ফেরতে বাকি পুরোটা)।
     * ⓘ ছেড়ে গেলে অগ্রিম আর আপনা-আপনি আয়ে যায় না (ব্যাচ বন্ধে বাদ) — ফেরত, নয়তো [[forfeit()]] (CO ১৯ ডিসেম্বর)।
     */
    public function refund(int $enrolmentId, string $amount, int $moneyAccountId, ?int $by, ?string $key = null, ?CarbonImmutable $on = null): string
    {
        if (! is_numeric($amount) || bccomp($amount, '0', self::SCALE) <= 0) {
            throw new EnrolmentRefused('bad_amount');
        }

        return DB::transaction(function () use ($enrolmentId, $amount, $moneyAccountId, $by, $key, $on): string {
            $e = $this->store->enrolment($enrolmentId) ?? throw new EnrolmentRefused('not_active');
            if ($key !== null && ($done = $this->store->paymentByKey($enrolmentId, $key)) !== null) {
                return $done;
            }
            if ($e['state'] !== 'dropped') {
                throw new EnrolmentRefused('not_dropped');
            }
            ['gross' => $gross, 'vat' => $vat] = $this->store->refundable($enrolmentId);
            $amount = bcadd($amount, '0', self::SCALE);
            if (bccomp($amount, $gross, self::SCALE) > 0) {
                throw new EnrolmentRefused('too_much_back', ['left' => $gross]);
            }
            $part = bccomp($amount, $gross, self::SCALE) === 0 ? $vat
                : \App\Core\Engines\Commission\CommissionEngine::round2(bcdiv(bcmul($amount, $vat, 8), $gross, 8));

            return $this->store->refund($enrolmentId, $amount, bcadd($part, '0', self::SCALE), $moneyAccountId, $by, $key, ($on ?? CarbonImmutable::today())->toDateString());
        });
    }

    /**
     * ছেড়ে যাওয়া ছাত্রের বাকি অগ্রিম রেখে দেওয়া (চুক্তিমতো) — নিট আয়ে। @return string আয়ে তোলা নিট
     * ⓘ একই চাবিতে দ্বিতীয় ডাক কিছু নড়ায় না, "০" ফেরায় (ফর্মে দুবার চাপা — CO ১৯ ডিসেম্বর)।
     */
    public function forfeit(int $enrolmentId, ?int $by, ?CarbonImmutable $on = null, ?string $key = null): string
    {
        return DB::transaction(function () use ($enrolmentId, $by, $on, $key): string {
            $e = $this->store->enrolment($enrolmentId) ?? throw new EnrolmentRefused('not_active');
            if ($key !== null && $this->store->paymentByKey($enrolmentId, $key) !== null) {
                return '0.0000';
            }
            if ($e['state'] !== 'dropped') {
                throw new EnrolmentRefused('not_dropped');
            }
            if (bccomp($this->store->refundable($enrolmentId)['gross'], '0', self::SCALE) <= 0) {
                throw new EnrolmentRefused('nothing_held');
            }

            return $this->store->forfeit($enrolmentId, ($on ?? CarbonImmutable::today())->toDateString(), $by, $key);
        });
    }

    public function start(int $batchId): void
    {
        DB::transaction(function () use ($batchId): void {
            $b = $this->store->batch($batchId) ?? throw new EnrolmentRefused('closed');
            if ($b['state'] !== 'open') {
                throw new EnrolmentRefused('closed');
            }
            $this->store->setBatchState($batchId, 'running');
        });
    }

    /** ব্যাচ শেষ — আগাম ফি আয়ে। @return string আয়ে তোলা যোগ */
    public function close(int $batchId, ?CarbonImmutable $on = null): string
    {
        return DB::transaction(function () use ($batchId, $on): string {
            $b = $this->store->batch($batchId) ?? throw new EnrolmentRefused('closed');
            if ($b['state'] === 'closed') {
                throw new EnrolmentRefused('closed');
            }
            $this->store->setBatchState($batchId, 'closed');

            return $this->store->recognizeAdvance($batchId, ($on ?? CarbonImmutable::today())->toDateString());
        });
    }

    /**
     * কিস্তি: সমান ভাগ (পয়সা পর্যন্ত), মাসে মাসে শুরুর দিন থেকে, শেষ কিস্তিতে বাকি।
     *
     * @return list<array{seq: int, due_on: string, amount: string}>
     */
    public static function schedule(string $net, int $count, CarbonImmutable $first): array
    {
        $each = bcadd(bcdiv($net, (string) $count, 8), '0', 2);
        $out = [];
        $left = bcadd($net, '0', 4);
        for ($i = 1; $i <= $count; $i++) {
            $amount = $i === $count ? $left : $each;
            $left = bcsub($left, $amount, 4);
            $out[] = ['seq' => $i, 'due_on' => $first->addMonthsNoOverflow($i - 1)->toDateString(), 'amount' => bcadd($amount, '0', 4)];
        }

        return $out;
    }
}
