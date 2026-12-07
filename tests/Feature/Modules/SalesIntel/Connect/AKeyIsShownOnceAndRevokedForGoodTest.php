<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ API চাবির পাতা — নমুনা v4-এর পর্দা ১৯ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - মেনুর একই ঠিকানা (`/sales-intel/api`) এখন আসল পাতা — "শীঘ্রই আসছে" নয়।
 * - চাবির লেখা কেবল বানানোর পরের পাতায়, একবার; ডাটাবেজে লেখা নেই, কেবল ছাপ।
 * - বাতিল চাবিতে আর কিছু ঢোকে না; বাতিল ফেরানো যায় না।
 * - সেটিংসের চাবি ছাড়া কেউ পাতা খোলে না।
 */
final class AKeyIsShownOnceAndRevokedForGoodTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_the_menu_address_opens_the_real_page(): void
    {
        $this->get('/sales-intel/api')->assertOk()->assertSee(__('sales_intel::connect.new_key'))->assertDontSee(__('sales_intel::soon.api'));
        $this->get(route('sales_intel.connect.keys.create'))->assertOk();
        // ⓘ বাকি "শীঘ্রই আসছে" পাতা যেমন ছিল
        $this->get('/sales-intel/forecast')->assertOk();
    }

    public function test_the_key_text_is_shown_once_and_never_kept(): void
    {
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'Rahman Tally', 'kind' => 'api', 'scopes' => ['read', 'secondary']])
            ->assertRedirect(route('sales_intel.connect.keys'));

        $key = ApiKey::query()->firstOrFail();
        $first = $this->get(route('sales_intel.connect.keys'))->assertOk();
        preg_match('/abos_si_[A-Za-z0-9]{40}/', $first->getContent(), $m);
        $this->assertNotEmpty($m, 'বানানোর পরে চাবির লেখা দেখানো হয়নি');
        $this->assertSame(hash('sha256', $m[0]), $key->token_hash);
        $this->assertSame(substr($m[0], -4), $key->last_four);
        $this->assertSame(['read', 'secondary'], $key->scopes);

        $this->get(route('sales_intel.connect.keys'))->assertOk()->assertDontSee($m[0]);
        $this->assertStringNotContainsString($m[0], json_encode(ApiKey::query()->firstOrFail()->getAttributes()), '⛔ চাবির লেখা ডাটাবেজে রাখা হল');
    }

    public function test_an_abos_link_key_must_name_its_distributor_and_scopes_are_checked(): void
    {
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'X', 'kind' => 'abos', 'scopes' => ['read']])->assertSessionHasErrors('distributor_id');
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'X', 'kind' => 'api', 'scopes' => ['delete_everything']])->assertSessionHasErrors('scopes.0');
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'X', 'kind' => 'api', 'scopes' => []])->assertSessionHasErrors('scopes');
        $this->assertSame(0, ApiKey::query()->count());
    }

    public function test_a_revoked_key_lets_nothing_in_and_stays_revoked(): void
    {
        [$key, $token] = ApiKey::issue(['name' => 'Old ERP', 'kind' => 'api', 'scopes' => ['read']], $this->owner->id);

        $this->post(route('sales_intel.connect.keys.revoke', $key->id))->assertRedirect(route('sales_intel.connect.keys'));
        $this->assertNotNull($key->fresh()->revoked_at);
        $this->assertSame($this->owner->id, (int) $key->fresh()->getAttribute('revoked_by'));

        $this->post(route('sales_intel.connect.keys.revoke', $key->id))->assertStatus(409);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/sales-intel/ext/products')->assertUnauthorized();
    }

    public function test_only_the_settings_key_opens_the_page(): void
    {
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        CompanyContext::forCompany(CompanyContext::id(), fn () => $clerk->givePermissionTo('sales_intel.view'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($clerk->fresh());

        $this->get('/sales-intel/api')->assertForbidden();
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'X', 'kind' => 'api', 'scopes' => ['read']])->assertForbidden();
        $this->assertSame(0, ApiKey::query()->count());
    }
}
