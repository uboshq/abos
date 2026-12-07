<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Engines\Audit\AuditEngine;
use App\Models\TrustedComputer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * ⭐ "এই কম্পিউটারে ৩০ দিন আর চাইবে না" — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ১১–১২)।
 *
 * ── কী বিশ্বাস করা হয়, আর কী নয় ────────────────────────────────────────
 * ⓘ কেবল **দ্বিতীয় ধাপ** বাদ পড়ে — পাসওয়ার্ড প্রতিবারই লাগে, আর তালা, খাতা সব আগের মতো। ⛔ টিক শুরুতে খালি: কেউ
 * না চাইলে কোনো কম্পিউটার বিশ্বাস পায় না (মালিকের সিদ্ধান্ত)।
 *
 * ── চাবি ─────────────────────────────────────────────────────────────
 * কুকিতে ৪০ অক্ষরের এলোমেলো চাবি (Laravel-এর কুকি নিজেও এনক্রিপ্ট করা), ডাটাবেজে কেবল তার sha256। ⓘ ডাটাবেজ ফাঁস
 * হলেও কোনো ব্রাউজার নকল করা যায় না; কুকি চুরি হলে চাবিটা কেবল **ঐ মানুষের** কোড বাদ দেয়, পাসওয়ার্ড নয়।
 *
 * ── কখন সব বাতিল ─────────────────────────────────────────────────────
 * পাসওয়ার্ড বদল (রিসেট সহ) আর দুই ধাপ বন্ধ বা নতুন করে বসানো — তিনটাই "চাবি অন্যের হাতে যেতে পারে" ধরনের ঘটনা
 * ([[forgetAll()]])। একটা একটা করে বাতিল প্রোফাইল › আমার ডিভাইস থেকে।
 */
final class TrustedComputers
{
    /** কত দিন — নমুনার "৩০ দিন"। */
    public const DAYS = 30;

    /** কুকির নাম — কেবল চাবি, আর কিছু নয়। */
    public const COOKIE = 'abos_trusted_computer';

    public function __construct(private readonly AuditEngine $audit) {}

    /**
     * এই ব্রাউজারকে ৩০ দিনের বিশ্বাস — সারি বসে, কুকি যায়।
     *
     * @param  string  $label  "Chrome · Windows" — তালিকায় চেনার জন্য
     */
    public function trust(User $user, Request $request, string $label): TrustedComputer
    {
        $token = Str::random(40);

        $row = TrustedComputer::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'label' => mb_substr($label, 0, 120),
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        // ⓘ httpOnly — পাতার কোনো স্ক্রিপ্ট চাবিটা পড়তে পারে না; secure আর SameSite কনফিগ থেকে (session-এর মতোই)
        Cookie::queue(Cookie::make(
            self::COOKIE,
            $token,
            self::DAYS * 24 * 60,
            null,
            null,
            (bool) config('session.secure'),
            true,
            false,
            (string) (config('session.same_site') ?: 'lax'),
        ));

        $this->audit->recordAction($user, 'two_step_computer_trusted');

        return $row;
    }

    /**
     * এই ব্রাউজারটা কি এই মানুষের বিশ্বস্ত — হলে শেষ ব্যবহারের সময় বসে।
     *
     * ⛔ চাবিটা অন্য মানুষের সারিতে মিললে চলে না — একই কম্পিউটারে দুজন বসলে একজনের বিশ্বাস আরেকজনের কোড বাদ দেয় না।
     */
    public function recognises(User $user, Request $request): bool
    {
        $token = (string) $request->cookie(self::COOKIE, '');

        if ($token === '' || strlen($token) > 100) {
            return false;
        }

        $row = TrustedComputer::query()
            ->live()
            ->where('user_id', $user->getKey())
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($row === null) {
            return false;
        }

        $row->forceFill(['last_used_at' => now(), 'ip_address' => $request->ip()])->save();

        return true;
    }

    /**
     * ⭐ চালু থাকা বিশ্বস্ত কম্পিউটারগুলো — প্রোফাইল › আমার ডিভাইস (নমুনা, পর্দা ২৭), নতুনটা আগে।
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, TrustedComputer>
     */
    public function liveFor(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return TrustedComputer::query()->live()->where('user_id', $user->getKey())->latest('last_used_at')->get();
    }

    /**
     * ⭐ একটা কম্পিউটার বাতিল — "আমার ডিভাইস"-এর "বাতিল"। ⛔ কেবল নিজের সারি; অন্যের public_id মেলে না → false।
     */
    public function forget(User $user, string $publicId): bool
    {
        $count = TrustedComputer::query()
            ->live()
            ->where('user_id', $user->getKey())
            ->where('public_id', $publicId)
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        if ($count > 0) {
            $this->audit->recordAction($user, 'two_step_computer_forgotten');
        }

        return $count > 0;
    }

    /**
     * এই মানুষের সব বিশ্বস্ত কম্পিউটার বাতিল — পাসওয়ার্ড বা দুই ধাপ বদলালে।
     *
     * @return int কয়টা বাতিল হলো
     */
    public function forgetAll(User $user): int
    {
        $count = TrustedComputer::query()
            ->live()
            ->where('user_id', $user->getKey())
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        if ($count > 0) {
            $this->audit->recordAction($user, 'two_step_computers_forgotten');
        }

        return $count;
    }
}
