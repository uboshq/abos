<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\AnswersAnInboundReply;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\SettingsService;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\InboundReply;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Customer\Models\Customer;

/**
 * ⭐ বিউটি B4 — অতিথি "STOP" (বা "বন্ধ") লিখলে বিজ্ঞাপন বন্ধ: SMS আর হোয়াটসঅ্যাপ দুই পথেই সম্মতির নতুন "না" সারি
 *   ([[CustomerProfiles::consent()]], উৎস `reply`), আর উত্তরের খাতায় একটা সারি (ডেস্ক দেখে)।
 * ⓘ বিজ্ঞাপনের SMS-এর শেষে "বন্ধ করতে STOP লিখুন" লাইন যায় কেবল উত্তর আসার পথ চালু থাকলে ([[\App\Modules\Beauty\Retention\BeautyRetentionSource::finish()]])।
 * ⛔ সেবার খবর (মতামত চাওয়া, বুকিংয়ের রিমাইন্ডার) এতে থামে না — `optedOut()` কেবল স্পষ্ট "না" দেখে, আর এটা সেটাই লেখে।
 */
final class StopReplies implements AnswersAnInboundReply
{
    public const WORDS = ['stop', 'stop all', 'unsubscribe', "\u{09AC}\u{09A8}\u{09CD}\u{09A7}"];

    public function __construct(private readonly SettingsService $settings, private readonly CustomerProfiles $profiles) {}

    public function handles(string $phone, string $text): bool
    {
        if (! (bool) $this->settings->get('beauty.enabled', false)) {
            return false;
        }
        $word = mb_strtolower(trim($text, " \t\n\r\0\x0B.!"));
        $needle = DuplicateGuard::normalisePhone($phone);
        if (! in_array($word, self::WORDS, true) || strlen($needle) < 9) {
            return false;
        }

        $customerIds = Customer::query()->where('phone', 'like', '%'.substr($needle, -4))->get(['id', 'phone'])
            ->filter(fn (Customer $c) => DuplicateGuard::normalisePhone($c->phone) === $needle)
            ->map(fn (Customer $c) => $this->profiles->current((int) $c->id))
            ->unique()->values()->all();
        if ($customerIds === []) {
            return false;
        }

        foreach ($customerIds as $id) {
            foreach (['sms', 'whatsapp'] as $channel) {
                $this->profiles->consent((int) $id, $channel, false, ProfileConsent::REPLY, null, null);
            }
        }
        InboundReply::query()->create([
            'appointment_id' => null, 'customer_id' => $customerIds[0], 'phone' => $needle, 'body' => mb_substr(trim($text), 0, 500),
            'answer' => InboundReply::STOP, 'outcome' => InboundReply::OPTED_OUT,
        ]);

        return true;
    }
}
