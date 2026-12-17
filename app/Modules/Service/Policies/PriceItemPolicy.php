<?php

declare(strict_types=1);

namespace App\Modules\Service\Policies;

use App\Models\User;
use App\Modules\Service\Models\PriceItem;

/** ⭐ S5 — দামের তালিকা: দেখা সবার (জব দেখার চাবি), বদলানো `service.price.manage`; মোছা নয় — বন্ধ করা যায় */
class PriceItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('service.job.view');
    }

    public function view(User $user, PriceItem $item): bool
    {
        return $user->can('service.job.view');
    }

    public function create(User $user): bool
    {
        return $user->can('service.price.manage');
    }

    public function update(User $user, PriceItem $item): bool
    {
        return $user->can('service.price.manage');
    }

    public function delete(User $user, PriceItem $item): bool
    {
        return false;
    }
}
