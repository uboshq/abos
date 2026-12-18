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

    /**
     * ⭐ ব্যাংকে জমার দরজা (POS ডেমো gate, ১০ ডিসেম্বর ২০২৬: সেবা ছিল, ডাকার পথ ছিল না)। হাতে মেলানো: Z-এ গোনা ৳2,370 → ৳2,000 জমা,
     *   স্লিপ DEP-11; কাগজ Dr ব্যাংক 2000 / Cr ড্রয়ার 2000; বন্ধ শিফটের পরে ফেরে কাউন্টার খোলার পাতায়।
     */
    public function test_after_the_z_a_witnessed_deposit_with_its_slip_goes_to_the_bank(): void
    {
        app(CounterDesk::class)->close($this->shift, [1000 => 2, 100 => 3, 50 => 1, 1 => 20]);
        $bank = $this->bankAccount();

        $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [
            'amount' => '2000', 'to_account_id' => $bank, 'witnessed_by' => $this->owner->id, 'witness_pin' => '2580', 'reference' => 'DEP-11',
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales.shift.show', $this->shift)); // ⓘ Z-এর পরে জমা Z-পাতায় ফেরে (মালিকের ok ১০ ডিসেম্বর ২০২৬)

        $move = ShiftMovement::query()->where('counter_shift_id', $this->shift->id)->firstOrFail();
        $this->assertSame(ShiftMovement::BANK_DEPOSIT, $move->kind, '⛔ জমা অন্য ধরনে বসল');
        $this->assertSame(0, bccomp((string) $move->amount, '2000', 4), '⛔ জমার অঙ্ক ভুল');
        $this->assertSame('DEP-11', $move->reference);

        $voucher = \App\Modules\Accounts\Models\Voucher::query()->findOrFail($move->voucher_id);
        $lines = \App\Models\LedgerEntry::query()
            ->where('source_type', \App\Modules\Accounts\Models\Voucher::SOURCE_TYPES[$voucher->type])->where('source_id', $voucher->id)
            ->get()->keyBy('account_id');
        $this->assertSame(0, bccomp((string) $lines[$bank]->debit, '2000', 4), '⛔ ব্যাংকে ডেবিট নয়');
        $this->assertSame(0, bccomp((string) $lines[$this->drawer->account_id]->credit, '2000', 4), '⛔ ড্রয়ার থেকে ক্রেডিট নয়');
    }

    /**
     * ⛔ জমার কাগজ বসে শিফটের শাখায়, উপরের শাখা-বাছাইয়ে নয় — ড্রয়ারটা শাখাহীন বাক্স, তাই খাতা নিজে শাখা খুঁজে পায় না
     *   ([[VoucherService]]: শাখাহীন বাক্সে উপরের শাখা); ক্যাশিয়ার Z-এর পরে অন্য শাখা বেছে জমা দিলে ভাউচার সেই শাখার খাতায় উঠত।
     *   Infection (সমন্বয়ক ১১ ডিসেম্বর ২০২৬): ShiftMovements-এ `'branch_id' => $locked->branch_id` তুলে দিলেও কোনো test লাল হত না।
     */
    public function test_a_deposit_is_booked_in_the_shifts_branch_whatever_branch_the_header_shows(): void
    {
        app(CounterDesk::class)->close($this->shift, [1000 => 2, 100 => 3, 50 => 1, 1 => 20]);
        // ⓘ শিফট নিজের শাখায় খোলা, ড্রয়ারটা শাখাহীন বাক্স (যেকোনো শাখায় চলে), আর উপরে অন্য শাখা বাছা
        $branch = fn (string $code) => (int) \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => $code, 'name_en' => $code, 'is_active' => true])->id;
        $home = $branch('POS-HOME');
        $away = $branch('POS-HDR');
        CounterShift::query()->withoutGlobalScopes()->whereKey($this->shift->id)->update(['branch_id' => $home]);
        CashTill::query()->withoutGlobalScopes()->whereKey($this->drawer->id)->update(['branch_id' => null]);
        $this->assertSame([], CashTill::branchesOfAccounts([$this->drawer->account_id]), 'দাবি অন্ধ — ড্রয়ার শাখায় বাঁধা, খাতা নিজেই শাখা পেত');

        CompanyContext::set($this->company->id, $away);
        $move = app(\App\Modules\Sales\Services\ShiftMovements::class)
            ->bankDeposit($this->shift->fresh(), '700', $this->bankAccount(), $this->owner->id, '2580', 'DEP-HDR');

        $this->assertNotSame($away, $home, 'দাবি অন্ধ — উপরের শাখা আর শিফটের শাখা একই');
        $this->assertSame($home, (int) Voucher::query()->withoutGlobalScopes()->findOrFail($move->voucher_id)->branch_id, '⛔ জমার কাগজ উপরের শাখার খাতায় বসল, শিফটের শাখায় নয়');
        // ⓘ হাতে: 2,370 − 700 = 1,670 — টাকার অঙ্ক bcmath-এর ৪ ঘরের লেখা, float-এর "1670" বা অন্য ঘর-সংখ্যা নয় (Infection: ঐ লাইনের তিন mutant)
        $this->assertSame('1670.0000', app(\App\Modules\Sales\Services\ShiftMovements::class)->leftInDrawer($this->shift->fresh()), '⛔ ড্রয়ারে বাকি ৪ ঘরের bcmath লেখা নয়');
    }

    public function test_a_deposit_without_its_slip_or_above_the_counted_cash_takes_nothing(): void
    {
        app(CounterDesk::class)->close($this->shift, [1000 => 2, 100 => 3, 50 => 1, 1 => 20]);
        $base = ['to_account_id' => $this->bankAccount(), 'witnessed_by' => $this->owner->id, 'witness_pin' => '2580'];

        $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [...$base, 'amount' => '500'])
            ->assertSessionHasErrors('reference');
        // ⓘ Z-এ গোনা ৳2,370 — তার বেশি নয়
        $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [...$base, 'amount' => '2370.01', 'reference' => 'DEP-12'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, ShiftMovement::query()->where('counter_shift_id', $this->shift->id)->count(), '⛔ ভুলেও ব্যাংকে জমা হলো');
    }

    public function test_nobody_deposits_another_cashiers_drawer(): void
    {
        $this->actingAs($this->owner);

        $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [
            'amount' => '100', 'to_account_id' => $this->bankAccount(), 'witnessed_by' => $this->cashier->id, 'witness_pin' => '2580', 'reference' => 'DEP-13',
        ])->assertSessionHasErrors('shift');

        $this->assertSame(0, ShiftMovement::query()->count());
    }

    /**
     * ⛔ টাকা তোলার তালিকায় কেবল এই শিফটের শাখার বা শাখাহীন সেফ — অন্য শাখার সেফ বাছা যেত, আর খাতা ফেরাত
     *   ("এই টাকার বাক্স … শাখার"; POS ডেমো gate, ১০ ডিসেম্বর ২০২৬)।
     */
    public function test_the_pickup_list_offers_no_safe_of_another_branch(): void
    {
        $away = \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'POS-FAR', 'name_en' => 'Far branch', 'is_active' => true]);
        $this->actingAs($this->owner);
        $far = app(CashTillService::class)->create(['name_en' => 'Far Safe', 'name_bn' => 'দূরের সেফ', 'holder_id' => $this->owner->id]);
        CashTill::query()->withoutGlobalScopes()->whereKey($far->id)->update(['branch_id' => $away->id]);
        $this->actingAs($this->cashier);

        $html = (string) $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->getContent();

        $this->assertNotSame((int) $away->id, (int) $this->shift->branch_id, 'দাবি অন্ধ — সেফ আর শিফট একই শাখায়');
        $this->assertStringContainsString('value="'.$this->safe->account_id.'"', $html, 'এই শাখার (শাখাহীন) সেফ তালিকায় নেই');
        $this->assertStringNotContainsString('value="'.$far->account_id.'"', $html, '⛔ অন্য শাখার সেফ টাকা তোলার তালিকায়');
    }

    /**
     * ⛔ শিফটের বিল-গোনা উপরের শাখা-বাছাই মানে না — শিফটের পাতা "০" আর X "১" দেখাত, কারণ দুই পাতা দুই শাখা থেকে দেখা হয়েছিল
     *   (POS ডেমো gate, ১০ ডিসেম্বর ২০২৬)। সীমানা ক্যাশিয়ার আর সময়।
     */
    public function test_the_shifts_bill_count_does_not_follow_the_branch_in_the_header(): void
    {
        $home = (int) $this->shift->branch_id;
        $bill = \App\Modules\Sales\Models\SalesInvoice::query()->create([
            'document_no' => 'POS-CNT-1', 'customer_id' => \App\Modules\Customer\Models\Customer::query()->firstOrFail()->id,
            'branch_id' => $home, 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '150', 'discount' => '0', 'tax' => '0', 'total' => '150', 'status' => \App\Core\Support\DocumentStatus::CONFIRMED,
        ]);
        $bill->forceFill(['created_by' => $this->cashier->id, 'idempotency_key' => 'pos-count-1'])->save();

        $away = \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'POS-ELSE', 'name_en' => 'Else branch', 'is_active' => true]);
        $shifts = app(\App\Modules\Sales\Services\ShiftService::class);

        $this->assertSame(1, $shifts->figures($this->shift)['bills'], 'নিজের শাখা থেকে দেখলে ১');
        // ⓘ শাখার ছাঁকনি কেবল "সব শাখা" না-দেখা ব্যবহারকারীর ওপর চলে ([[DataScope::viewedBranch()]]) — ক্যাশিয়ারকে এক শাখায় বাঁধা
        $this->cashier->forceFill(['view_all_branches' => false])->save();
        $this->actingAs($this->cashier->fresh());
        CompanyContext::set($this->company->id, (int) $away->id);
        $this->assertSame(0, \App\Modules\Sales\Models\SalesInvoice::query()->whereKey($bill->id)->count(), 'দাবি অন্ধ — শাখার ছাঁকনি বিলটা লুকায়নি');
        $this->assertSame(1, $shifts->figures($this->shift)['bills'], '⛔ অন্য শাখা থেকে দেখলে শিফটের বিল ০ হয়ে গেল');
    }

    /**
     * ⭐ Alt+B ব্যাংকে জমার পর্দা — টাকা তোলার ধাঁচ (মালিকের ok ১০ ডিসেম্বর ২০২৬): স্লিপ নম্বর বাধ্যতামূলক, আর ব্যাংক খাত
     *   কেবল এই শিফটের শাখার — অন্য শাখার বাক্সে বাঁধা ব্যাংক খাত তালিকায় নেই (টাকা তোলার তালিকার একই নিয়ম)।
     */
    public function test_the_deposit_dialog_offers_only_this_branchs_banks_and_asks_for_the_slip(): void
    {
        $bank = $this->bankAccount();
        $away = \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'POS-FARB', 'name_en' => 'Far bank branch', 'is_active' => true]);
        $this->actingAs($this->owner);
        $far = app(CashTillService::class)->create(['name_en' => 'Far Bank Till', 'name_bn' => 'দূরের ব্যাংক বাক্স', 'holder_id' => $this->owner->id]);
        CashTill::query()->withoutGlobalScopes()->whereKey($far->id)->update(['branch_id' => $away->id]);
        \App\Modules\Accounts\Models\Account::query()->whereKey($far->account_id)->update(['money_kind' => \App\Modules\Accounts\Models\Account::BANK]);
        $this->actingAs($this->cashier);

        $html = (string) $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->getContent();
        $start = strpos($html, 'id="pos-dep-h"');
        $this->assertNotFalse($start, '⛔ কাউন্টারে ব্যাংকে জমার পর্দা নেই');
        $dialog = substr($html, $start, (int) strpos($html, '</form>', $start) - $start);

        $this->assertStringContainsString('openDeposit()', $html, '⛔ চাবির সারিতে ব্যাংকে জমার চাবি নেই');
        $this->assertStringContainsString(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), $html);
        $this->assertStringContainsString('value="'.$bank.'"', $dialog, 'এই শাখার (শাখাহীন) ব্যাংক খাত তালিকায় নেই');
        $this->assertStringNotContainsString('value="'.$far->account_id.'"', $dialog, '⛔ অন্য শাখার বাক্সের ব্যাংক খাত জমার তালিকায়');
        $this->assertStringNotContainsString('value="'.$this->safe->account_id.'"', $dialog, '⛔ নগদের সেফ ব্যাংকের তালিকায়');
        $this->assertMatchesRegularExpression('/name="reference"[^>]*required/', $dialog, '⛔ স্লিপ নম্বর ঐচ্ছিক রয়ে গেছে');
    }

    /**
     * ⓘ ভুল পিনে জমার পর্দা আবার খোলে, স্লিপ আর অঙ্ক ভরা থাকে, ভুলটা পর্দার ভেতরে — ক্যাশিয়ার আবার সব লেখেন না
     *   (web-design-guidelines: errors inline, ১০ ডিসেম্বর ২০২৬)। টাকা তোলার পর্দা তখন বন্ধই থাকে।
     */
    public function test_a_wrong_pin_reopens_the_deposit_dialog_with_what_was_typed(): void
    {
        $counter = route('sales.pos.index', ['counter' => 1]);
        $html = (string) $this->followingRedirects()->from($counter)->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [
            '_dialog' => 'deposit', 'amount' => '150', 'to_account_id' => $this->bankAccount(), 'witnessed_by' => $this->owner->id,
            'witness_pin' => '0000', 'reference' => 'DEP-77',
        ])->assertOk()->getContent();

        $this->assertSame(0, ShiftMovement::query()->count(), '⛔ ভুল পিনেও জমা হলো');
        $start = (int) strpos($html, 'id="pos-dep-h"');
        $dialog = substr($html, $start, (int) strpos($html, '</form>', $start) - $start);
        $pick = (int) strpos($html, 'id="pos-pick-h"');
        $this->assertStringNotContainsString('DEP-77', substr($html, $pick, (int) strpos($html, '</form>', $pick) - $pick), '⛔ জমার স্লিপ টাকা তোলার পর্দায় বসল');
        $this->assertStringContainsString('x-init="openDeposit()"', $html, '⛔ ভুলের পর জমার পর্দা বন্ধ — সব আবার লিখতে হয়');
        $this->assertStringContainsString('value="DEP-77"', $dialog, '⛔ স্লিপ নম্বর মুছে গেল');
        $this->assertStringContainsString('value="150"', $dialog, '⛔ অঙ্ক মুছে গেল');
        $this->assertStringContainsString('role="alert"', $dialog, '⛔ ভুলটা পর্দার ভেতরে নেই');
        $this->assertStringNotContainsString('x-init="openPickup()"', $html);
    }

    /**
     * ⛔ "নগদ" টাকা নেওয়ার সারিতে একবারই — খাতহীন কিন্তু ধরন `cash` উপায়ও নগদ গোনা হয় (POS gate round 2, ১০ ডিসেম্বর ২০২৬: ডেমোর
     *   CASH উপায়ে খাত নেই, তাই "নগদ, ব্যাংক ট্রান্সফার, নগদ, বাকি")। কোড 'AAA-…' — সাজানো তালিকার প্রথমে, যাতে take(2)-এ পড়ে।
     */
    public function test_a_cash_kind_method_without_an_account_is_not_a_second_cash_button(): void
    {
        $cash = \App\Modules\MasterData\Models\PaymentMethod::query()->create([
            'code' => 'AAA-CASH', 'name_en' => 'Cash (no account)', 'name_bn' => 'নগদ (খাতহীন)', 'kind' => 'cash', 'account_id' => null, 'is_active' => true,
        ]);
        $this->assertFalse($cash->isCash(), 'দাবি অন্ধ — খাতহীন উপায়কে isCash() নগদ বলছে');

        $bank = \App\Modules\MasterData\Models\PaymentMethod::query()->create([
            'code' => 'AAA-BANK', 'name_en' => 'City Bank', 'name_bn' => 'সিটি ব্যাংক', 'kind' => 'bank', 'account_id' => null, 'is_active' => true,
        ]);

        // ⓘ ছয় বোতামের পর থেকে উপায়গুলো x-data-র তালিকায় ([[PosController::tenderButtons()]]) — তালিকাটাই দেখা হয়
        $tenders = $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->viewData('tenderMethods');

        $this->assertFalse($tenders->contains('id', $cash->id), '⛔ "নগদ" দ্বিতীয়বার বোতামে — খাতহীন নগদ উপায়');
        $this->assertSame('bank', $tenders->firstWhere('id', $bank->id)['group'] ?? null, 'দাবি অন্ধ — অন্য উপায়ও তালিকায় নেই');
    }

    /**
     * ⭐ টাকার ছয় বোতাম (মালিক, ১১ ডিসেম্বর ২০২৬ রাত): নগদ · কার্ড · MFS · ব্যাংক ট্রান্সফার · বাকি · EMI।
     * কোম্পানির উপায় কোন বোতামে যায় — বিকাশ আর নগদ (MFS) এক বোতামে, কার্ড আলাদা, চেক ছয়ের বাইরে; সারি না থাকলে বোতাম চাপা যায় না।
     */
    public function test_the_six_tender_buttons_group_the_companys_methods(): void
    {
        $url = route('sales.pos.index', ['counter' => 1]);
        $before = $this->get($url)->assertOk();
        $this->assertFalse($before->viewData('tenderMethods')->contains('group', 'card'), 'প্রস্তুতিটাই ভুল — কার্ডের উপায় আগেই আছে।');
        $this->assertStringContainsString('title="'.e(__('sales::counter.tender_none')).'"', (string) $before->getContent(),
            '⛔ কার্ডের সারি নেই, তবু বোতাম চাপা যায়।');
        $this->assertStringNotContainsString("openTender('card')", (string) $before->getContent());

        $make = fn (string $code, string $en, string $bn, string $kind) => \App\Modules\MasterData\Models\PaymentMethod::query()->create(
            ['code' => $code, 'name_en' => $en, 'name_bn' => $bn, 'kind' => $kind, 'needs_reference' => true, 'is_active' => true]);
        $bkash = $make('BKASH', 'bKash', 'বিকাশ', 'mfs');
        $nagad = $make('NAGAD', 'Nagad', 'নগদ এমএফএস', 'mfs');
        $card = $make('CARD-CITY', 'City card', 'সিটি কার্ড', 'bank');
        $cheque = $make('CHQ-X', 'Cheque X', 'চেক এক্স', 'cheque');

        $page = $this->get($url)->assertOk();
        $groups = $page->viewData('tenderMethods')->pluck('group', 'id');
        $this->assertSame(['mfs', 'mfs', 'card', 'other'],
            [$groups[$bkash->id] ?? null, $groups[$nagad->id] ?? null, $groups[$card->id] ?? null, $groups[$cheque->id] ?? null], '⛔ উপায় ভুল বোতামে।');

        $html = (string) $page->getContent();
        foreach (['cash', 'card', 'mfs', 'credit'] as $g) {
            $this->assertStringContainsString("openTender('{$g}')", $html, "⛔ {$g} বোতাম চাপা যায় না।");
        }
        $this->assertStringContainsString(e(__('sales::counter.tender_mfs_sub')), $html, '⛔ MFS-এর নিচে "মোবাইল ব্যাংকিং" নেই।');
        /*
         * ⓘ EMI নিজের পপআপে, অন্য টাকার বোতামের মতো (মালিক, ১৯ ডিসেম্বর ২০২৬): প্ল্যান না থাকলেও বোতাম খোলে —
         *   পপআপ কারণ বলে আর প্ল্যান যোগের পাতার লিংক দেয়; প্ল্যানের সারি আর পরিশোধের ঘরে নেই, পপআপে।
         */
        $this->assertMatchesRegularExpression('/data-pos-emi[^>]*@click="openTender\(\'emi\'\)"/su', $html, '⛔ EMI-র বোতাম পপআপ খোলে না।');
        $this->assertDoesNotMatchRegularExpression('/data-pos-emi[^>]*:aria-disabled="hasEmi/su', $html, '⛔ প্ল্যান না থাকলে EMI-র বোতাম এখনো নেভানো।');
        $this->assertStringContainsString(e(__('sales::counter.emi_none')), $html, '⛔ প্ল্যান না থাকলে কারণ বলা হয় না।');
        $this->assertStringContainsString(e(route('pos.emi_plans')), $html, '⛔ প্ল্যান যোগের পাতার লিংক নেই।');
        $this->assertSame(1, substr_count($html, 'data-pos-emi-plans'), '⛔ EMI-র প্ল্যানের সারি পপআপ ছাড়াও পরিশোধের ঘরে।');
    }

    /**
     * ⓘ টাকা তোলার পর্দাও ভুল পিনে আবার খোলে, লেখা ভরা থাকে, ভুলটা ভেতরে — ব্যাংকে জমার একই নিয়ম (POS gate round 2)।
     */
    public function test_a_wrong_pin_reopens_the_pickup_dialog_with_what_was_typed(): void
    {
        $counter = route('sales.pos.index', ['counter' => 1]);
        $html = (string) $this->followingRedirects()->from($counter)->post(route('sales.pos.pickup', ['shift' => $this->shift->id]), [
            '_dialog' => 'pickup', 'amount' => '120', 'to_account_id' => $this->safe->account_id, 'witnessed_by' => $this->owner->id,
            'witness_pin' => '0000', 'reference' => 'ENV-55',
        ])->assertOk()->getContent();

        $this->assertSame(0, ShiftMovement::query()->count(), '⛔ ভুল পিনেও টাকা তোলা হলো');
        $start = (int) strpos($html, 'id="pos-pick-h"');
        $dialog = substr($html, $start, (int) strpos($html, '</form>', $start) - $start);
        $this->assertStringContainsString('x-init="openPickup()"', $html, '⛔ ভুলের পর টাকা তোলার পর্দা বন্ধ');
        $this->assertStringContainsString('value="ENV-55"', $dialog, '⛔ খামের নম্বর মুছে গেল');
        $this->assertStringContainsString('value="120"', $dialog, '⛔ অঙ্ক মুছে গেল');
        $this->assertStringContainsString('role="alert"', $dialog, '⛔ ভুলটা পর্দার ভেতরে নেই');
        $this->assertStringNotContainsString('x-init="openDeposit()"', $html);
    }

    /**
     * ⭐ Z-এর পরে ব্যাংকে জমা — Z-পাতায় গোনা / জমা / বাকি, জমার তালিকা (স্লিপ, ব্যাংক, সাক্ষী, ভাউচার), বোতাম কেবল এই শিফটের
     *   ক্যাশিয়ারের, পর্দায় বাকি টাকা আগে থেকে বসানো (মালিকের ok ১০ ডিসেম্বর ২০২৬, নমুনা প্রস্তাব ক)।
     *   হাতে মেলানো: গোনা 2×1000 + 3×100 + 1×50 + 20×1 = 2,370; জমা 2,000; বাকি 2,370 − 2,000 = 370।
     */
    public function test_the_z_page_shows_counted_deposited_and_left_and_only_the_cashier_gets_the_button(): void
    {
        app(CounterDesk::class)->close($this->shift, [1000 => 2, 100 => 3, 50 => 1, 1 => 20]);
        $bank = $this->bankAccount();

        $html = (string) $this->get(route('sales.shift.show', $this->shift))->assertOk()->getContent();
        $this->assertStringContainsString('data-z-deposit', $html, '⛔ Z-পাতায় ব্যাংকে জমার অংশ নেই');
        $this->assertMatchesRegularExpression('/data-z-left>৳2,370\.00</u', $html, '⛔ জমার আগে বাকি = গোনা টাকা নয়');
        $this->assertStringContainsString('data-z-dep-open', $html, '⛔ ক্যাশিয়ার জমার বোতাম পান না');
        $this->assertDoesNotMatchRegularExpression('/<button(?=[^>]*data-z-dep-open)(?=[^>]*\sdisabled(="disabled")?[\s>])[^>]*>/', $html, '⛔ বাকি আছে, তবু বোতাম বন্ধ');
        $this->assertMatchesRegularExpression('/name="amount"[^>]*value="2370\.00"/', $html, '⛔ পর্দায় বাকি টাকা বসানো নেই');

        $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [
            'amount' => '2000', 'to_account_id' => $bank, 'witnessed_by' => $this->owner->id, 'witness_pin' => '2580', 'reference' => 'DEP-11',
        ])->assertSessionHasNoErrors()->assertRedirect(route('sales.shift.show', $this->shift));

        $html = (string) $this->get(route('sales.shift.show', $this->shift))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-z-counted>৳2,370\.00</u', $html);
        $this->assertMatchesRegularExpression('/data-z-deposited>৳2,000\.00</u', $html, '⛔ জমা হয়েছে-র অঙ্ক ভুল');
        $this->assertMatchesRegularExpression('/data-z-left>৳370\.00</u', $html, '⛔ বাকি = গোনা − জমা নয় (2,370 − 2,000 = 370)');
        $this->assertSame(1, substr_count($html, 'data-z-dep-row'), '⛔ জমার তালিকায় সারি নেই');
        $this->assertStringContainsString('DEP-11', $html, '⛔ তালিকায় স্লিপ নম্বর নেই');
        $voucher = \App\Modules\Accounts\Models\Voucher::query()->findOrFail(ShiftMovement::query()->firstOrFail()->voucher_id);
        $this->assertStringContainsString((string) $voucher->document_no, $html, '⛔ তালিকায় ভাউচার নম্বর নেই');
        $this->assertMatchesRegularExpression('/name="amount"[^>]*value="370\.00"/', $html, '⛔ দ্বিতীয় জমার পর্দায় বাকি 370 বসানো নেই');

        // ⛔ অন্য কেউ (মালিক) পাতা আর তালিকা দেখেন, বোতাম আর ফর্ম নয়
        $this->actingAs($this->owner);
        $html = (string) $this->get(route('sales.shift.show', $this->shift))->assertOk()->getContent();
        $this->assertStringContainsString('data-z-dep-row', $html, 'মালিক জমার তালিকা দেখেন না');
        $this->assertStringNotContainsString('data-z-dep-open', $html, '⛔ অন্যের শিফটে জমার বোতাম');
        $this->assertStringNotContainsString('name="witness_pin"', $html, '⛔ অন্যের শিফটে জমার ফর্ম');
    }

    /** ⓘ সব জমা হয়ে গেলে বোতাম বন্ধ আর "সব জমা হয়েছে" — বাকির বেশি জমা সেবাই ফেরায় ([[ShiftMovements::bankDeposit()]])। */
    public function test_when_everything_is_deposited_the_z_page_says_so_and_takes_no_more(): void
    {
        app(CounterDesk::class)->close($this->shift, [1000 => 2, 100 => 3, 50 => 1, 1 => 20]);
        $bank = $this->bankAccount();
        $base = ['to_account_id' => $bank, 'witnessed_by' => $this->owner->id, 'witness_pin' => '2580'];

        $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [...$base, 'amount' => '2370', 'reference' => 'DEP-21'])->assertSessionHasNoErrors();
        $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [...$base, 'amount' => '0.01', 'reference' => 'DEP-22'])->assertSessionHasErrors('amount');

        $html = (string) $this->get(route('sales.shift.show', $this->shift))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-z-left>৳0\.00</u', $html);
        $this->assertStringContainsString(__('sales::counter.z_dep_all'), $html, '⛔ সব জমার পরেও "সব জমা হয়েছে" লেখা নেই');
        $this->assertMatchesRegularExpression('/<button(?=[^>]*data-z-dep-open)(?=[^>]*\sdisabled(="disabled")?[\s>])[^>]*>/', $html, '⛔ কিছু বাকি নেই, তবু বোতাম চালু');
        $this->assertSame(1, ShiftMovement::query()->count());
    }

    /**
     * ⭐ "সব শাখা" দেখা অবস্থায় কাউন্টার — লেখা সেখানে থামে (ইচ্ছাকৃত, [[RefusesWritesInAllBranchesView]]), তাই মাথায় এক লাইন আর
     *   শিফটের শাখায় যাওয়ার বোতাম (হেডারের একই branch.switch)। এক শাখা দেখলে লাইন নেই, X চলে।
     * ⓘ POS gate, demo ১০ ডিসেম্বর ২০২৬: X চাপলে ৪০৯, ক্যাশিয়ার কেবল "আনা গেল না" দেখতেন — কেন, কোথাও লেখা ছিল না।
     * ⛔ চুপচাপ শাখা বদলানো নয়, পাহারায় ছাড়ও নয় (সমন্বয়ক, ১০ ডিসেম্বর ২০২৬)।
     */
    public function test_in_the_all_branches_view_the_counter_says_so_and_offers_the_shifts_branch(): void
    {
        config(['abos.branch_pin.all_branches_read_only' => true]);
        \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'POS-ALLB', 'name_en' => 'Second branch', 'is_active' => true]);
        $counter = route('sales.pos.index', ['counter' => 1]);
        $x = route('sales.pos.x', ['shift' => $this->shift->id]);
        $forget = function (): void {
            app(\App\Core\Services\DataScope::class)->forget();
            $this->app->forgetScopedInstances();
            $this->actingAs($this->cashier->fresh());
        };

        $this->actingAs($this->cashier->fresh())->post(route('branch.switch'), ['branch_id' => 'all'])->assertRedirect();
        $forget();
        $this->assertTrue(app(\App\Core\Services\AllBranchesView::class)->on($this->cashier->fresh()), 'দাবি অন্ধ — ক্যাশিয়ার "সব শাখা"-তে নেই');

        $html = (string) $this->get($counter)->assertOk()->getContent();
        $start = strpos($html, 'data-pos-all-branches');
        $this->assertNotFalse($start, '⛔ "সব শাখা"-তে কাউন্টারের মাথায় লাইন নেই');
        $line = substr($html, $start, (int) strpos($html, '</button>', $start) - $start);
        $this->assertStringContainsString(e(__('sales::counter.all_branches_line')), $line);
        $this->assertStringContainsString('form="pos-allb-switch"', $line, '⛔ বোতাম নিজের ফর্মে জমা দেয় না');
        // ⛔ ফর্মটা বিলের ফর্মের বাইরে — ভেতরে হলে ব্রাউজার ভেতরের <form> ফেলে দেয়, বোতাম বিক্রির ফর্মের হয়ে যায় (demo, ১০ ডিসেম্বর ২০২৬)
        $own = strpos($html, 'id="pos-allb-switch"');
        $this->assertNotFalse($own, '⛔ শাখা বদলের ফর্ম নেই');
        $billOpen = strrpos(substr($html, 0, (int) strpos($html, 'class="pos-billform"')), '<form');
        $this->assertNotFalse($billOpen, 'দাবি অন্ধ — বিলের ফর্ম পাওয়া গেল না');
        $ownTag = (int) strrpos(substr($html, 0, (int) $own), '<form');   // ⓘ নিজের <form ট্যাগের শুরু — গোনায় নয়
        $between = substr($html, (int) $billOpen, $ownTag - (int) $billOpen);
        $this->assertSame(0, substr_count($between, '<form') - substr_count($between, '</form>'), '⛔ শাখা বদলের ফর্ম বিলের ফর্মের ভেতরে');
        $form = substr($html, (int) $own, (int) strpos($html, '</form>', (int) $own) - (int) $own);
        $this->assertStringContainsString('action="'.route('branch.switch').'"', $form, '⛔ বোতাম হেডারের শাখা বাছার দরজায় যায় না');
        $this->assertStringContainsString('name="branch_id" value="'.$this->shift->branch_id.'"', $form, '⛔ বোতাম শিফটের শাখায় নেয় না');
        $this->assertStringContainsString('class="pos-alert pos-allb"', $html, 'pos-alert-এর চেহারা');
        // ⓘ লাইনটা কেন — এখানে X সত্যিই থামে (পাহারা যেমন ছিল তেমন)
        $this->postJson($x)->assertStatus(409);

        // ── লাইনের বোতাম চাপা: শিফটের শাখায় → লাইন নেই, X চলে
        $this->post(route('branch.switch'), ['branch_id' => (string) $this->shift->branch_id])->assertRedirect();
        $forget();
        CompanyContext::set($this->company->id, (int) $this->shift->branch_id);

        $this->assertStringNotContainsString('data-pos-all-branches', (string) $this->get($counter)->assertOk()->getContent(),
            '⛔ এক শাখা দেখেও "সব শাখা"-র লাইন');
        $this->postJson($x)->assertOk();
    }

    /**
     * ⭐ সূত্র: ড্রয়ারে বাকি = Z-এ গোনা − এ শিফটের সব ব্যাংক-জমা ([[ShiftMovements::leftInDrawer()]]), আর সেটাই জমার সীমা।
     *   প্রতিটা ধাপে: বাকি সূত্রে মেলে; বাকির এক পয়সা বেশি ফেরে; খাতায় ড্রয়ারের ক্রেডিট আর ব্যাংকের ডেবিট = জমার যোগফল।
     *   শেষে ঠিক বাকিটা জমা দিলে বাকি শূন্য (property test, সমন্বয়ক ১১ ডিসেম্বর ২০২৬)।
     *
     * @param  array<int, int>  $notes
     * @param  list<string>  $deposits
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('countsAndDeposits')]
    public function test_what_is_left_is_always_the_count_less_every_deposit(array $notes, string $counted, array $deposits): void
    {
        app(CounterDesk::class)->close($this->shift, $notes);
        $this->assertSame(0, bccomp((string) $this->shift->fresh()->closing_counted, $counted, 4), 'গোনার হাতের অঙ্ক ভুল');
        $bank = $this->bankAccount();
        $moves = app(\App\Modules\Sales\Services\ShiftMovements::class);
        $base = ['to_account_id' => $bank, 'witnessed_by' => $this->owner->id, 'witness_pin' => '2580'];
        $sum = '0';

        foreach ([...$deposits, null] as $i => $amount) {
            $left = $moves->leftInDrawer($this->shift->fresh());
            $this->assertSame(0, bccomp($left, bcsub($counted, $sum, 4), 4), "⛔ ধাপ {$i}: বাকি {$left} ≠ {$counted} − {$sum}");

            $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [...$base, 'amount' => bcadd($left, '0.01', 2), 'reference' => "OVER-{$i}"])
                ->assertSessionHasErrors('amount');

            $amount ??= bcadd($left, '0', 2); // ⓘ শেষ ধাপ: ঠিক বাকিটা
            if (bccomp($amount, '0', 2) <= 0) {
                break;
            }
            $this->post(route('sales.pos.bank_deposit', ['shift' => $this->shift->id]), [...$base, 'amount' => $amount, 'reference' => "DEP-P{$i}"])
                ->assertSessionHasNoErrors();
            $sum = bcadd($sum, $amount, 4);
        }

        $this->assertSame(0, bccomp($moves->leftInDrawer($this->shift->fresh()), '0', 4), '⛔ সব জমার পরেও বাকি শূন্য নয়');
        $this->assertSame(0, bccomp($sum, $counted, 4), '⛔ জমার যোগফল ≠ গোনা টাকা');

        $credit = '0';
        $debit = '0';
        foreach (ShiftMovement::query()->where('counter_shift_id', $this->shift->id)->get() as $move) {
            $voucher = Voucher::query()->findOrFail($move->voucher_id);
            $lines = \App\Models\LedgerEntry::query()->where('source_type', Voucher::SOURCE_TYPES[$voucher->type])->where('source_id', $voucher->id);
            $credit = bcadd($credit, (string) (clone $lines)->where('account_id', $this->drawer->account_id)->sum('credit'), 4);
            $debit = bcadd($debit, (string) (clone $lines)->where('account_id', $bank)->sum('debit'), 4);
        }
        $this->assertSame(0, bccomp($credit, $sum, 4), "⛔ খাতায় ড্রয়ারের ক্রেডিট {$credit} ≠ জমার যোগফল {$sum}");
        $this->assertSame(0, bccomp($debit, $sum, 4), "⛔ খাতায় ব্যাংকের ডেবিট {$debit} ≠ জমার যোগফল {$sum}");
        $this->assertSame(0, ShiftMovement::query()->where('reference', 'like', 'OVER-%')->count(), '⛔ বাকির বেশি জমা ঢুকে গেল');
    }

    /** @return iterable<string, array{array<int, int>, string, list<string>}> */
    public static function countsAndDeposits(): iterable
    {
        // ⓘ গোনা ≤ ড্রয়ারের ৳2,370 (setUp-এর খোলা) — না হলে Z-এ ঘাটতি/বাড়তি, তবু সূত্র একই
        yield 'one deposit, then the rest' => [[1000 => 2, 100 => 3, 50 => 1, 1 => 20], '2370', ['2000']];
        yield 'paisa deposits' => [[1000 => 2, 100 => 3, 50 => 1, 1 => 20], '2370', ['0.01', '999.99', '1000.50']];
        yield 'short count' => [[1000 => 1, 100 => 2], '1200', ['600', '600']];
        yield 'many small' => [[500 => 1, 20 => 3, 1 => 7], '567', ['100', '100', '100', '0.25', '66.75']];
        yield 'all at once' => [[1000 => 2], '2000', []];
    }

    private function bankAccount(): int
    {
        return (int) \App\Modules\Accounts\Models\Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-DEP', 'name_en' => 'Deposit bank', 'name_bn' => 'জমার ব্যাংক',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id,
            'type' => \App\Modules\Accounts\Models\Account::ASSET, 'nature' => \App\Modules\Accounts\Models\Account::DEBIT,
            'money_kind' => \App\Modules\Accounts\Models\Account::BANK,
        ])->id;
    }
}
