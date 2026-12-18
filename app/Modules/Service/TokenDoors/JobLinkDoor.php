<?php

declare(strict_types=1);

namespace App\Modules\Service\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Service\Models\JobCard;

/**
 * ⭐ মেরামতের কার্ডের লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — `/repair/{code}` আর তার নিচের পথ।
 *
 * ⓘ চাবি কার্ডের public_id (UUID)। কার্ড মুছে গেলে লিংক মরা; কোম্পানি, শাখা আর মডিউলের পাহারা [[TokenDoor]]-এর।
 * ⓘ কার্ডের লিংকের আলাদা মেয়াদ খাতায় নেই — কার্ড যতদিন, লিংক ততদিন (আগের মতোই)।
 */
final class JobLinkDoor implements OpensByToken
{
    public function module(): string
    {
        return 'service';
    }

    public function tokenParameter(): string
    {
        return 'code';
    }

    public function shape(): string
    {
        return '/^[0-9a-f-]{36}$/i';
    }

    public function reason(): string
    {
        return 'গ্রাহকের মেরামতের কার্ডের লিংক — কেবল সেই কার্ডের ধাপ, প্রস্তাবে সম্মতি, মতামত, নিতে আসার সময় আর "গ্রাহককে দেখাও" ছবি';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $job = JobCard::query()->withoutGlobalScopes()->where('public_id', $token)->whereNull('deleted_at')->first();

        return $job === null ? null
            : new TokenDoorKey((int) $job->company_id, $job->branch_id === null ? null : (int) $job->branch_id, $job);
    }
}
