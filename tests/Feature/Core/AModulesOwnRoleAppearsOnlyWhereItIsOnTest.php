<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\PermissionSyncer;
use App\Core\Services\RoleTemplateRegistry;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ⭐ `own_roles` (16 Dec 2026): "Commerce Manager" বসে কেবল যে কোম্পানিতে কমার্স চালু।
 * ⓘ বাকি মডিউলগুলোও একই নামে নিজের চাবি দেয় (পণ্য, ক্যাটাগরি, গ্রাহক, কুপন) — কিন্তু ভূমিকাটা কমার্সের।
 * ⛔ নইলে কমার্স ছাড়া কোম্পানিতেও (লাইভের দোকান/ডিপো) একটা অচেনা ভূমিকা দেখা দিত।
 */
final class AModulesOwnRoleAppearsOnlyWhereItIsOnTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_commerce_roles_are_made_only_where_commerce_is_on_and_carry_keys_from_every_module(): void
    {
        $this->seed(DemoSeeder::class);

        $on = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $off = Company::query()->where('code', 'FMART')->firstOrFail();

        Role::query()->whereIn('name', ['Commerce Manager', 'Commerce Staff'])->delete();
        // ⓘ কমার্স ABOS-এ ডিফল্টে চালু, Managio-তে বন্ধ (মালিক, 17 Dec 2026) — তাই দুটোই স্পষ্ট করে বসানো
        CompanyContext::forCompany((int) $on->id, fn () => app(SettingsService::class)->set('commerce.enabled', true));
        CompanyContext::forCompany((int) $off->id, fn () => app(SettingsService::class)->set('commerce.enabled', false));

        app(PermissionSyncer::class)->sync();

        $this->assertSame('commerce', app(RoleTemplateRegistry::class)->homeOf('Commerce Manager')?->code);
        $this->assertNull(app(RoleTemplateRegistry::class)->homeOf('Manager'), 'সাধারণ ভূমিকা কোনো মডিউলের নিজের হয়ে গেল');

        $manager = Role::query()->where('name', 'Commerce Manager')->where('company_id', $on->id)->first();
        $this->assertNotNull($manager, 'কমার্স চালু কোম্পানিতে ভূমিকা বসল না');
        $keys = $manager->permissions->pluck('name')->all();

        foreach (['commerce.shop.manage', 'inventory.product.create', 'master_data.manage', 'customer.view', 'promotion.coupon'] as $key) {
            $this->assertContains($key, $keys, "Commerce Manager-এ {$key} নেই");
        }

        $this->assertFalse(Role::query()->where('name', 'Commerce Manager')->where('company_id', $off->id)->exists(),
            '⛔ কমার্স বন্ধ কোম্পানিতে Commerce Manager বসল');
    }
}
