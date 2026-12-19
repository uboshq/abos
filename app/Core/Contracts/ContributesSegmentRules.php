<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ একটা মডিউল CRM-এর ভাগে (segment) নিজের নিয়ম যোগ করে — যেমন বিউটির "শেষ আসা", "এই সেবা নিয়েছেন", "মোট খরচ"
 *   (পরিকল্পনার সারি ৭১; [[\App\Modules\Crm\Services\Segments]])। module.php-র `segment_rules`-এ নিবন্ধন।
 * ⓘ নিয়মের চাবি মডিউলের নামে শুরু, ফাঁকে `_` (ফর্মের `rules[...]`-এ বিন্দু চলে না): `beauty_last_visit_within_days`।
 * ⭐ সম্মতি: পাঠানোর সময় প্রচারণা CRM-এর খাতা দেখে ([[\App\Modules\Crm\Services\Campaigns]], ConsentRegister::mayPromote), আর এই মডিউলের
 *   নিয়ম যে ভাগে আছে সেখানে মডিউলের নিজের সম্মতিও ([[mayPromote()]]) — দুটোই "হ্যাঁ" হলে তবেই।
 * ⛔ মডিউল বন্ধ থাকলে [[segmentRules()]] ফাঁকা দেয়, আর [[applySegmentRule()]] কাউকে মেলায় না — ভুল করে সবাইকে পাঠানো নয়।
 */
interface ContributesSegmentRules
{
    /**
     * নিয়মগুলো — চাবি => লেবেল, ধরন (`days` দিনের সংখ্যা, `money` টাকা, `choice` বাছাই) আর বাছাইয়ের তালিকা।
     *
     * @return array<string, array{label: string, kind: 'days'|'money'|'choice', options?: array<int|string, string>}>
     */
    public function segmentRules(int $companyId): array;

    /** @param Builder<\App\Modules\Customer\Models\Customer> $customers `customers` টেবিলের প্রশ্ন */
    public function applySegmentRule(Builder $customers, int $companyId, string $rule, mixed $value, CarbonImmutable $now): void;

    /** এই পথে (`sms`, `email`, …) এই গ্রাহককে বিজ্ঞাপন পাঠানো যায় কি — মডিউলের নিজের সম্মতির খাতায় */
    public function mayPromote(int $customerId, string $channel): bool;
}
