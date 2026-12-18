<?php

declare(strict_types=1);

namespace App\Core\Engines\Consent\Contracts;

/**
 * ⭐ সম্মতি ইঞ্জিনের ডাটার দরজা — ফর্ম আর সম্মতি কোথায় থাকে, লিংক কীভাবে যায়, গোপন তথ্য দেখার লগ কোথায় বসে, তা মডিউল জানে।
 * ⓘ ইঞ্জিন ([[\App\Core\Engines\Consent\ConsentEngine]]) কোনো মডিউলের নাম জানে না; মডিউল module.php-র 'bindings'-এ বাঁধে।
 *
 * ফর্মের আকার: id, name, version, questions (list<{key,text,required}>), photo_question, is_active।
 * সম্মতির আকার: id, form_id, version, questions, signed_at (CarbonImmutable|null), phone।
 */
interface ConsentStore
{
    /** @return array<string, mixed>|null */
    public function form(int $formId): ?array;

    /** @param array<string, mixed> $attrs  @return int ফর্মের id */
    public function saveForm(?int $formId, array $attrs): int;

    /** @param array<string, mixed> $row  @return int সম্মতির id */
    public function createConsent(array $row): int;

    /** @return array<string, mixed>|null তালা দিয়ে */
    public function lockedConsent(int $consentId): ?array;

    /** @param array<string, ?string> $answers */
    public function writeSigned(int $consentId, array $answers, string $signature, string $signerName, bool $photoConsent): void;

    /** @return list<int> এই বুকিংয়ে যে ফর্মগুলো সই হয়েছে */
    public function signedFormIds(int $bookingId): array;

    /** গ্রাহককে পূরণের লিংক পাঠানো (SMS ইত্যাদি) */
    public function sendLink(int $consentId): void;

    /** গোপন উত্তর কে কখন দেখলেন — প্রতিটা দেখা */
    public function logSensitiveView(int $consentId, ?int $userId): void;
}
