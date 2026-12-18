<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৬ — একজনের খোলা লিড আর সুযোগ একসাথে আরেকজনের হাতে (কেউ চলে গেলে, ছুটিতে, এলাকা বদলালে)।
 *
 * ⓘ লিড আর সুযোগ বিক্রয়ের জিনিস, তাই লেখে বিক্রয় ([[SalesHandoverService]]); CRM কেবল জিজ্ঞেস করে ([[HandoverController]])।
 *   বিক্রয় বন্ধ থাকলে [[NoSalesHandover]] — কিছু নেই, কিছু সরে না।
 * ⛔ কেবল যা হাতবদলকারী নিজে দেখেন (শাখার দেয়াল), কেবল খোলা (লিড: হারানো বা গ্রাহক-হওয়া নয়; সুযোগ: জেতা বা হারা নয়)।
 */
interface SalesHandover
{
    /**
     * একজনের হাতে খোলা কয়টা — `null` মানে বিক্রয় নেই
     *
     * @return array{leads: int, deals: int}|null
     */
    public function openOf(User $actor, int $userId): ?array;

    /**
     * হাতবদল — যা সরল তার id; নতুন মালিক লিড বা সুযোগ নিতে পারেন না হলে InvalidArgumentException।
     * ⓘ নতুন মালিক যে সারি নিজে দেখতে পান না (শাখার দেয়াল), সেটা সরে না — `skipped`-এ গোনা (অনাথ লিড নয়)।
     *
     * @return array{leads: list<int>, deals: list<int>, skipped: int}
     */
    public function handOver(User $actor, int $fromUserId, int $toUserId, bool $leads, bool $deals): array;

    /**
     * কাকে দেওয়া যায় — লিড বা সুযোগ দেখার চাবিওয়ালা সক্রিয় সদস্য
     *
     * @return array<int, string> id => নাম
     */
    public function receivers(): array;
}
