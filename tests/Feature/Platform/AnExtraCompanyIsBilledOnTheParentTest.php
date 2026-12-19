<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Billing\PlatformBilling;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Services\CompanyProvisioner;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বাড়তি কোম্পানি বিলে — মূলের বিলে, প্যাকেজের বেশি প্রতিটা `extra_company_price`-এ; গ্রাহকের খোলা কোম্পানির আলাদা বিল নেই
 *   (CO, মালিকের সিদ্ধান্ত ২০ ডিসেম্বর ২০২৬)।
 */
final class AnExtraCompanyIsBilledOnTheParentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_parent_pays_for_the_extra_company_and_the_child_gets_no_bill_of_its_own(): void
    {
        config(['abos.platform.enabled' => true]);
        $plan = PlatformPlan::query()->where('code', 'small')->firstOrFail();
        $plan->forceFill(['max_companies' => 1, 'extra_company_price' => '700.00'])->save();

        $make = fn (string $code) => app(CompanyProvisioner::class)->create(['code' => $code, 'name_en' => $code.' Shop'],
            ['code' => $code.'HQ', 'name_en' => 'Main', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $root = $make('ROOT');
        $root->forceFill(['platform_status' => 'active', 'platform_plan_id' => $plan->id])->save();
        $child = $make('KID');
        $child->forceFill(['platform_status' => 'active', 'platform_parent_id' => $root->id])->save();

        $billing = app(PlatformBilling::class);
        $bill = $billing->preview($root->fresh()->load('platformPlan'), today());
        $this->assertContains('700.00', array_column($bill['lines'], 'amount'), '⛔ মূলের বিলে বাড়তি কোম্পানি নেই।');

        $this->assertFalse($billing->billable($child->fresh(), today()), '⛔ সন্তান কোম্পানির আলাদা বিল হবে।');
        $this->assertNull($billing->issue($child->fresh(), today()));
        $this->assertEquals($billing->nextBillOn($root->fresh()), $billing->nextBillOn($child->fresh()), 'সন্তানের পরের বিল = মূলের পরের বিল।');

        $plan->forceFill(['max_companies' => null])->save();
        $bill = $billing->preview($root->fresh()->load('platformPlan'), today());
        $this->assertNotContains('700.00', array_column($bill['lines'], 'amount'), 'খালি সীমা = কোনো বাড়তি নেই।');
        $this->assertTrue(Company::query()->whereKey($child->id)->exists());
    }
}
