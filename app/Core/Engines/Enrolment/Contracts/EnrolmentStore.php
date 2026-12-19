<?php

declare(strict_types=1);

namespace App\Core\Engines\Enrolment\Contracts;

/**
 * ⭐ ভর্তি ইঞ্জিনের ডাটা-দরজা — কোর্স, ব্যাচ, ভর্তি, কিস্তি, আদায়, হাজিরা মডিউলে (বিউটি একাডেমি: bw_courses … bw_attendances)।
 *   টাকা খাতায় তোলার কাজও এখানে (মডিউল নিজের ভাউচারের পথ জানে); ইঞ্জিন কেবল কী আর কত বলে।
 */
interface EnrolmentStore
{
    /** তালা দিয়ে। @return array{fee: string, installments: int, min_attendance: string, capacity: int, state: string, starts_on: string, ends_on: ?string, active: int}|null */
    public function batch(int $batchId): ?array;

    public function isEnrolled(int $batchId, int $studentId): bool;

    /** @param list<array{seq: int, due_on: string, amount: string}> $dues @return int ভর্তির id */
    public function createEnrolment(int $batchId, int $studentId, string $fee, string $discount, array $dues, ?int $by): int;

    /** তালা দিয়ে। @return array{batch_id: int, state: string, net: string, paid: string, certificate_no: ?string}|null */
    public function enrolment(int $enrolmentId): ?array;

    /** আদায় — কিস্তিতে পুরনো থেকে বসানো আর আদায়ের ভাউচার (ব্যাচ শেষ হলে আয়ে, নইলে আগাম দায়ে)। @return string সূত্র */
    public function takePayment(int $enrolmentId, string $amount, int $moneyAccountId, bool $toIncome, ?int $by, ?string $key = null): string;

    /** একই ভর্তির একই চাবির আগের আদায়/ফেরত/বাজেয়াপ্তের সূত্র (ফর্মে দুবার চাপা), নইলে null — চাবির সাথে ভর্তিও মেলে */
    public function paymentByKey(int $enrolmentId, string $key): ?string;

    /** ছেড়ে যাওয়া ভর্তির ফেরতযোগ্য অগ্রিম (আয়ে না তোলা আদায় − আগের ফেরত), ভ্যাটের ভাগসহ। @return array{gross: string, vat: string} */
    public function refundable(int $enrolmentId): array;

    /** ফেরত: ডেবিট ২১৬১ (নিট) + ভ্যাট / ক্রেডিট টাকার খাত। @return string সূত্র */
    public function refund(int $enrolmentId, string $amount, string $vat, int $moneyAccountId, ?int $by, ?string $key, string $date): string;

    /** বাজেয়াপ্ত: বাকি অগ্রিমের নিট আয়ে (ডেবিট ২১৬১ / ক্রেডিট ৪৩৮০); ভ্যাট আদায়ের দিনেই দেওয়া। @return string আয়ে তোলা নিট */
    public function forfeit(int $enrolmentId, string $date, ?int $by, ?string $key = null): string;

    /** @return list<int> ব্যাচের চালু ভর্তি */
    public function activeEnrolments(int $batchId): array;

    public function saveAttendance(int $enrolmentId, string $date, bool $present): void;

    /** @return array{present: int, days: int} */
    public function attendance(int $enrolmentId): array;

    /** সার্টিফিকেটের নম্বর বসিয়ে ভর্তি "completed"। @return string নম্বর */
    public function certify(int $enrolmentId, string $date): string;

    public function setEnrolmentState(int $enrolmentId, string $state): void;

    public function setBatchState(int $batchId, string $state): void;

    /** ব্যাচের আগাম ফি আয়ে (ডেবিট আগাম দায় / ক্রেডিট আয়) — এখনো না তোলা আদায়গুলো। @return string যোগ */
    public function recognizeAdvance(int $batchId, string $date): string;
}
