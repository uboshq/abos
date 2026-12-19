<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Restaurant\Models\Equipment;
use App\Modules\Restaurant\Models\GuestProfile;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\OnlineChannel;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Restaurant route coverage, 20 Dec 2026: the edit/update doors no test had opened.
 *
 * What it holds: equipment, guest profile, online channel and menu card each open their edit page,
 * an update keeps what was sent and refuses what the store form refuses, and a person without the
 * module's manage key cannot open or send the form. The restaurant settings page saves a plain
 * number, ignores junk, and never flips the module switch itself.
 *
 * Routes: restaurant.equipment.edit/update, restaurant.guest.edit/update, restaurant.online.edit/update,
 * restaurant.card.update, restaurant.settings.update.
 */
final class TheRestaurantEditFormsKeepWhatTheySaveTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('restaurant.enabled', true);
    }

    public function test_equipment_edit_opens_and_update_keeps_the_change(): void
    {
        $this->post(route('restaurant.equipment.store'), ['name' => 'Walk-in fridge', 'status' => 'working', 'service_every_days' => 90])
            ->assertRedirect(route('restaurant.equipment.index'));
        $item = Equipment::query()->sole();

        $this->get(route('restaurant.equipment.edit', ['equipment' => $item->id]))->assertOk()->assertSee('Walk-in fridge');

        $this->put(route('restaurant.equipment.update', ['equipment' => $item->id]), ['name' => 'Walk-in fridge 2', 'status' => 'down',
            'service_every_days' => 30, 'location' => 'Back kitchen'])->assertRedirect(route('restaurant.equipment.index'));
        $item->refresh();
        $this->assertSame(['Walk-in fridge 2', Equipment::DOWN, 30, 'Back kitchen'],
            [$item->name, $item->status, (int) $item->service_every_days, $item->location]);

        $this->put(route('restaurant.equipment.update', ['equipment' => $item->id]), ['name' => '', 'status' => 'melted'])
            ->assertSessionHasErrors(['name', 'status']);
        $this->assertSame('Walk-in fridge 2', $item->fresh()->name, 'A refused update must leave the row as it was.');

        $viewer = $this->staff(['restaurant.view']);
        $this->actingAs($viewer)->get(route('restaurant.equipment.edit', ['equipment' => $item->id]))->assertForbidden();
        $this->actingAs($viewer)->put(route('restaurant.equipment.update', ['equipment' => $item->id]), ['name' => 'X', 'status' => 'working'])
            ->assertForbidden();
        $this->assertSame('Walk-in fridge 2', $item->fresh()->name);
    }

    public function test_guest_edit_opens_and_update_never_moves_the_profile_to_another_customer(): void
    {
        $customers = Customer::query()->orderBy('id')->take(2)->get();
        $this->assertCount(2, $customers, 'The demo needs two customers or this test checks nothing.');

        $this->post(route('restaurant.guest.store'), ['customer_id' => $customers[0]->id, 'diet' => 'halal', 'allergies' => 'prawn'])->assertRedirect();
        $guest = GuestProfile::query()->sole();

        $this->get(route('restaurant.guest.edit', ['guest' => $guest->id]))->assertOk();

        $this->put(route('restaurant.guest.update', ['guest' => $guest->id]), ['customer_id' => $customers[1]->id, 'diet' => 'vegan',
            'allergies' => 'peanut', 'seating' => 'Window'])->assertRedirect(route('restaurant.guest.index'));
        $guest->refresh();
        $this->assertSame(['vegan', 'peanut', 'Window'], [$guest->diet, $guest->allergies, $guest->seating]);
        $this->assertSame($customers[0]->id, (int) $guest->customer_id, 'An update must not hand the profile to another customer.');

        $this->put(route('restaurant.guest.update', ['guest' => $guest->id]), ['diet' => 'raw_meat_only'])->assertSessionHasErrors('diet');
        $this->assertSame('vegan', $guest->fresh()->diet);

        $viewer = $this->staff(['restaurant.view']);
        $this->actingAs($viewer)->get(route('restaurant.guest.edit', ['guest' => $guest->id]))->assertForbidden();
        $this->actingAs($viewer)->put(route('restaurant.guest.update', ['guest' => $guest->id]), ['diet' => 'any'])->assertForbidden();
        $this->assertSame('vegan', $guest->fresh()->diet);
    }

    public function test_channel_edit_opens_and_update_keeps_the_commission_cap(): void
    {
        $this->post(route('restaurant.online.store'), ['kind' => 'foodpanda', 'name' => 'Foodpanda Gulshan', 'commission_pct' => '25', 'is_active' => '1'])
            ->assertRedirect(route('restaurant.online.index'));
        $channel = OnlineChannel::query()->sole();

        $this->get(route('restaurant.online.edit', ['channel' => $channel->id]))->assertOk()->assertSee('Foodpanda Gulshan');

        $this->put(route('restaurant.online.update', ['channel' => $channel->id]), ['kind' => 'foodpanda', 'name' => 'Foodpanda Banani',
            'commission_pct' => '30'])->assertRedirect(route('restaurant.online.index'));
        $channel->refresh();
        $this->assertSame('Foodpanda Banani', $channel->name);
        $this->assertSame('30.00', (string) $channel->commission_pct);
        $this->assertFalse((bool) $channel->is_active, 'An unticked box on the edit form switches the channel off.');

        $this->put(route('restaurant.online.update', ['channel' => $channel->id]), ['kind' => 'foodpanda', 'name' => 'Too greedy', 'commission_pct' => '80'])
            ->assertSessionHasErrors('commission_pct');
        $this->assertSame('30.00', (string) $channel->fresh()->commission_pct);

        $viewer = $this->staff(['restaurant.view']);
        $this->actingAs($viewer)->get(route('restaurant.online.edit', ['channel' => $channel->id]))->assertForbidden();
        $this->actingAs($viewer)->put(route('restaurant.online.update', ['channel' => $channel->id]), ['kind' => 'foodpanda', 'name' => 'X',
            'commission_pct' => '1'])->assertForbidden();
        $this->assertSame('Foodpanda Banani', $channel->fresh()->name);
    }

    public function test_card_update_keeps_the_change_and_its_code_stays_unique(): void
    {
        $this->post(route('restaurant.card.store'), ['code' => 'day', 'name_en' => 'All day', 'channel' => 'all', 'days' => [1, 2, 3, 4, 5, 6, 7]])
            ->assertRedirect();
        $this->post(route('restaurant.card.store'), ['code' => 'night', 'name_en' => 'Night', 'channel' => 'all', 'days' => [1, 2, 3, 4, 5, 6, 7]])
            ->assertRedirect();
        $card = MenuCard::query()->where('code', 'DAY')->firstOrFail();

        $this->put(route('restaurant.card.update', $card->id), ['code' => 'lunch', 'name_en' => 'Lunch', 'channel' => 'dine_in',
            'days' => [5, 1, 1], 'starts_at' => '12:00', 'ends_at' => '15:00'])->assertRedirect(route('restaurant.card.show', $card->id));
        $card->refresh();
        $this->assertSame(['LUNCH', 'Lunch', 'dine_in', '15'], [$card->code, $card->name_en, $card->channel, (string) $card->days]);
        $this->assertFalse((bool) $card->is_active, 'An unticked box on the edit form takes the card off.');

        $this->put(route('restaurant.card.update', $card->id), ['code' => 'night', 'name_en' => 'Clash', 'channel' => 'all', 'days' => [1]])
            ->assertSessionHasErrors('code');
        $this->put(route('restaurant.card.update', $card->id), ['code' => 'lunch', 'name_en' => 'Bad', 'channel' => 'all', 'days' => [1],
            'starts_at' => '12:00', 'ends_at' => '12:00'])->assertSessionHasErrors('ends_at');
        $this->assertSame('Lunch', $card->fresh()->name_en, 'A refused update must leave the card as it was.');

        $viewer = $this->staff(['restaurant.view']);
        $this->actingAs($viewer)->put(route('restaurant.card.update', $card->id), ['code' => 'lunch', 'name_en' => 'X', 'channel' => 'all', 'days' => [1]])
            ->assertForbidden();
        $this->assertSame('Lunch', $card->fresh()->name_en);
    }

    public function test_settings_update_saves_a_number_ignores_junk_and_never_flips_the_switch(): void
    {
        $settings = app(SettingsService::class);

        $this->from(route('restaurant.settings'))
            ->put(route('restaurant.settings.update'), ['settings' => ['restaurant.equipment.warn_days' => '14', 'restaurant.enabled' => '0']])
            ->assertRedirect(route('restaurant.settings'));
        $this->assertSame(14, (int) $settings->get('restaurant.equipment.warn_days'));
        $this->assertTrue((bool) $settings->get('restaurant.enabled'), 'The module switch is not on this page and must not change from it.');

        $this->from(route('restaurant.settings'))
            ->put(route('restaurant.settings.update'), ['settings' => ['restaurant.equipment.warn_days' => 'many']])
            ->assertRedirect(route('restaurant.settings'));
        $this->assertSame(14, (int) $settings->get('restaurant.equipment.warn_days'), 'Junk must keep the old value.');

        $viewer = $this->staff(['restaurant.view']);
        $this->actingAs($viewer)->put(route('restaurant.settings.update'), ['settings' => ['restaurant.equipment.warn_days' => '3']])->assertForbidden();
        $this->assertSame(14, (int) $settings->get('restaurant.equipment.warn_days'));
    }

    /** @param list<string> $keys */
    private function staff(array $keys): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($user, $keys): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'rest-'.\Illuminate\Support\Str::random(6), 'guard_name' => 'web']);
            $role->givePermissionTo(array_map(fn (string $k) => \Spatie\Permission\Models\Permission::findOrCreate($k, 'web'), $keys));
            $user->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
