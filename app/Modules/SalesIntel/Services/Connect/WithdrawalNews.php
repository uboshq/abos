<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Models\User;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Notifications\DepotWithdrewMail;
use Throwable;

/**
 * ⭐ ডিপো সম্মতি বন্ধ করলে কাকে খবর — নমুনা v6-এর পর্দা ২৪ ("বন্ধ করলে NSM খবর পান")।
 *
 * ⓘ পান: চাবিটা যিনি বানিয়েছিলেন, আর এই কোম্পানির সক্রিয় NSM ও তার ওপরের পদ (NSM, GM, CEO) — যাঁদের ABOS-এ ব্যবহারকারী আছে।
 *   একজন একবারই পান; নিষ্ক্রিয় বা এই কোম্পানির বাইরের ব্যবহারকারী পান না; ইমেইল ছাড়া কেউ বাদ।
 * ⛔ খবর না গেলেও ডিপোর "বন্ধ" টেকে — মেইলের ভুল কেবল লগে ([[report()]]), ডিপোর উত্তর কখনো আটকায় না।
 */
final class WithdrawalNews
{
    /** NSM আর তার ওপরে — [[TeamMember::RANKS]]-এ ৫ বা বেশি */
    public const MIN_RANK = 5;

    /** @return list<int> কাদের ব্যবহারকারী-id (ক্রমে, একবার করে) */
    public function recipients(ApiKey $key): array
    {
        $positions = array_keys(array_filter(TeamMember::RANKS, fn (int $r) => $r >= self::MIN_RANK));
        $ids = TeamMember::query()->where('is_active', true)->whereIn('position', $positions)->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($key->getAttribute('created_by') !== null) {
            array_unshift($ids, (int) $key->getAttribute('created_by'));
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey((int) $key->company_id))
            ->where('email', '!=', '')->whereNotNull('email')
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return int কতজনকে পাঠানো গেল */
    public function send(ApiKey $key, string $before): int
    {
        $distributor = $key->distributor()->first(['id', 'code', 'name']);
        $sent = 0;
        foreach ($this->recipients($key) as $id) {
            $user = User::query()->find($id);
            if ($user === null) {
                continue;
            }
            try {
                $locale = in_array($user->locale, ['bn', 'en'], true) ? (string) $user->locale : 'bn';
                $user->notify(new DepotWithdrewMail([
                    'key' => (string) $key->name,
                    'distributor' => $distributor ? $distributor->code.' · '.$distributor->name : (string) $key->name,
                    'by' => (string) ($key->consent_name ?: '—'),
                    'at' => (string) $key->withdrawn_at?->format('d-m-Y H:i'),
                    'before' => $before === 'granted' ? 'granted' : 'pending',
                ], $locale));
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }
}
