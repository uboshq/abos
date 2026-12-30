<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\OfficeNetwork;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Api\AuthController;
use App\Models\Company;
use App\Models\LoginAttempt;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * The office network, each company's own ([[OfficeNetwork]]; platform and system admin plan of 15 Dec 2026, step B).
 */
final class ACompanyIsWorkedInOnlyFromItsOfficeNetworkTest extends TestCase
{
    use RefreshDatabase;

    private const OFFICE = '203.0.113.7';

    private const HOME = '198.51.100.9';

    private Company $company;

    private User $owner;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $this->clerk->companies()->attach($this->company->id);
        $this->clerk->switchCompany($this->company->id);
    }

    public function test_with_no_address_written_everybody_works_from_anywhere(): void
    {
        $this->assertSame([], app(OfficeNetwork::class)->here());
        $this->from_(self::HOME)->actingAs($this->clerk)->get(route('dashboard'))->assertOk();
    }

    public function test_outside_the_office_the_page_says_why_and_the_office_still_works(): void
    {
        $this->only('203.0.113.0/24');

        $this->from_(self::OFFICE)->actingAs($this->clerk)->get(route('dashboard'))->assertOk();

        // the same open session, carried home
        $this->from_(self::HOME)->get(route('dashboard'))->assertForbidden()
            ->assertSee(__('auth.office_only.title'))->assertSee(route('logout'), false);
        $this->getJson(route('dashboard'))->assertForbidden()->assertJson(['code' => 'office_network']);

        $this->assertAuthenticatedAs($this->clerk);
        // one line in the login book, not one for every page
        $this->assertSame(1, LoginAttempt::query()->where('user_id', $this->clerk->id)->where('reason', LoginAttempt::OUTSIDE_OFFICE)->count());

        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_the_phone_is_held_by_the_same_wall_and_keeps_its_key(): void
    {
        $this->only(self::OFFICE);
        $token = $this->clerk->createToken('phone', [AuthController::APP])->plainTextToken;

        $this->from_(self::HOME)->withToken($token)->getJson('/api/v1/me')->assertForbidden()
            ->assertJson(['code' => 'office_network', 'message' => __('auth.office_only.body')]);
        $this->assertSame(1, $this->clerk->tokens()->count());

        $this->from_(self::OFFICE)->withToken($token)->getJson('/api/v1/me')->assertOk();
    }

    public function test_the_owner_and_whoever_holds_the_key_work_from_anywhere(): void
    {
        $this->only(self::OFFICE);

        $this->from_(self::HOME)->actingAs($this->owner)->get(route('dashboard'))->assertOk();

        $this->clerk->givePermissionTo(Permission::findOrCreate(OfficeNetwork::KEY, 'web'));
        $this->from_(self::HOME)->actingAs($this->clerk->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_another_company_of_the_same_person_is_not_held_and_can_be_reached(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->clerk->companies()->attach($other->id);
        $this->only(self::OFFICE);

        $this->from_(self::HOME)->actingAs($this->clerk->fresh())->get(route('dashboard'))->assertForbidden()
            ->assertSee(__('auth.office_only.other_company', ['name' => $other->name()]));
        $this->post(route('company.switch'), ['company_id' => $other->id])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_the_page_keeps_good_addresses_and_refuses_wrong_or_far_too_wide_ones(): void
    {
        $this->actingAs($this->owner);
        $save = fn (?string $text) => $this->from(route('system_admin.login-ways'))->put(route('system_admin.login-ways.networks'), ['networks' => $text]);

        $save("203.0.113.7\n2001:db8:12::/48, 203.0.113.7")->assertSessionHasNoErrors();
        $this->assertSame([self::OFFICE, '2001:db8:12::/48'], $this->written());
        $this->get(route('system_admin.login-ways'))->assertOk()->assertSee('2001:db8:12::/48')->assertSee('data-way="networks"', false);

        foreach (['0.0.0.0/0', '::/0', '10.0.0.0/8', '203.0.113.0/33', '203.0.113', 'office', '203.0.113.7/'] as $wrong) {
            $save($wrong)->assertSessionHasErrors('networks');
        }
        $this->assertSame([self::OFFICE, '2001:db8:12::/48'], $this->written());

        // the switches above have their own form: saving them leaves the addresses alone
        $this->put(route('system_admin.login-ways.update'), ['ways' => ['passkey' => '1']])->assertSessionHasNoErrors();
        $this->assertSame([self::OFFICE, '2001:db8:12::/48'], $this->written());

        $save(null)->assertSessionHasNoErrors();
        $this->assertSame([], $this->written());
    }

    public function test_nobody_can_shut_themselves_out(): void
    {
        $this->clerk->givePermissionTo('system_admin.settings.manage');
        $save = fn (string $ip) => $this->from_($ip)->actingAs($this->clerk->fresh())->put(route('system_admin.login-ways.networks'), ['networks' => self::OFFICE]);

        $save(self::HOME)->assertSessionHasErrors('networks');
        $this->assertSame([], $this->written());

        $save(self::OFFICE)->assertSessionHasNoErrors();
        $this->assertSame([self::OFFICE], $this->written());
    }

    private function from_(string $ip): self
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function only(string $networks): void
    {
        app(SettingsService::class)->set(OfficeNetwork::NETWORKS, $networks);
    }

    /** @return list<string> */
    private function written(): array
    {
        return CompanyContext::forCompany($this->company->id, function (): array {
            app(SettingsService::class)->flush();

            return app(OfficeNetwork::class)->here();
        });
    }
}
