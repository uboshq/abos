<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Module\ModuleRegistry;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্ল্যাটফর্ম থেকে "শুধু CRM" আর "CRM + কমার্স" কোম্পানি ([[PlatformModules::PRESETS]]; মালিক, ১৬ ডিসেম্বর ২০২৬)।
 *
 * ⓘ যা ধরে: শুধু-CRM কোম্পানিতে বিক্রি, কাউন্টার, মজুদ, কেনা বন্ধ; গ্রাহক চালু; CRM মডিউল থাকলে চালু; তালাবন্ধ (হিসাব, মূল তথ্য)
 *   চালুই থাকে। CRM + কমার্সে কমার্সও চালু (থাকলে)। দুটো ধরনই খোলার ফর্মে নেওয়া হয়।
 */
final class ThePlatformOpensACrmOnlyCompanyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['abos.platform.enabled' => true]);
        $vendor = app(CompanyProvisioner::class)->create(
            ['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true],
            CompanyProvisioner::currentBangladeshiYear(),
        );
        $this->owner = User::factory()->create(['email' => 'boss@platform.test', 'is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($vendor, $this->owner);
        $this->owner->forceFill(['current_company_id' => $vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();
        $vendor->forceFill(['platform_status' => 'vendor'])->save();
    }

    private function open(string $name, string $type): Company
    {
        $this->actingAs($this->owner)->post(route('platform.company.store'), [
            'business_name' => $name, 'business_type' => $type, 'plan_id' => PlatformPlan::query()->where('code', 'small')->firstOrFail()->id,
            'start' => 'trial', 'admin_name' => 'Admin', 'email' => strtolower(str_replace(' ', '', $name)).'@crm.test', 'mobile' => '01711000222',
        ])->assertSessionHasNoErrors();

        return Company::query()->where('name_en', $name)->firstOrFail();
    }

    private function on(Company $company, string $code): ?bool
    {
        $module = app(ModuleRegistry::class)->get($code);
        if ($module === null) {
            return null;
        }

        return CompanyContext::forCompany((int) $company->id, fn () => app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module));
    }

    public function test_a_crm_only_company_opens_with_customers_and_crm_and_without_sales_counter_or_stock(): void
    {
        $company = $this->open('Lead House', 'crm');
        $this->assertSame('crm', $company->business_type);

        foreach (['sales', 'pos', 'inventory', 'purchase', 'promotion', 'restaurant', 'service'] as $off) {
            $this->assertNotTrue($this->on($company, $off), "{$off} is on in a CRM-only company");
        }
        $this->assertTrue($this->on($company, 'customer'));
        $this->assertNotFalse($this->on($company, 'crm'), 'the CRM module is off in a CRM-only company');
        $this->assertTrue($this->on($company, 'accounts'), 'a locked module was switched off');
    }

    public function test_crm_with_commerce_keeps_commerce_on(): void
    {
        $company = $this->open('Shop And Leads', 'crm_commerce');

        $this->assertNotFalse($this->on($company, 'commerce'));
        $this->assertNotFalse($this->on($company, 'crm'));
        $this->assertNotTrue($this->on($company, 'sales'));
    }
}
