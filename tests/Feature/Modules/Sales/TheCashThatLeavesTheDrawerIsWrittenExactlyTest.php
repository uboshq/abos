<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\ShiftMovement;
use App\Modules\Sales\Services\CounterDesk;
use App\Modules\Sales\Services\CounterPins;
use App\Modules\Sales\Services\ShiftMovements;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ড্রয়ার থেকে টাকা বের হওয়া ([[ShiftMovements]]) — Infection-এর ৫৩টা ফাঁক (৯–১০ ডিসেম্বর ২০২৬, 7bc7ff801, MSI 50%)।
 *
 * হাতে মেলানো: ড্রয়ারে ৳2,000 (খোলার গণনা 1000×2)। সেফে ৳500 তোলা → Dr সেফ 500 / Cr ড্রয়ার 500, কাগজের লেখা হুবহু
 *   "ড্রয়ার থেকে টাকা তোলা — কাউন্টার ১ → <সেফের খাত> (সাক্ষী Floor Witness)" + নিজের নোট।
 *
 * ⛔ যা পাহারা দেয়: অন্যের শিফট নয় (তোলা ও জমা দুটোতেই); Z-এর ছাপ থাকলে খোলা শিফটেও তোলা নয়; অঙ্ক ঠিক দুই দশমিক পর্যন্ত,
 *   শূন্য নয়, আগে-পরের ফাঁকা বাদ; ভুল ধরনের বা অজানা খাত নয় — আর বার্তা ঠিক ধরনের; সীমার বার্তায় অঙ্ক; কাগজের লেখা, স্লিপ,
 *   খাম নম্বর আর শাখা হুবহু।
 */
final class TheCashThatLeavesTheDrawerIsWrittenExactlyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $cashier;

    private User $witness;

    private CashTill $drawer;

    private CashTill $safe;

    private int $bank;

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

        $vouchers = app(VoucherService::class);
        $vouchers->post($vouchers->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'কাউন্টারের খুচরা'],
            [['account_id' => $this->drawer->account_id, 'debit' => '2000'], ['account_id' => StandardChart::find(StandardChart::OWNER_CAPITAL)->id, 'credit' => '2000']],
        ));

        $this->bank = (int) Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-POS', 'name_en' => 'Counter bank', 'name_bn' => 'কাউন্টারের ব্যাংক',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id,
            'type' => Account::ASSET, 'nature' => Account::DEBIT, 'money_kind' => Account::BANK,
        ])->id;

        foreach ([$this->owner, $this->cashier, $this->witness] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }
        $this->actingAs($this->owner);
    }

    public function test_only_the_shifts_own_cashier_moves_its_cash(): void
    {
        $shift = $this->openShift();
        $moves = app(ShiftMovements::class);

        // ⓘ সাক্ষী নিজে লগইন করে ক্যাশিয়ারের শিফট থেকে তুলতে বা জমা দিতে চান
        $this->actingAs($this->witness);
        $this->assertRefused(fn () => $moves->pickup($shift, '100', (int) $this->safe->account_id, $this->owner->id, '2580'), 'shift', '⛔ অন্যের শিফট থেকে তোলা');

        $this->actingAs($this->cashier);
        $closed = app(CounterDesk::class)->close($shift, [1000 => 2]);
        $this->actingAs($this->witness);
        $this->assertRefused(fn () => $moves->bankDeposit($closed, '500', $this->bank, $this->owner->id, '2580', 'SLIP-1'), 'shift', '⛔ অন্যের শিফটের টাকা ব্যাংকে জমা');
        $this->assertSame(0, ShiftMovement::query()->count());
    }

    public function test_a_shift_stamped_z_gives_no_pickup_even_if_its_status_still_reads_open(): void
    {
        $shift = $this->openShift();
        $shift->forceFill(['z_at' => now()])->save();

        $this->assertRefused(fn () => app(ShiftMovements::class)->pickup($shift->fresh(), '100', (int) $this->safe->account_id, $this->witness->id, '2580'), 'shift');
    }

    public function test_the_amount_is_whole_taka_or_two_decimals_never_zero_and_its_spaces_are_dropped(): void
    {
        $shift = $this->openShift();
        $moves = app(ShiftMovements::class);
        $to = (int) $this->safe->account_id;

        foreach (['0', '0.00', 'a500', '500abc', '10.555', 'abc', '-5'] as $bad) {
            $this->assertRefused(fn () => $moves->pickup($shift, $bad, $to, $this->witness->id, '2580'), 'amount', "⛔ '{$bad}' অঙ্ক হিসেবে নেওয়া হলো");
        }

        $move = $moves->pickup($shift, ' 500 ', $to, $this->witness->id, '2580');
        $this->assertSame(0, bccomp((string) $move->amount, '500', 4));
    }

    public function test_cash_goes_to_a_cash_account_and_a_deposit_to_a_bank_account_each_with_its_own_message(): void
    {
        $shift = $this->openShift();
        $moves = app(ShiftMovements::class);

        $this->assertRefused(fn () => $moves->pickup($shift, '100', $this->bank, $this->witness->id, '2580'), 'to_account_id', '⛔ ড্রয়ারের টাকা সেফে না গিয়ে ব্যাংকে "তোলা" হলো', __('sales::shift.movement_to_cash'));
        $this->assertRefused(fn () => $moves->pickup($shift, '100', 999999, $this->witness->id, '2580'), 'to_account_id', '⛔ অজানা খাতে তোলা', __('sales::shift.movement_to_cash'));
        $this->assertRefused(fn () => $moves->pickup($shift, '100', (int) $this->drawer->account_id, $this->witness->id, '2580'), 'to_account_id', '⛔ ড্রয়ার থেকে ড্রয়ারেই "তোলা"', __('sales::shift.movement_to_cash'));

        $closed = app(CounterDesk::class)->close($shift, [1000 => 2]);
        $this->assertRefused(fn () => $moves->bankDeposit($closed, '100', (int) $this->safe->account_id, $this->witness->id, '2580', 'SLIP-1'), 'to_account_id', '⛔ "ব্যাংকে জমা" সেফে গেল', __('sales::shift.movement_to_bank'));
        $this->assertRefused(fn () => $moves->bankDeposit($closed, '100', 999999, $this->witness->id, '2580', 'SLIP-1'), 'to_account_id', '⛔ অজানা খাতে জমা', __('sales::shift.movement_to_bank'));
    }

    public function test_the_over_drawer_message_names_what_the_drawer_should_hold(): void
    {
        $shift = $this->openShift();

        $this->assertRefused(
            fn () => app(ShiftMovements::class)->pickup($shift, '2500', (int) $this->safe->account_id, $this->witness->id, '2580'),
            'amount',
            '⛔ সীমার বার্তায় অঙ্ক নেই',
            __('sales::shift.movement_over_drawer', ['expected' => Money::format('2000')]),
        );
    }

    public function test_a_pickup_writes_its_exact_note_envelope_number_and_branch(): void
    {
        $shift = $this->openShift();
        $moves = app(ShiftMovements::class);
        $safeAccount = Account::query()->findOrFail($this->safe->account_id);
        $note = __('sales::shift.movement_pickup', ['till' => $this->drawer->name(), 'to' => $safeAccount->label(), 'witness' => 'Floor Witness']);

        // ⓘ খাম নম্বর আগে-পরে ফাঁকা সহ — কাগজে ফাঁকা বাদ; নিজের নোট লেখার শেষে এক ফাঁকা দিয়ে
        $move = $moves->pickup($shift, '500', (int) $this->safe->account_id, $this->witness->id, '2580', ' ENV-9 ', 'খামে রাখা');
        $voucher = Voucher::query()->findOrFail($move->voucher_id);
        $this->assertSame($note.' খামে রাখা', $voucher->narration);
        $this->assertSame('ENV-9', $voucher->instrument_no);
        $this->assertSame((int) $shift->branch_id, (int) $voucher->branch_id, '⛔ কাগজ শিফটের শাখায় নয়');
        $this->assertSame((int) $shift->branch_id, (int) $move->branch_id, '⛔ তোলার সারি শিফটের শাখায় নয়');
        $this->assertNotNull($move->branch_id);

        // ⓘ নিজের নোট ছাড়া — শেষে বাড়তি ফাঁকা নয়; খালি খাম নম্বর = কোনো নম্বর নয়
        $plain = $moves->pickup($shift, '100', (int) $this->safe->account_id, $this->witness->id, '2580', '   ');
        $plainVoucher = Voucher::query()->findOrFail($plain->voucher_id);
        $this->assertSame($note, $plainVoucher->narration);
        $this->assertNull($plainVoucher->instrument_no);
    }

    public function test_the_cash_stays_on_the_shifts_branch_even_when_the_header_shows_another(): void
    {
        $shift = $this->openShift();
        $away = \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'POS-AWAY', 'name_en' => 'Away branch', 'is_active' => true]);

        // ⓘ মাথার শাখা বদলে অন্য শাখা — তবু টাকা যে ড্রয়ারের, কাগজ আর সারি সেই শিফটের শাখায় (Infection 7bc7ff801→cf891d3a8: দুটো ফাঁক)
        CompanyContext::set($this->company->id, (int) $away->id);
        $move = app(ShiftMovements::class)->pickup($shift, '100', (int) $this->safe->account_id, $this->witness->id, '2580');

        $this->assertNotSame((int) $away->id, (int) $shift->branch_id);
        $this->assertSame((int) $shift->branch_id, (int) Voucher::query()->findOrFail($move->voucher_id)->branch_id, '⛔ কাগজ মাথার শাখায় গেল');
        $this->assertSame((int) $shift->branch_id, (int) $move->branch_id, '⛔ তোলার সারি মাথার শাখায় গেল');
    }

    public function test_a_bank_deposit_writes_its_exact_note_and_the_trimmed_slip(): void
    {
        $closed = app(CounterDesk::class)->close($this->openShift(), [1000 => 2]);
        $bankAccount = Account::query()->findOrFail($this->bank);

        $move = app(ShiftMovements::class)->bankDeposit($closed, '2000', $this->bank, $this->witness->id, '2580', ' SLIP-2 ');
        $voucher = Voucher::query()->findOrFail($move->voucher_id);

        $this->assertSame('SLIP-2', $move->reference);
        $this->assertSame('SLIP-2', $voucher->instrument_no);
        $this->assertSame(
            __('sales::shift.movement_bank_deposit', ['till' => $this->drawer->name(), 'to' => $bankAccount->label(), 'slip' => 'SLIP-2', 'witness' => 'Floor Witness']),
            $voucher->narration,
        );
    }

    private function openShift(): CounterShift
    {
        $this->actingAs($this->cashier);

        return app(CounterDesk::class)->open($this->drawer, [1000 => 2], $this->owner->id, '2580');
    }

    private function person(string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);

        return $user;
    }

    private function assertRefused(callable $do, string $field, string $why = '', ?string $message = null): void
    {
        try {
            $do();
            $this->fail($why ?: "⛔ {$field}-এ ফেরার কথা");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), $why.' — '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            if ($message !== null) {
                $this->assertSame($message, $e->errors()[$field][0] ?? null, $why);
            }
        }
    }
}
