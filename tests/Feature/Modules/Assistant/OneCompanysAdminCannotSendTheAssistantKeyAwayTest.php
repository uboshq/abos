<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Assistant;

use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬: সহকারীর চাবি সার্ভারের .env-এর, সব কোম্পানির এক — আর প্রতিটা প্রশ্নে তা যায়
 *    `assistant.model_url`-এ। ঠিকানা কোম্পানির সেটিং ছিল, তাই এক কোম্পানির সুপার অ্যাডমিন (ভাড়ার Managio-য় দোকানের মালিক) নিজের
 *    সার্ভারের ঠিকানা বসিয়ে চাবিটা নিজের কাছে আনাতে পারতেন। এখন ঠিকানা গোটা ব্যবস্থার: কেবল সব কোম্পানির মালিক বদলান।
 */
final class OneCompanysAdminCannotSendTheAssistantKeyAwayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_assistant_address_is_one_for_the_whole_system_and_only_the_owner_of_all_changes_it(): void
    {
        $this->seed(DemoSeeder::class);
        $settings = app(SettingsService::class);
        $this->assertTrue($settings->isProductWide('assistant.model_url'));

        $companies = Company::query()->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(2, $companies->count());
        [$a, $b] = [$companies[0], $companies[1]];

        $person = User::factory()->create(['is_active' => true]);
        $role = Role::query()->where('company_id', $a->id)->where('name', PermissionSyncer::SUPER_ADMIN_ROLE)->firstOrFail();
        CompanyContext::forCompany($a->id, fn () => $person->assignRole($role));
        $person->companies()->syncWithoutDetaching([$a->id]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        CompanyContext::set($a->id, $a->defaultBranch()?->id);
        $this->assertFalse($settings->mayChange('assistant.model_url', $person->fresh()),
            '⛔ এক কোম্পানির সুপার অ্যাডমিন সহকারীর ঠিকানা (আর তাই সার্ভারের চাবি কোথায় যায়) বদলাতে পারেন।');

        // ⓘ একটাই উত্তর — যেকোনো কোম্পানিতে বসে লিখলেও ব্যবস্থার সারিতে, আর অন্য কোম্পানি সেটাই পড়ে
        $settings->set('assistant.model_url', 'https://ai.office.test');
        $this->assertSame(1, DB::table('settings')->whereNull('company_id')->where('key', 'assistant.model_url')->count());
        CompanyContext::set($b->id, $b->defaultBranch()?->id);
        $this->assertSame('https://ai.office.test', app(SettingsService::class)->get('assistant.model_url'));
    }
}
