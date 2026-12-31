<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Services\CounterPins;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের পর্দা-লক (Ctrl+L) — তালা সেশনে, খোলে কেবল নিজের PIN-এ (মালিক, ৩১ ডিসেম্বর ২০২৬; [[CounterLockController]], [[ScreenLock]])।
 *
 * ⛔ যা ভাঙলে লাল: তালা থাকা অবস্থায় পাশের ট্যাবে অন্য পাতা খোলে, বা কোনো লেখা চলে; ভুল PIN-এ খোলে; PIN ছাড়া মানুষ নিজেকে আটকে ফেলেন;
 *   তালার ভিতর থেকে বেরোনো (লগআউট) যায় না।
 */
final class TheLockedCounterOpensOnlyWithItsOwnPinTest extends TestCase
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
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    public function test_without_a_pin_the_screen_does_not_lock_the_person_out(): void
    {
        $this->putJson(route('sales.pos.lock'))->assertStatus(422)->assertJson(['ok' => false]);
        $this->get(route('profile'))->assertOk();
    }

    public function test_a_locked_login_opens_nothing_until_its_own_pin(): void
    {
        app(CounterPins::class)->set($this->owner, '4826');
        $this->putJson(route('sales.pos.lock'))->assertOk()->assertJson(['ok' => true]);

        $this->get(route('profile'))->assertRedirect(route('sales.pos.index', ['counter' => 1]));
        $this->getJson(route('sales.pos.lookup', ['q' => 'a']))->assertStatus(423)->assertJson(['message' => __('core.screen_locked')]);
        $this->postJson(route('sales.pos.checkout'), [])->assertStatus(423);

        $this->deleteJson(route('sales.pos.unlock'), ['pin' => '9999'])->assertStatus(422)->assertJsonValidationErrors('pin');
        $this->get(route('profile'))->assertRedirect(route('sales.pos.index', ['counter' => 1]));

        $this->deleteJson(route('sales.pos.unlock'), ['pin' => '4826'])->assertOk()->assertJson(['ok' => true]);
        $this->get(route('profile'))->assertOk();
    }

    public function test_the_way_out_stays_open(): void
    {
        app(CounterPins::class)->set($this->owner, '4826');
        $this->putJson(route('sales.pos.lock'))->assertOk();
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }
}
