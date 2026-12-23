<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Support\CompanyContext;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কাউন্টারের তত্ত্বাবধায়ক-অনুমোদন (POS supervisor override) — গাইডের বেশি দামে পুরনো ফোন কেনা আর হাতে-লেখা কার্ড স্লিপ।
 *
 * ⛔ ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬ (CO-র সিদ্ধান্ত): আগে যেকোনো সহকর্মীর পিন চলত — দুই ক্যাশিয়ার মিলে দোকানের টাকা
 *   বের করতে পারত, অথচ পর্দা বলত "ম্যানেজারের পিন"। এখন অনুমোদক [[PERMISSION]] চাবিধারী, এই কোম্পানিতে সক্রিয়, আর নিজে নন।
 * ⓘ ড্রয়ারের সাক্ষী আর শিফট-খোলার দাতা আগের মতোই যে কেউ (চার চোখ) — [[ShiftMovements::witnessesFor()]]।
 * ⓘ চাবিধারী কেউ না থাকলে দরজা চুপচাপ খোলে না — পর্দা বলে "অনুমোদনের অধিকার যাঁর আছে তাঁকে ডাকুন"।
 */
final class CounterOverride
{
    public const PERMISSION = 'pos.override.approve';

    /**
     * আমি ছাড়া যাঁরা অনুমোদন দিতে পারেন
     *
     * @return Collection<int, User>
     */
    public function approversFor(int $me): Collection
    {
        $company = (int) CompanyContext::id();

        // ⛔ সাক্ষীর তালিকা কেবল id আর নাম তোলে — `is_active` সেখানে null, তাই পুরো সারি আবার পড়া (Mac run sl2: তালিকা খালি আসছিল)
        $ids = app(ShiftMovements::class)->witnessesFor($me)->pluck('id');

        return User::query()->whereKey($ids)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u): bool => $this->mayApprove($u, $company))
            ->values();
    }

    /**
     * ⛔ পিনের আগে ডাকুন — চাবি নেই এমন কারও পিন অনুমান করার সুযোগও নয়।
     */
    public function assertMayApprove(int $approverId, string $field, string $selfMessage): void
    {
        if ($approverId === (int) auth()->id()) {
            throw ValidationException::withMessages([$field => $selfMessage]);
        }

        $approver = User::query()->find($approverId);
        if ($approver === null || ! $this->mayApprove($approver, (int) CompanyContext::id())) {
            throw ValidationException::withMessages([$field => __('sales::counter.override_needs_right', ['name' => $approver->name ?? ''])]);
        }
    }

    private function mayApprove(User $user, int $company): bool
    {
        return $company > 0 && $user->is_active && $user->canInCompany($company, self::PERMISSION);
    }
}
