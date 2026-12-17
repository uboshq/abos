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
use App\Modules\Restaurant\Models\HygieneCheck;
use App\Modules\Restaurant\Models\OnlineChannel;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * মালিক, ১৭ ডিসেম্বর ২০২৬: রেস্টুরেন্টের "শীঘ্রই আসছে" মেনুগুলো শেষ করো।
 * যন্ত্রপাতি, স্বাস্থ্যবিধি, অতিথি, অনলাইন চ্যানেল, বিশ্লেষণ, সেটিংস — এখন আসল পর্দা; কম্বো আর লয়্যালটি আগের ইঞ্জিনে।
 */
final class TheFridgeTheGuestAndTheChannelWereOnlyPromisesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('restaurant.enabled', true);
    }

    public function test_every_new_screen_opens(): void
    {
        foreach (['restaurant.equipment.index', 'restaurant.equipment.create', 'restaurant.hygiene.index', 'restaurant.guest.index',
            'restaurant.guest.create', 'restaurant.online.index', 'restaurant.online.create', 'restaurant.analytics.index', 'restaurant.settings'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_none_of_my_eight_rows_is_still_a_promise(): void
    {
        $module = require base_path('app/Modules/Restaurant/module.php');
        $rows = collect($module['menu'])->flatten(1)->keyBy('label');

        foreach (['combos', 'guests', 'equipment', 'analytics', 'hygiene', 'online_orders', 'loyalty', 'settings'] as $key) {
            $row = $rows['restaurant::menu.'.$key] ?? null;
            $this->assertNotNull($row, $key);
            $this->assertFalse((bool) ($row['planned'] ?? false), '⛔ '.$key.' এখনো "শীঘ্রই"');
        }
        $this->assertSame('pos.bundles', $rows['restaurant::menu.combos']['route']);
        $this->assertSame('promotion.loyalty.index', $rows['restaurant::menu.loyalty']['route']);
    }

    public function test_a_warm_fridge_fails_by_itself_and_needs_an_action(): void
    {
        $this->post(route('restaurant.hygiene.store'), ['area' => 'fridge', 'reading' => '8', 'passed' => '1'])
            ->assertSessionHasErrors('action_taken');
        $this->assertSame(0, HygieneCheck::query()->count(), '⛔ সীমার বাইরের মাপ "কী করা হলো" ছাড়াই খাতায় উঠল');

        $this->post(route('restaurant.hygiene.store'), ['area' => 'fridge', 'reading' => '8', 'passed' => '1', 'action_taken' => 'থার্মোস্ট্যাট কমানো, ৩০ মিনিট পরে আবার মাপ'])
            ->assertRedirect();
        $this->assertFalse(HygieneCheck::query()->sole()->passed, '⛔ ৮°C ফ্রিজ হাতের টিকে "পাস" হয়ে গেল');

        $this->post(route('restaurant.hygiene.store'), ['area' => 'freezer', 'reading' => '-18'])->assertRedirect();
        $this->assertTrue(HygieneCheck::query()->where('area', 'freezer')->sole()->passed, '−১৮°C সীমা ছুঁলেও পাস');

        $this->post(route('restaurant.hygiene.store'), ['area' => 'hot_hold'])->assertSessionHasErrors('reading');
    }

    public function test_equipment_service_moves_the_next_date(): void
    {
        $this->post(route('restaurant.equipment.store'), ['name' => 'Walk-in fridge', 'status' => 'down', 'service_every_days' => 90,
            'last_serviced_on' => now()->subDays(100)->toDateString()])->assertRedirect(route('restaurant.equipment.index'));
        $item = Equipment::query()->sole();
        $this->assertTrue($item->serviceDueWithin(0), 'সার্ভিস পেরিয়ে গেছে');

        $this->post(route('restaurant.equipment.serviced', ['equipment' => $item->id]))->assertRedirect();
        $item->refresh();
        $this->assertSame(now()->toDateString(), $item->last_serviced_on->toDateString());
        $this->assertSame(Equipment::WORKING, $item->status, 'সার্ভিসের পরে নষ্ট যন্ত্র চালু');
        $this->assertFalse($item->serviceDueWithin(7));
    }

    public function test_one_guest_profile_per_customer(): void
    {
        $customer = Customer::query()->firstOrFail();
        $this->post(route('restaurant.guest.store'), ['customer_id' => $customer->id, 'diet' => 'halal', 'allergies' => 'চিংড়ি'])->assertRedirect();
        $this->post(route('restaurant.guest.store'), ['customer_id' => $customer->id, 'diet' => 'vegetarian'])->assertRedirect();

        $this->assertSame(1, GuestProfile::query()->count(), '⛔ একই গ্রাহকের দুটো অতিথি-খাতা');
        $this->assertSame('vegetarian', GuestProfile::query()->sole()->diet);
        $this->get(route('restaurant.guest.index', ['allergy' => 1]))->assertOk();
    }

    public function test_a_channel_keeps_its_commission_and_customer(): void
    {
        $customer = Customer::query()->firstOrFail();
        $this->post(route('restaurant.online.store'), ['kind' => 'foodpanda', 'name' => 'Foodpanda Gulshan', 'commission_pct' => '25',
            'customer_id' => $customer->id, 'is_active' => '1'])->assertRedirect(route('restaurant.online.index'));
        $this->post(route('restaurant.online.store'), ['kind' => 'foodpanda', 'name' => 'Too greedy', 'commission_pct' => '80'])
            ->assertSessionHasErrors('commission_pct');

        $channel = OnlineChannel::query()->sole();
        $this->assertSame('25.00', (string) $channel->commission_pct);
        $this->get(route('restaurant.online.index'))->assertOk()->assertSee('Foodpanda Gulshan');
    }
}
