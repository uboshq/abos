<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ একজন গ্রাহকের নামে চালু গিফট কার্ড আর স্টোর ক্রেডিটের মোট জের — আগাম-ইঞ্জিনের এক-জায়গার হিসাবে ([[PrepaidEngine::balances()]])।
 *
 * ⓘ কার্ড যেখানে আছে (POS) সেখানেই থাকে; এই দরজা কেবল পড়ে। মডিউল বন্ধ থাকলে শূন্য ([[NoCustomerGiftCards]])।
 */
interface CustomerGiftCards
{
    /** চালু, মেয়াদ না-পেরোনো কার্ডের জের যোগ — টাকা, ৪ ঘর। */
    public function balanceOf(int $customerId): string;
}
