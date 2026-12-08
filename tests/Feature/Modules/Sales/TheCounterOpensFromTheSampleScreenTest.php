<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Services\CounterPins;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ POS কাউন্টার খোলার পর্দা — মালিকের ok করা নমুনার পর্দা ১ (৮ ডিসেম্বর ২০২৬)।
 *
 * দাবি:
 *   - পর্দা কাউন্টার মোডে খোলে, চার ধাপ দেখায়, আর ড্রয়ারে কত আশা করা হচ্ছে তা **দেখায় না** (blind count)।
 *   - চলমান কাউন্টার বাছা যায় না; খালিটা বাছা যায়।
 *   - নোট ধরে গোনা + যিনি দিলেন তাঁর পিনে শিফট খোলে, আর বিক্রির পর্দায় যায় — হাতে মেলানো: 500×4 = ৳2,000।
 *   - ভুল পিনে খোলে না; শিফট খোলা থাকলে পর্দাটা আর আসে না, সোজা বিক্রি।
 */
final class TheCounterOpensFromTheSampleScreenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $cashier;

    private CashTill $drawer;

    private CashTill $busy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();

        // ⓘ কাউন্টারের পর্দা ডিফল্টে বন্ধ (Sales module.php) — যে ব্যবসা POS চালায় সে চালু করে
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);

        $this->cashier = User::factory()->create(['name' => 'Rakib Cashier', 'current_company_id' => $this->company->id]);
        $this->cashier->companies()->attach($this->company->id, ['is_active' => true]);
        $this->grant($this->cashier, 'sales.pos');

        $tills = app(CashTillService::class);
        $this->drawer = $tills->create(['name_en' => 'Counter 2', 'name_bn' => 'কাউন্টার 2', 'holder_id' => $this->owner->id]);
        $this->busy = $tills->create(['name_en' => 'Counter 1', 'name_bn' => 'কাউন্টার 1', 'holder_id' => $this->owner->id]);

        // ⓘ ড্রয়ারে ৳2,000 — পর্দায় এই অঙ্ক কখনো আসার কথা নয়
        $vouchers = app(VoucherService::class);
        $vouchers->post($vouchers->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'কাউন্টারের খুচরা'],
            [['account_id' => $this->drawer->account_id, 'debit' => '2370'], ['account_id' => StandardChart::find(StandardChart::OWNER_CAPITAL)->id, 'credit' => '2370']],
        ));

        foreach ([$this->owner, $this->cashier] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }

        // ⓘ কাউন্টার 1-এ মালিক বসে আছেন
        $this->actingAs($this->owner);
        app(\App\Modules\Sales\Services\ShiftService::class)->open($this->busy, '0');
    }

    public function test_the_screen_shows_four_steps_in_counter_mode_and_never_the_expected_cash(): void
    {
        $this->actingAs($this->cashier);
        $this->get(route('sales.pos.open'))->assertRedirect(route('sales.pos.open', ['counter' => 1]));

        // ⓘ ছকে আরও খালি কাউন্টার থাকতে পারে (প্রধান ক্যাশ বাক্স) — কোনটায় বসবেন তা ঠিকানায় বলা, যেমন কাউন্টারের মেনু থেকে আসে
        $html = (string) $this->get(route('sales.pos.open', ['counter' => 1, 'till' => $this->drawer->id]))->assertOk()->getContent();

        foreach (['step_who', 'step_till', 'step_count', 'step_giver', 'open'] as $key) {
            $this->assertStringContainsString(e(__('sales::counter.'.$key)), $html, "⛔ ধাপ {$key} পর্দায় নেই");
        }
        $this->assertStringContainsString('data-counter-strip', $html, '⛔ কাউন্টার মোডের চিকন পট্টি নেই');
        $this->assertStringNotContainsString('2,370', $html, '⛔ ড্রয়ারে কত আশা করা হচ্ছে পর্দায় দেখা গেল — blind count ভাঙল');
        $this->assertStringNotContainsString('2370', $html, '⛔ আশা করা অঙ্ক পাতার কোথাও (লুকানো ঘরেও) আছে');

        // ⓘ চলমান কাউন্টার বাছা যায় না, খালিটা আগে থেকে বাছা
        $this->assertMatchesRegularExpression('/value="'.$this->busy->id.'"[^>]*disabled/', $html, '⛔ চলমান কাউন্টার বাছা যায়');
        $this->assertMatchesRegularExpression('/value="'.$this->drawer->id.'"[^>]*checked/', $html, '⛔ বলা খালি কাউন্টার আগে থেকে বাছা নেই');
        $this->assertDoesNotMatchRegularExpression('/value="'.$this->busy->id.'"[^>]*checked/', $html, '⛔ চলমান কাউন্টার বাছা হয়ে আছে');
        $this->assertStringContainsString('value="'.$this->owner->id.'"', $html, '⛔ ড্রয়ারের ধারক "দিলেন" তালিকায় নেই');
    }

    public function test_counted_notes_and_the_givers_pin_open_the_shift_and_go_to_the_sale(): void
    {
        $this->actingAs($this->cashier);

        // ⓘ হাতে মেলানো: 1000×2 + 100×3 + 50×1 + খুচরা 20 = ৳2,370
        $this->post(route('sales.pos.open.store', ['counter' => 1]), [
            'cash_till_id' => $this->drawer->id,
            'notes' => [1000 => '2', 500 => '', 100 => '3', 50 => '1', 1 => '20'],
            'handed_by' => $this->owner->id,
            'handed_pin' => '2580',
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales.pos.index', ['counter' => 1]));

        $shift = CounterShift::query()->open()->where('user_id', $this->cashier->id)->firstOrFail();
        $this->assertSame((int) $this->drawer->id, (int) $shift->cash_till_id);
        $this->assertSame(0, bccomp((string) $shift->opening_counted, '2370', 4), '⛔ গোনা অঙ্ক ভুল লেখা হলো');
        $this->assertSame((int) $this->owner->id, (int) $shift->handed_by);

        // ⓘ শিফট খোলা থাকলে পর্দা আর নয় — সোজা বিক্রি
        $this->get(route('sales.pos.open', ['counter' => 1]))->assertRedirect(route('sales.pos.index', ['counter' => 1]));
    }

    public function test_a_wrong_pin_keeps_the_counter_shut(): void
    {
        $this->actingAs($this->cashier);

        $this->from(route('sales.pos.open', ['counter' => 1]))->post(route('sales.pos.open.store', ['counter' => 1]), [
            'cash_till_id' => $this->drawer->id,
            'notes' => [1000 => '2', 100 => '3', 50 => '1', 1 => '20'],
            'handed_by' => $this->owner->id,
            'handed_pin' => '9999',
        ])->assertSessionHasErrors('handed_pin');

        $this->assertFalse(CounterShift::query()->open()->where('user_id', $this->cashier->id)->exists(), '⛔ ভুল পিনে কাউন্টার খুলল');
    }

    public function test_a_busy_counter_cannot_be_posted_into(): void
    {
        $this->actingAs($this->cashier);

        $this->post(route('sales.pos.open.store', ['counter' => 1]), [
            'cash_till_id' => $this->busy->id,
            'notes' => [1 => '0'],
            'handed_by' => $this->owner->id,
            'handed_pin' => '2580',
        ])->assertSessionHasErrors();

        $this->assertFalse(CounterShift::query()->open()->where('user_id', $this->cashier->id)->exists(), '⛔ চলমান কাউন্টারে দ্বিতীয় শিফট খুলল');
    }

    private function grant(User $user, string $key): void
    {
        Permission::findOrCreate($key, 'web');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->company->id);
        $user->givePermissionTo($key);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
