<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * মাস্টার তালিকার একটা রেকর্ড — [[MasterListService]] যা ডাকে, তার চুক্তি।
 *
 * ── কেন একটা চুক্তি ────────────────────────────────────────────────
 * সার্ভিসটা একটাই দরজা, আর প্রতিটা তালিকার মডেল আসে `class-string`
 * হিসেবে। ধরন ছিল শুধু `Model`, তাই PHPStan জানত না যে `makeDefault()`,
 * `auditAction()` আর `supportsDefault()` আসলেই আছে — ছয়টা ডাক baseline-এ
 * চুপ করে ছাড় পাচ্ছিল (৮ ডিসেম্বর ২০২৬)। ⚠️ ছাড় মানে কেউ নতুন তালিকা
 * জুড়লে আর trait ভুলে গেলে ভুলটা প্রথম ধরা পড়ত চলমান পর্দায়।
 *
 * ⓘ পদ্ধতিগুলো লেখে [[IsMasterRecord]] (ডিফল্ট) আর [[IsAudited]] (অডিট);
 * trait ব্যবহার করা প্রতিটা মডেল এই চুক্তি ঘোষণা করে।
 *
 * ⛔ `withTrashed()` এখানে নেই, ইচ্ছা করে: ডকুমেন্টের তিনটা মাস্টার
 * (ধরন, শ্রেণি, মেটাডেটা ঘর) SoftDeletes ব্যবহার করে না, তাই সেটা
 * প্রতিশ্রুতি দিলে মিথ্যা হত।
 */
interface MasterRecord
{
    /** এই তালিকায় "ডিফল্ট" বলে কিছু আছে কি না (`is_default` ঘর)। */
    public static function supportsDefault(): bool;

    /** এই রেকর্ডটাকে ডিফল্ট করা — আগেরটা নেমে যায়। */
    public function makeDefault(): static;

    /** অডিটে একটা হাতের কাজ লেখা (যেমন জোর করে বসানো ডুপ্লিকেট)। */
    public function auditAction(string $action, ?string $reason = null): void;
}
