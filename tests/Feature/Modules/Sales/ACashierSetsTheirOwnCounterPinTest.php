<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Services\CounterPins;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কাউন্টার-পিন নিজের প্রোফাইলে বসে (মালিক, ১৫ ডিসেম্বর ২০২৬: "পিন বসানো নেই … কোথায় বসাতে হবে") — আগে পাতাই ছিল না।
 */
final class ACashierSetsTheirOwnCounterPinTest extends TestCase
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
        $this->owner->forceFill(['password' => 'Owner-pass-2026'])->save();
        $this->actingAs($this->owner);
    }

    public function test_the_profile_shows_the_pin_box_and_saves_a_pin(): void
    {
        $this->get(route('profile'))->assertOk()->assertSee('data-counter-pin-form', false);

        $this->put(route('profile.counter_pin'), ['pin' => '4826', 'pin_confirmation' => '4826', 'pin_password' => 'Owner-pass-2026'])
            ->assertSessionHasNoErrors()->assertSessionHas('counter_pin_saved');

        $this->assertTrue(app(CounterPins::class)->has($this->owner->id));
        app(CounterPins::class)->verify($this->owner->id, '4826');
    }

    public function test_a_wrong_password_or_an_easy_pin_is_refused(): void
    {
        $this->put(route('profile.counter_pin'), ['pin' => '4826', 'pin_confirmation' => '4826', 'pin_password' => 'wrong'])
            ->assertSessionHasErrors('pin_password');
        $this->put(route('profile.counter_pin'), ['pin' => '1234', 'pin_confirmation' => '1234', 'pin_password' => 'Owner-pass-2026'])
            ->assertSessionHasErrors('pin');
        $this->assertFalse(app(CounterPins::class)->has($this->owner->id));
    }
}
