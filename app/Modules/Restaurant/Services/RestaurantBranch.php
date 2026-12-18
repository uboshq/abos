<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\UserDataScope;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ রেস্টুরেন্টের "এই শাখা" — একটাই জায়গায়।
 *
 * মেঝে, অর্ডার, বুকিং আর অপচয় সব এক শাখার কাজ। চলতি শাখা না থাকলে,
 * বা মানুষটার নাগালের বাইরে হলে, তালিকা খালি আসে (৫০০ নয়), আর লেখার
 * পথে ফর্মের ভুল হিসেবে কথাটা বলা হয়।
 */
final class RestaurantBranch
{
    /** চলতি শাখা — মানুষটার নাগালে থাকলে; নইলে null। */
    public static function current(): ?int
    {
        $id = CompanyContext::branchId();

        return $id !== null && self::allowed((int) $id) ? (int) $id : null;
    }

    /** লেখার পথে — শাখা ছাড়া অর্ডার/বুকিং/অপচয় লেখা যায় না। */
    public static function required(): int
    {
        return self::current() ?? throw ValidationException::withMessages(['branch' => __('restaurant::orders.no_branch')]);
    }

    public static function allowed(int $id): bool
    {
        return app(DataScope::class)->allows(auth()->user(), UserDataScope::BRANCH, $id);
    }

    /**
     * এই কোম্পানির যে শাখাগুলো মানুষটার নাগালে।
     *
     * @return Collection<int, Branch>
     */
    public static function reachable(): Collection
    {
        return Branch::query()->where('company_id', CompanyContext::id())->orderBy('id')->get()
            ->filter(fn (Branch $b) => self::allowed((int) $b->id))->values();
    }
}
