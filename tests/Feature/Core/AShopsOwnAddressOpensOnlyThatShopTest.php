<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\CompanyProvisioner;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ এক দোকানের নিজের ঠিকানা — মালিক, ১৪ ডিসেম্বর ২০২৬: "https://mgc.ubosbd.com এই লিংকে শুধুমাত্র মিস্টার গ্যাজেট
 * সিটির বিজনেসটাই করবে, অন্য কোনো বিজনেস যাতে না করে।" ([[HostCompany]])
 */
final class AShopsOwnAddressOpensOnlyThatShopTest extends TestCase
{
    use RefreshDatabase;

    private Company $shop;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = $this->company('SHP');
        $this->other = $this->company('OTH');
        config(['abos.host_companies' => 'shop.test=SHP']);
    }

    private function company(string $code): Company
    {
        return app(CompanyProvisioner::class)->create(
            ['code' => $code, 'name_en' => $code.' Shop'],
            ['code' => $code.'HQ', 'name_en' => 'Head Office', 'is_default' => true],
            CompanyProvisioner::currentBangladeshiYear(),
        );
    }

    private function memberOf(Company ...$companies): User
    {
        $user = User::factory()->create(['is_active' => true]);
        foreach ($companies as $company) {
            $user->companies()->attach($company->id, ['is_active' => true]);
        }
        $user->forceFill(['current_company_id' => end($companies)->id])->save();

        return $user;
    }

    public function test_someone_from_another_business_is_signed_out_with_a_plain_reason(): void
    {
        $stranger = $this->memberOf($this->other);

        $this->actingAs($stranger)->get('http://shop.test/')
            ->assertRedirect()->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_a_person_of_both_always_works_in_the_shop_at_its_address(): void
    {
        $both = $this->memberOf($this->shop, $this->other);
        $this->assertSame($this->other->id, $both->current_company_id);

        $this->actingAs($both)->get('http://shop.test/');

        $this->assertAuthenticatedAs($both);
        $this->assertSame($this->shop->id, (int) $both->fresh()->current_company_id, 'এই ঠিকানায় চলতি কোম্পানি দোকানটাই');
    }

    public function test_other_addresses_are_untouched(): void
    {
        $both = $this->memberOf($this->shop, $this->other);

        $this->actingAs($both)->get('http://managio.test/');

        $this->assertAuthenticatedAs($both);
        $this->assertSame($this->other->id, (int) $both->fresh()->current_company_id);
    }

    public function test_the_platform_does_not_open_at_a_shops_address(): void
    {
        config(['abos.platform.enabled' => true]);
        $both = $this->memberOf($this->shop, $this->other);

        $this->actingAs($both)->get('http://shop.test/platform')->assertNotFound();
    }

    public function test_an_unknown_code_lets_nobody_in(): void
    {
        config(['abos.host_companies' => 'shop.test=NOPE']);
        $both = $this->memberOf($this->shop, $this->other);

        $this->actingAs($both)->get('http://shop.test/')->assertRedirect();

        $this->assertGuest();
    }
}
