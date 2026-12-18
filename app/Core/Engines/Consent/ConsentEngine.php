<?php

declare(strict_types=1);

namespace App\Core\Engines\Consent;

use App\Core\Engines\Consent\Contracts\ConsentStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ⭐ সম্মতি ইঞ্জিন — সেবার আগের ফর্ম, এক জায়গায় (মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু")।
 *
 * কাজ: ফর্মের সংস্করণ (প্রশ্ন বদলালে বাড়ে; সই-করা সম্মতি নিজের সংস্করণের প্রশ্ন রাখে), খোলা + লিংক, উত্তর আর সই (একবারই),
 * "শুরুর আগে ফর্ম বাধ্যতামূলক" যাচাই ([[missingBeforeStart()]] — BookingFlow "in_service"-এর আগে ডাকা হয়),
 * আর গোপন তথ্য কে দেখলেন তার লগ ([[viewSensitive()]])।
 *
 * ⓘ ডাটা [[ConsentStore]] দিয়ে; ইঞ্জিন কোনো মডিউলের নাম জানে না; "না" বলে কারণের কোডে ([[ConsentRefused]])।
 */
final class ConsentEngine
{
    public const ANSWERS = ['yes', 'no'];

    /** ক্যানভাসের PNG data URL-এর সর্বোচ্চ মাপ */
    public const SIGNATURE_MAX = 400000;

    public function __construct(private readonly ConsentStore $store) {}

    /**
     * ফর্ম রাখা — প্রশ্ন প্রতি লাইনে একটা, শেষে "*" = বাধ্যতামূলক উত্তর। প্রশ্ন বা ছবির প্রশ্ন বদলালে সংস্করণ বাড়ে।
     *
     * @return int ফর্মের id
     */
    public function saveForm(?int $formId, string $name, string $questionsText, bool $photoQuestion, bool $active = true, ?int $by = null): int
    {
        $questions = self::parseQuestions($questionsText);
        if ($questions === [] || trim($name) === '') {
            throw new ConsentRefused('need_questions', 'questions');
        }
        $old = $formId === null ? null : $this->store->form($formId);
        $version = $old === null ? 1 : ((int) $old['version'] + (($old['questions'] !== $questions || (bool) $old['photo_question'] !== $photoQuestion) ? 1 : 0));

        return $this->store->saveForm($formId, [
            'name' => mb_substr(trim($name), 0, 120), 'version' => $version, 'questions' => $questions,
            'photo_question' => $photoQuestion, 'is_active' => $active, 'created_by' => $by,
        ]);
    }

    /**
     * গ্রাহকের জন্য একটা সম্মতি খোলা — ফর্মের এখনকার সংস্করণ আর প্রশ্ন সঙ্গে যায়; ফোন থাকলে লিংক পাঠানো।
     *
     * @param  array<string, mixed>  $for  branch_id, customer_id, booking_id, ticket_id, signer_name, phone, created_by
     * @return int সম্মতির id
     */
    public function open(int $formId, array $for): int
    {
        $form = $this->store->form($formId);
        if ($form === null || ! $form['is_active']) {
            throw new ConsentRefused('form_off', 'form_id');
        }
        $digits = preg_replace('/\D+/', '', (string) ($for['phone'] ?? '')) ?? '';
        $phone = strlen($digits) >= 10 ? substr($digits, -11) : null;

        $id = $this->store->createConsent([
            ...$for, 'form_id' => $formId, 'version' => (int) $form['version'], 'questions' => $form['questions'],
            'phone' => $phone, 'token' => Str::random(48),
        ]);
        if ($phone !== null) {
            $this->store->sendLink($id);
        }

        return $id;
    }

    /**
     * উত্তর আর সই — একবারই; বাধ্যতামূলক প্রশ্নের উত্তর, নাম আর সই না থাকলে থামে।
     *
     * @param  array<string, mixed>  $answers  [key => yes|no]
     */
    public function sign(int $consentId, array $answers, string $signerName, ?string $signature, bool $photoConsent): void
    {
        DB::transaction(function () use ($consentId, $answers, $signerName, $signature, $photoConsent): void {
            $c = $this->store->lockedConsent($consentId);
            if ($c === null || $c['signed_at'] !== null) {
                throw new ConsentRefused('already');
            }
            $clean = [];
            foreach ((array) $c['questions'] as $q) {
                $a = $answers[$q['key']] ?? null;
                $a = in_array($a, self::ANSWERS, true) ? $a : null;
                if ($a === null && ($q['required'] ?? false)) {
                    throw new ConsentRefused('answer_needed', 'answers.'.$q['key']);
                }
                $clean[$q['key']] = $a;
            }
            if (trim($signerName) === '') {
                throw new ConsentRefused('name_needed', 'signer_name');
            }
            if ($signature === null || ! self::isSignature($signature)) {
                throw new ConsentRefused('sign_needed', 'signature');
            }
            $this->store->writeSigned($consentId, $clean, $signature, mb_substr(trim($signerName), 0, 80), $photoConsent);
        });
    }

    /**
     * ⭐ "শুরুর আগে ফর্ম বাধ্যতামূলক" — বুকিংয়ের সেবাগুলোর ফর্মের মধ্যে যেগুলো এখনো সই হয়নি; ফাঁকা = শুরু করা যায়।
     *
     * @param  list<int>  $requiredFormIds
     * @return list<int>
     */
    public function missingBeforeStart(int $bookingId, array $requiredFormIds): array
    {
        $required = array_values(array_unique(array_filter(array_map('intval', $requiredFormIds))));

        return $required === [] ? [] : array_values(array_diff($required, $this->store->signedFormIds($bookingId)));
    }

    /** গোপন উত্তর দেখা — আগে লগ, তারপর দেখানো (লগ ছাড়া দেখা নেই) */
    public function viewSensitive(int $consentId, ?int $userId): void
    {
        $this->store->logSensitiveView($consentId, $userId);
    }

    /**
     * @return list<array{key: string, text: string, required: bool}>
     */
    public static function parseQuestions(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || trim($line, '* ') === '') {
                continue;
            }
            $out[] = ['key' => 'q'.(count($out) + 1), 'text' => mb_substr(trim(rtrim($line, '* ')), 0, 200), 'required' => str_ends_with($line, '*')];
        }

        return $out;
    }

    /** ক্যানভাসের PNG (data URL) — আসল PNG কি না, আর মাপের ভেতরে কি না */
    public static function isSignature(string $value): bool
    {
        if (strlen($value) > self::SIGNATURE_MAX || ! str_starts_with($value, 'data:image/png;base64,')) {
            return false;
        }
        $raw = base64_decode(substr($value, 22), true);

        return $raw !== false && strlen($raw) > 200 && str_starts_with($raw, "\x89PNG\r\n\x1a\n");
    }
}
