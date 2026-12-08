<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashCount;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\TillHandover;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Sales\Models\CounterPin;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\ShiftMovement;
use App\Modules\Sales\Services\CounterDesk;
use App\Modules\Sales\Services\CounterPins;
use App\Modules\Sales\Services\ShiftMovements;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ কাউন্টার ও শিফট — POS পরিকল্পনার ধাপ ২ (মালিক, ৪ ডিসেম্বর ২০২৬; abos-82)।
 *
 * ⛔ যা পাহারা দেয়:
 * - পিন: ৪–৬ অঙ্ক, সহজ নয়; কেবল হ্যাশে (টেবিল বা অডিটে লেখা অঙ্ক নয়); ভুলে বাকি চেষ্টা গোনা, পাঁচবারে তালা — তালায় ঠিক পিনও নয়।
 * - খোলা: নিজের হাতে নিজে নয়; টাকা দেন কেবল ধারক বা তত্ত্বাবধায়ক, পিনে; ধারক বদলে হাতবদলের কাগজ; না-দেখে গোনা — না মিললে
 *   গণনার কাগজ (কম-বেশি খাতায় যায় দ্বিতীয় জনের সইয়ে)।
 * - বন্ধ: না-দেখে গোনা, Z; Z-এর পরে লেখা নয়, X নয়; অন্যের শিফট নয়।
 * - টাকা তোলা: সাক্ষী আরেকজন, পিনে; ড্রয়ারে যা থাকার কথা তার বেশি নয়; ড্রয়ার নিজে বা ব্যাংক নয় (সেফে); Z-এর পরে তোলা নয়,
 *   কিন্তু ব্যাংকে জমা হয়, স্লিপসহ — প্রতিটা পাকা কন্ট্রা, আর X/Z-এর "বেরিয়েছে" ঘরে।
 */
final class TheCounterOpensOnlyWhenTheGiverSaysSoTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $cashier;

    private User $witness;

    private CashTill $drawer;

    private CashTill $safe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();

        $this->cashier = $this->person('Cashier One');
        $this->witness = $this->person('Floor Witness');

        $tills = app(CashTillService::class);
        $this->drawer = $tills->create(['name_en' => 'Counter 1', 'name_bn' => 'কাউন্টার ১', 'holder_id' => $this->owner->id]);
        $this->safe = $tills->create(['name_en' => 'Back Safe', 'name_bn' => 'পিছনের সেফ', 'holder_id' => $this->owner->id]);

        // ⓘ ড্রয়ারে ২,০০০ টাকা — মালিকের মূলধন থেকে
        $vouchers = app(VoucherService::class);
        $vouchers->post($vouchers->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'কাউন্টারের খুচরা'],
            [['account_id' => $this->drawer->account_id, 'debit' => '2000'], ['account_id' => StandardChart::find(StandardChart::OWNER_CAPITAL)->id, 'credit' => '2000']],
        ));

        foreach ([$this->owner, $this->cashier, $this->witness] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }
        $this->actingAs($this->owner);
    }

    public function test_a_pin_is_short_digits_not_easy_kept_as_a_hash_and_locks_after_five_misses(): void
    {
        $pins = app(CounterPins::class);
        foreach (['12', '1234567', '12ab', '1111', '1234', '9876'] as $bad) {
            $this->assertRefused(fn () => $pins->set($this->cashier, $bad), 'pin', "⛔ '{$bad}' পিন হিসেবে নেওয়া হলো");
        }

        $row = CounterPin::query()->where('user_id', $this->cashier->id)->firstOrFail();
        $this->assertNotSame('2580', $row->pin_hash);
        $this->assertStringNotContainsString('2580', (string) $row->pin_hash);
        $this->assertFalse(AuditTrail::query()->where('auditable_type', $row->getMorphClass())->get()
            ->contains(fn ($a) => str_contains(json_encode($a->getAttributes(), JSON_UNESCAPED_UNICODE) ?: '', (string) $row->pin_hash)), '⛔ পিনের হ্যাশ অডিটে লেখা');

        $pins->verify($this->cashier->id, '2580');
        for ($i = 1; $i <= 4; $i++) {
            $this->assertRefused(fn () => $pins->verify($this->cashier->id, '0000'), 'pin');
        }
        $this->assertSame(4, $row->fresh()->failed_attempts);
        $this->assertRefused(fn () => $pins->verify($this->cashier->id, '0000'), 'pin');
        $this->assertTrue($row->fresh()->isLocked(), '⛔ পাঁচ ভুলেও তালা নয়');
        $this->assertRefused(fn () => $pins->verify($this->cashier->id, '2580'), 'pin', '⛔ তালার মধ্যে ঠিক পিন মেনে নিল');

        $this->travel(16)->minutes();
        $pins->verify($this->cashier->id, '2580');
    }

    public function test_the_counter_opens_with_the_givers_pin_and_a_blind_count(): void
    {
        $desk = app(CounterDesk::class);
        $this->actingAs($this->cashier);

        $this->assertRefused(fn () => $desk->open($this->drawer, [500 => 4], $this->cashier->id, '2580'), 'handed_by', '⛔ নিজের হাতে নিজে টাকা দিলেন');
        $this->assertRefused(fn () => $desk->open($this->drawer, [500 => 4], $this->witness->id, '2580'), 'handed_by', '⛔ ধারক বা তত্ত্বাবধায়ক নন, তবু দিলেন');
        $this->assertRefused(fn () => $desk->open($this->drawer, [500 => 4], $this->owner->id, '9999'), 'handed_pin', '⛔ ভুল পিনে খুলল');
        $this->assertSame(1, CounterPin::query()->where('user_id', $this->owner->id)->value('failed_attempts'), '⛔ ভুল পিনের গোনা ফেরা লেনদেনের সাথে মুছে গেল');
        $this->assertSame(0, CounterShift::query()->count());

        // ⓘ ২,০০০ থাকার কথা, গুনে পেলেন ১,৯০০ — খাতার অঙ্ক দেখেননি
        $shift = $desk->open($this->drawer, [1000 => 1, 500 => 1, 100 => 4], $this->owner->id, '2580');

        $this->assertTrue($shift->isOpen());
        $this->assertSame((int) $this->owner->id, (int) $shift->handed_by);
        $this->assertSame(0, bccomp((string) $shift->opening_counted, '1900', 4));
        $this->assertSame(0, bccomp((string) $shift->opening_expected, '2000', 4));
        $this->assertSame((int) $this->cashier->id, (int) $this->drawer->fresh()->holder_id, '⛔ ড্রয়ার নতুন ক্যাশিয়ারের হাতে গেল না');
        $this->assertSame((int) $this->cashier->id, (int) Account::query()->whereKey($this->drawer->account_id)->value('held_by'), '⛔ বাক্স বদলাল, খাতের হেফাজত আগের জনেরই — নতুন জন নিজের বাক্সের টাকায় লিখতে পারবেন না');

        $handover = TillHandover::query()->where('cash_till_id', $this->drawer->id)->latest('id')->firstOrFail();
        $this->assertSame(DocumentStatus::CONFIRMED, $handover->status);
        $count = CashCount::query()->findOrFail($shift->opening_count_id);
        $this->assertSame(0, bccomp((string) $count->difference, '-100', 4), '⛔ ঘাটতির গণনার কাগজ নেই বা ভুল');
        $this->assertSame(DocumentStatus::DRAFT, $count->status, '⛔ ঘাটতি ক্যাশিয়ারের হাতেই খাতায় বসল — দ্বিতীয় জনের সই ছাড়া');
    }

    public function test_a_supervisor_may_give_and_the_same_holder_needs_no_handover(): void
    {
        $this->grant($this->witness, CounterDesk::SUPERVISE);
        $this->drawer->forceFill(['holder_id' => $this->cashier->id])->save();
        $this->actingAs($this->cashier);

        $shift = app(CounterDesk::class)->open($this->drawer, [1000 => 2], $this->witness->id, '2580');

        $this->assertSame((int) $this->witness->id, (int) $shift->handed_by);
        $this->assertNull($shift->opening_count_id, 'মিলে গেলে গণনার কাগজ লাগে না');
        $this->assertSame(0, TillHandover::query()->count(), 'ধারক একই — হাতবদল নয়');
    }

    public function test_the_close_is_a_blind_count_then_z_and_nothing_is_written_after(): void
    {
        $desk = app(CounterDesk::class);
        $this->actingAs($this->cashier);
        $shift = $desk->open($this->drawer, [1000 => 2], $this->owner->id, '2580');

        $x = $desk->x($shift);
        $this->assertSame(0, bccomp((string) $x['expected'], '2000', 4));
        $this->assertSame(1, (int) $shift->fresh()->x_count);

        $this->actingAs($this->witness);
        $this->assertRefused(fn () => $desk->close($shift, [1000 => 2]), 'shift', '⛔ অন্যের শিফট বন্ধ করলেন');

        $this->actingAs($this->cashier);
        $closed = $desk->close($shift, [1000 => 2, 50 => 1]);

        $this->assertNotNull($closed->z_at, '⛔ Z বসল না');
        $this->assertSame(0, bccomp((string) $closed->closing_expected, '2000', 4));
        $this->assertSame(0, bccomp((string) CashCount::query()->findOrFail($closed->closing_count_id)->difference, '50', 4), '⛔ বেশির গণনার কাগজ নেই');

        $this->assertRefused(fn () => $desk->assertWritable($closed), 'shift', '⛔ Z-এর পরে লেখা গেল');
        $this->assertRefused(fn () => $desk->x($closed), 'shift', '⛔ Z-এর পরে X');
        $this->assertRefused(fn () => $desk->close($closed, [1000 => 2]), 'shift', '⛔ Z-এর পরে আবার বন্ধ');
    }

    public function test_cash_leaves_the_drawer_only_before_a_witness_and_within_what_it_holds(): void
    {
        $desk = app(CounterDesk::class);
        $moves = app(ShiftMovements::class);
        $this->actingAs($this->cashier);
        $shift = $desk->open($this->drawer, [1000 => 2], $this->owner->id, '2580');

        $this->assertRefused(fn () => $moves->pickup($shift, '500', (int) $this->safe->account_id, $this->cashier->id, '2580'), 'witnessed_by', '⛔ নিজে নিজের সাক্ষী');
        $this->assertRefused(fn () => $moves->pickup($shift, '2500', (int) $this->safe->account_id, $this->witness->id, '2580'), 'amount', '⛔ ড্রয়ারের চেয়ে বেশি তোলা');
        $this->assertRefused(fn () => $moves->pickup($shift, '500', (int) $this->drawer->account_id, $this->witness->id, '2580'), 'to_account_id', '⛔ ড্রয়ার থেকে ড্রয়ারেই');
        $this->assertRefused(fn () => $moves->pickup($shift, '500', (int) $this->safe->account_id, $this->witness->id, '1470'), 'witness_pin', '⛔ ভুল পিনে তোলা');

        $pickup = $moves->pickup($shift, '1500', (int) $this->safe->account_id, $this->witness->id, '2580', 'ENV-7');
        $this->assertSame(ShiftMovement::PICKUP, $pickup->kind);
        $lines = LedgerEntry::query()->where('source_id', $pickup->voucher_id)->where('source_type', Voucher::SOURCE_TYPES[Voucher::CONTRA])->get();
        $this->assertSame(0, bccomp((string) $lines->firstWhere('account_id', $this->safe->account_id)?->debit, '1500', 4), '⛔ সেফে ডেবিট নয়');
        $this->assertSame(0, bccomp((string) $lines->firstWhere('account_id', $this->drawer->account_id)?->credit, '1500', 4), '⛔ ড্রয়ার থেকে ক্রেডিট নয়');

        $figures = app(ShiftService::class)->figures($shift->fresh());
        $this->assertSame(0, bccomp((string) $figures['cash_out'], '1500', 4), '⛔ তোলাটা শিফটের "বেরিয়েছে" ঘরে নয়');
        $this->assertSame(0, bccomp((string) $figures['expected'], '500', 4));

        $closed = $desk->close($shift, [500 => 1]);
        $this->assertNull($closed->closing_count_id, 'মিলে গেছে — গণনার কাগজ নয়');
        $this->assertRefused(fn () => $moves->pickup($closed, '100', (int) $this->safe->account_id, $this->witness->id, '2580'), 'shift', '⛔ Z-এর পরে তোলা');

        // ⓘ ছক নিজে কোনো ব্যাংক খাত বানায় না (কেবল ১১০২ মাথা) — পরীক্ষা নিজেরটা বানায়; নাহলে "ব্যাংক নয়" বলে ভুল কারণে ফিরত
        $bank = (int) Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-POS', 'name_en' => 'Counter bank', 'name_bn' => 'কাউন্টারের ব্যাংক',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id,
            'type' => Account::ASSET, 'nature' => Account::DEBIT, 'money_kind' => Account::BANK,
        ])->id;
        $this->assertRefused(fn () => $moves->bankDeposit($closed, '500', $bank, $this->witness->id, '2580', ' '), 'reference', '⛔ স্লিপ ছাড়া জমা');
        $this->assertRefused(fn () => $moves->bankDeposit($closed, '600', $bank, $this->witness->id, '2580', 'SLIP-1'), 'amount', '⛔ গোনা টাকার বেশি জমা');
        $deposit = $moves->bankDeposit($closed, '500', $bank, $this->witness->id, '2580', 'SLIP-1');
        $this->assertSame('SLIP-1', $deposit->reference);
        $this->assertSame(0, bccomp($this->drawer->fresh()->balance(), '0', 4), '⛔ জমার পরে ড্রয়ার খালি নয়');
    }

    /** ⓘ নমুনার "পার্থক্যের সীমা ৳50" আর "অন্য পথ: সেফ থেকে নিজে (অনুমতি থাকলে)" */
    public function test_a_large_difference_needs_a_supervisor_and_opening_alone_needs_its_own_key(): void
    {
        $desk = app(CounterDesk::class);
        // ⓘ ড্রয়ার এখন সাক্ষীর হাতে — তিনি ধারক, তত্ত্বাবধায়ক নন
        $this->drawer->forceFill(['holder_id' => $this->witness->id])->save();
        Account::query()->whereKey($this->drawer->account_id)->update(['held_by' => $this->witness->id]);
        $this->actingAs($this->cashier);

        $this->assertRefused(fn () => $desk->open($this->drawer, [1000 => 1], $this->witness->id, '2580'), 'notes', '⛔ ৳1,000 তফাতে ধারক টাকা দিলেন — তত্ত্বাবধায়ক ছাড়া');
        $this->assertSame(0, CounterShift::query()->count());
        $this->assertSame(0, TillHandover::query()->count(), '⛔ সীমা পেরোনো খোলায় হাতবদলের কাগজ বসে গেল');

        // ⓘ ৳20 তফাত — সীমার ভিতরে, ধারকই দিতে পারেন
        $shift = $desk->open($this->drawer, [1000 => 1, 500 => 1, 200 => 2, 50 => 1, 10 => 3], $this->witness->id, '2580');
        $this->assertSame((int) $this->witness->id, (int) $shift->handed_by);
        $this->assertSame(0, bccomp((string) CashCount::query()->findOrFail($shift->opening_count_id)->difference, '-20', 4));

        // ⓘ একা খোলা — চাবি ছাড়া নয়, চাবিতে নিজের পিনে
        $loner = $this->person('Night Cashier');
        $this->actingAs($loner);
        app(CounterPins::class)->set($loner, '3691');
        $night = app(CashTillService::class)->create(['name_en' => 'Counter 2', 'name_bn' => 'কাউন্টার ২', 'holder_id' => $loner->id]);
        $this->assertRefused(fn () => $desk->open($night, [], $loner->id, '3691'), 'handed_by', '⛔ চাবি ছাড়া একা খুললেন');
        $this->grant($loner, CounterDesk::OPEN_ALONE);
        $alone = $desk->open($night, [], $loner->id, '3691');
        $this->assertSame((int) $loner->id, (int) $alone->handed_by);
    }

    public function test_x_asks_for_a_pickup_once_the_drawer_holds_more_than_its_limit(): void
    {
        app(\App\Core\Services\SettingsService::class)->set(CounterDesk::DRAWER_LIMIT, '1500');
        $desk = app(CounterDesk::class);
        $this->actingAs($this->cashier);
        $shift = $desk->open($this->drawer, [1000 => 2], $this->owner->id, '2580');

        $x = $desk->x($shift);
        $this->assertTrue($x['pickup_due'], '⛔ ৳2,000 ড্রয়ারে, সীমা ৳1,500 — তবু "টাকা তুলুন" বলল না');
        $this->assertSame(0, bccomp((string) $x['drawer_limit'], '1500', 4));

        app(ShiftMovements::class)->pickup($shift, '1000', (int) $this->safe->account_id, $this->witness->id, '2580');
        $this->assertFalse($desk->x($shift)['pickup_due'], '⛔ তোলার পরেও "টাকা তুলুন"');
    }

    private function person(string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);

        return $user;
    }

    private function grant(User $user, string $key): void
    {
        Permission::findOrCreate($key, 'web');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->company->id);
        $user->givePermissionTo($key);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function assertRefused(callable $do, string $field, string $why = ''): void
    {
        try {
            $do();
            $this->fail($why ?: "⛔ {$field}-এ ফেরার কথা");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), $why.' — '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
        }
    }
}
