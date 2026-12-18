<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Support\TokenDoorKey;

/**
 * ⭐ টোকেন-লিংকের এক ধরনের দরজা — কোটেশনের উত্তর, জরিপ, বুকিং, ভাগ করা কাগজ, পেমেন্ট লিংক, মেরামতের খোঁজ…
 *   (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — মডিউল এটা লেখে, [[\App\Http\Middleware\TokenDoor]] রুটে বসায়।
 *
 * ⓘ কোর কোনো মডিউলের নাম জানে না: রুট নিজে বলে কোন ধরন (`TokenDoor::for(QuoteLinkDoor::class)`), আর ধরন নিজে বলে কোন
 *   মডিউলের — দরজা সেই মডিউলের সুইচ আর লাইসেন্স দেখে।
 * ⛔ [[open()]] **মেয়াদ, বাতিল আর বন্ধ** নিজে দেখবে — null মানে দরজা বন্ধ, আর কে কেন বন্ধ তা বাইরে বলা হয় না (সব ৪০৪)।
 */
interface OpensByToken
{
    /** কোন মডিউলের দরজা — সুইচ বা লাইসেন্স বন্ধ হলে ৪০৪ */
    public function module(): string;

    /** রুটের কোন অংশে টোকেন (সাধারণত `token`) */
    public function tokenParameter(): string;

    /** টোকেনের আকার (পুরো মিল, যেমন `/^[A-Za-z0-9]{40}$/`) — না মিললে খাতা খোঁজাই হয় না */
    public function shape(): string;

    /** এক লাইনে কেন লগইন ছাড়া খোলা আর কী দেখায় — পর্যালোচকের জন্য (EveryRouteIsGuardedTest পড়ে) */
    public function reason(): string;

    /** টোকেন মিললে, আর মেয়াদ-বাতিল-বন্ধ না হলে তবেই চাবি; নইলে null */
    public function open(string $token): ?TokenDoorKey;
}
