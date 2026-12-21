<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * ⓘ ডেমোর মালিক super_admin — প্রতিটা চাবি তাঁর **ভূমিকা** দিয়ে আসে, তাই `revokePermissionTo()` (কেবল সরাসরি দেওয়া চাবি)
 *   কিছুই কাড়ে না, পাতা খোলাই থাকে (rt21v2, 21 Dec 2026: "Expected 403 but received 200")। এখানে চাবিটা মানুষ আর তাঁর
 *   প্রতিটা ভূমিকা — দুই জায়গা থেকেই যায়, তারপর spatie-র ক্যাশ ভুলে নতুন মানুষ ফেরত আসে।
 */
trait TakesKeysAway
{
    /** @param string|list<string> $keys */
    protected function takeKeys(User $user, string|array $keys): User
    {
        $keys = (array) $keys;
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }

        $user->revokePermissionTo($keys);
        foreach ($user->roles()->get() as $role) {
            $role->revokePermissionTo($keys);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $fresh = $user->fresh();
        $this->actingAs($fresh);

        return $fresh;
    }
}
