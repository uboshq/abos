<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\ShiftMovement;
use App\Modules\Sales\Services\CounterDesk;
use App\Modules\Sales\Services\CounterPins;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ নমুনার চাবি — Alt+T টাকা তোলা আর Ctrl+H না-দেখে গুনে বন্ধ (মালিকের ok করা নমুনা, ৯ ডিসেম্বর ২০২৬)।
 *
 * দাবি:
 *   - বন্ধের পর্দা কাউন্টার মোডে খোলে আর ড্রয়ারে কত থাকার কথা দেখায় না (blind count)।
 *   - নোট ধরে গোনায় শিফট বন্ধ হয়, Z বসে, শিফটের পাতায় যায়। হাতে মেলানো: 1000×2 + 100×3 + 50×1 + খুচরা 20 = ৳2,370।
 *   - অন্যের শিফট বন্ধ করা যায় না।
 *   - টাকা তোলা: সাক্ষীর পিনে ৳500 সেফে যায় (পাকা কন্ট্রা ভাউচার); ভুল পিনে বা ড্রয়ারের বেশি হলে নয়।
 */
final class TheCounterTakesCashOutAndClosesBlindTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $cashier;

    private CashTill $drawer;

    private CashTill $safe;

    private CounterShift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->cashier = User::factory()->create(['name' => 'Rakib Cashier', 'current_company_id' => $this->company->id]);
        $this->cashier->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('sales.pos', 'web');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->company->id);
        $this->cashier->givePermissionTo('sales.pos');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $tills = app(CashTillService::class);
        $this->drawer = $tills->create(['name_en' => 'Counter 2', 'name_bn' => 'কাউন্টার 2', 'holder_id' => $this->owner->id]);
        $this->safe = $tills->create(['name_en' => 'Safe', 'name_bn' => 'সেফ', 'holder_id' => $this->owner->id]);

        $vouchers = app(VoucherService::class);
        $vouchers->post($vouchers->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'কাউন্টারের খুচরা'],
            [['account_id' => $this->drawer->account_id, 'debit' => '2370'], ['account_id' => StandardChart::find(StandardChart::OWNER_CAPITAL)->id, 'credit' => '2370']],
        ));

        foreach ([$this->owner, $this->cashier] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }

        // ⓘ আসল পথে খোলা — মালিক (ড্রয়ারের ধারক) পিনে হাতে দেন, ড্রয়ার ক্যাশিয়ারের হাতে যায় ([[CounterDesk::open()]])
        $this->actingAs($this->cashier);
        $this->shift = app(CounterDesk::class)->open($this->drawer, [1000 => 2, 100 => 3, 50 => 1, 1 => 20], $this->owner->id, '2580');
    }

    public function test_the_close_screen_counts_blind_in_counter_mode(): void
    {
        $this->get(route('sales.pos.close', ['shift' => $this->shift->id]))
            ->assertRedirect(route('sales.pos.close', ['shift' => $this->shift->id, 'counter' => 1]));

        $html = (string) $this->get(route('sales.pos.close', ['shift' => $this->shift->id, 'counter' => 1]))->assertOk()->getContent();

        $this->assertStringContainsString('data-counter-strip', $html, '⛔ কাউন্টার মোডের চিকন পট্টি নেই');
        $this->assertStringContainsString(e(__('sales::counter.close_go')), $html);
        $this->assertStringNotContainsString('2,370', $html, '⛔ ড্রয়ারে কত থাকার কথা বন্ধের পর্দায় দেখা গেল — blind count ভাঙল');
        $this->assertStringNotContainsString('2370', $html, '⛔ আশা করা অঙ্ক পাতার কোথাও আছে');
    }

    public function test_counted_notes_close_the_shift_with_a_z(): void
    {
        // ⓘ হাতে মেলানো: 1000×2 + 100×3 + 50×1 + খুচরা 20 = ৳2,370
        $this->post(route('sales.pos.close.store', ['shift' => $this->shift->id, 'counter' => 1]), [
            'notes' => [1000 => '2', 100 => '3', 50 => '1', 1 => '20'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales.shift.show', $this->shift));

        $closed = CounterShift::query()->findOrFail($this->shift->id);
        $this->assertFalse($closed->isOpen(), '⛔ শিফট খোলাই রইল');
        $this->assertNotNull($closed->z_at, '⛔ Z বসেনি');
        $this->assertSame(0, bccomp((string) $closed->closing_counted, '2370', 4), '⛔ গোনা অঙ্ক ভুল লেখা হলো');

        // ⓘ বন্ধের পরে বিক্রির পর্দা নয় — আবার কাউন্টার খোলা
        $this->get(route('sales.pos.index', ['counter' => 1]))->assertRedirect(route('sales.pos.open', ['counter' => 1]));
    }

    public function test_nobody_closes_another_cashiers_shift(): void
    {
        $this->actingAs($this->owner);

        $this->post(route('sales.pos.close.store', ['shift' => $this->shift->id, 'counter' => 1]), [
            'notes' => [1 => '0'],
        ])->assertSessionHasErrors('shift');

        $this->assertTrue(CounterShift::query()->findOrFail($this->shift->id)->isOpen(), '⛔ অন্যের শিফট বন্ধ হয়ে গেল');
    }

    public function test_ctrl_x_gives_the_cashier_counts_only_never_the_expected_cash(): void
    {
        $first = $this->postJson(route('sales.pos.x', ['shift' => $this->shift->id]))->assertOk();
        $this->assertSame(1, $first->json('number'), '⛔ প্রথম X-এর নম্বর 1 নয়');
        $this->assertFalse($first->json('full'));
        $this->assertNull($first->json('expected'), '⛔ ক্যাশিয়ারের X-এ আশা করা নগদ — না-দেখে গোনা ভাঙল');
        $this->assertNull($first->json('cash_in'), '⛔ ক্যাশিয়ারের X-এ নগদের মোট — যোগ করলেই আশা করা অঙ্ক বেরিয়ে যায়');
        $this->assertStringNotContainsString('2370', (string) $first->getContent(), '⛔ ড্রয়ারের অঙ্ক X-এর উত্তরে কোথাও আছে');

        $this->assertSame(2, $this->postJson(route('sales.pos.x', ['shift' => $this->shift->id]))->json('number'), '⛔ X-এর গোনা বাড়েনি');
    }

    public function test_a_supervisor_at_the_counter_sees_the_full_x(): void
    {
        Permission::findOrCreate(CounterDesk::SUPERVISE, 'web');
        $this->cashier->givePermissionTo(CounterDesk::SUPERVISE);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // ⓘ হাতে মেলানো: শুরুর গোনা ৳2,370, এখনো কিছু ঢোকেনি/বেরোয়নি → থাকার কথা ৳2,370
        $x = $this->postJson(route('sales.pos.x', ['shift' => $this->shift->id]))->assertOk();
        $this->assertTrue($x->json('full'));
        $this->assertSame(0, bccomp((string) $x->json('expected'), '2370', 4), '⛔ তত্ত্বাবধায়কের X-এ আশা করা নগদ ভুল');
    }

    public function test_no_x_for_someone_elses_shift_or_after_the_z(): void
    {
        $this->actingAs($this->owner);
        $this->postJson(route('sales.pos.x', ['shift' => $this->shift->id]))->assertStatus(422);

        $this->actingAs($this->cashier);
        app(CounterDesk::class)->close($this->shift, [1000 => 2, 100 => 3, 50 => 1, 1 => 20]);
        $this->postJson(route('sales.pos.x', ['shift' => $this->shift->id]))->assertStatus(422);
    }

    public function test_ctrl_d_writes_the_no_sale_drawer_open_in_the_shift_book(): void
    {
        $this->postJson(route('sales.pos.drawer', ['shift' => $this->shift->id]), ['reason' => 'খুচরা দিতে'])->assertOk();
        $this->postJson(route('sales.pos.drawer', ['shift' => $this->shift->id]))->assertOk();

        $logs = \App\Models\AuditTrail::query()->forRecord(CounterShift::class, (int) $this->shift->id)
            ->where('action', 'drawer_opened')->orderBy('id')->get();

        $this->assertCount(2, $logs, '⛔ বিক্রি ছাড়া ড্রয়ার খোলা খাতায় বসেনি');
        $this->assertStringContainsString('খুচরা দিতে', (string) $logs[0]->reason, '⛔ দেওয়া কারণ খাতায় নেই');
        $this->assertStringContainsString(__('sales::counter.drawer_no_sale'), (string) $logs[1]->reason, '⛔ কারণ ছাড়া খোলায় নিজের লেখা নেই');
    }

    public function test_no_drawer_open_on_someone_elses_shift_or_after_the_z(): void
    {
        $this->actingAs($this->owner);
        $this->postJson(route('sales.pos.drawer', ['shift' => $this->shift->id]))->assertStatus(422);

        $this->actingAs($this->cashier);
        app(CounterDesk::class)->close($this->shift, [1000 => 2, 100 => 3, 50 => 1, 1 => 20]);
        $this->postJson(route('sales.pos.drawer', ['shift' => $this->shift->id]))->assertStatus(422);

        $this->assertSame(0, \App\Models\AuditTrail::query()->forRecord(CounterShift::class, (int) $this->shift->id)
            ->where('action', 'drawer_opened')->count(), '⛔ অন্যের বা বন্ধ শিফটে ড্রয়ার খোলা খাতায় বসল');
    }

    public function test_a_witnessed_pickup_moves_cash_to_the_safe(): void
    {
        $this->post(route('sales.pos.pickup', ['shift' => $this->shift->id, 'counter' => 1]), [
            'amount' => '500',
            'to_account_id' => $this->safe->account_id,
            'witnessed_by' => $this->owner->id,
            'witness_pin' => '2580',
            'reference' => 'ENV-7',
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales.pos.index', ['counter' => 1]));

        $move = ShiftMovement::query()->where('counter_shift_id', $this->shift->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $move->amount, '500', 4), '⛔ তোলা অঙ্ক ভুল');
    }

    public function test_a_wrong_pin_or_more_than_the_drawer_takes_nothing(): void
    {
        $base = ['to_account_id' => $this->safe->account_id, 'witnessed_by' => $this->owner->id];

        $this->post(route('sales.pos.pickup', ['shift' => $this->shift->id, 'counter' => 1]), [...$base, 'amount' => '500', 'witness_pin' => '9999'])
            ->assertSessionHasErrors('witness_pin');
        $this->post(route('sales.pos.pickup', ['shift' => $this->shift->id, 'counter' => 1]), [...$base, 'amount' => '99999', 'witness_pin' => '2580'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, ShiftMovement::query()->where('counter_shift_id', $this->shift->id)->count(), '⛔ ভুলেও টাকা তোলা হলো');
    }
}
