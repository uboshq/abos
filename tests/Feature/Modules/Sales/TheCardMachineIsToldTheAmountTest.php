<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Sales\Models\CardCharge;
use App\Modules\Sales\Models\CardTerminal;
use App\Modules\Sales\Models\CounterEmi;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterOverride;
use App\Modules\Sales\Services\CounterPins;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Support\CardTerminalDrivers;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ কার্ড মেশিনকে অঙ্কটা সার্ভার বলে, মেশিন সই-করা ফল ফেরত দেয় (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়")।
 *
 * ⓘ হাতের উদাহরণ — নমুনার বিল POS-1-3307, ৳৪৪,৮৩৯, EBL-এর মেশিনে: মেশিন টেনে নেয় ৪৪৮৩৯.০০, অনুমোদন 482913, কার্ড …4417;
 *   বিল পাকা হলে EBL-এর খাতে ৪৪,৮৩৯, রসিদের নম্বর 482913, পথ "কার্ড মেশিন", বিলের বাকি ০।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - ফলের অঙ্ক-মেলানো তুলে দিলে — অন্য অঙ্কের ফল বসে যায়।
 * - সই-যাচাই তুলে দিলে — ভুল চাবির ফল বসে যায়।
 * - `spend()` না ডাকলে — একই অনুমোদন দুই বিলে চলে।
 * - CARD-পথে চার্জের দাবি তুলে দিলে — মেশিন ছাড়া কার্ডের টাকা বিলে ওঠে।
 * - হাতে লেখার সময়-পাহারা তুলে দিলে — জোড়া মেশিনে সাথে সাথে হাতে নম্বর বসে।
 * - ম্যানেজারের PIN-এর পাহারা তুলে দিলে — একজন ক্যাশিয়ারই চুপ মেশিনে "কার্ডে পেয়েছি" লিখে দেন।
 */
final class TheCardMachineIsToldTheAmountTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'ebl-machine-secret-for-tests';

    private Company $company;

    private Warehouse $warehouse;

    private Product $product;

    private Account $ebl;

    private PaymentMethod $eblMethod;

    private PaymentMethod $pubaliMethod;

    private TransferMode $card;

    private TransferMode $npsb;

    private CardTerminal $machine;

    private CardTerminal $handMachine;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        // ⓘ জোড়া মেশিন চুপ থাকলে হাতে লেখায় ম্যানেজারের PIN (Nexus CO, ১২ ডিসেম্বর ২০২৬)
        $this->manager = User::factory()->create(['name' => 'Floor Manager', 'current_company_id' => $this->company->id]);
        $this->manager->companies()->attach($this->company->id, ['is_active' => true]);
        // ⛔ অনুমোদক এখন অনুমোদনের চাবিধারী ([[\App\Modules\Sales\Services\CounterOverride]], ২৩ ডিসেম্বর ২০২৬)
        CompanyContext::forCompany((int) $this->company->id, fn () => $this->manager->givePermissionTo(
            Permission::findOrCreate(CounterOverride::PERMISSION, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([$this->owner, $this->manager] as $user) {
            $this->actingAs($user);
            app(CounterPins::class)->set($user, '2580');
        }
        $this->actingAs($this->owner);

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $this->ebl = $this->bankAccount('1102-EBLCM', 'EBL');
        $this->eblMethod = $this->method('EBLCM', 'EBL', $this->ebl);
        $this->pubaliMethod = $this->method('PUBCM', 'Pubali', $this->bankAccount('1102-PUBCM', 'Pubali'));

        $this->card = $this->mode('CARD', 'Card machine');
        $this->npsb = $this->mode('NPSB', 'NPSB');

        $this->machine = CardTerminal::query()->create([
            'name' => 'EBL counter 1', 'payment_method_id' => $this->eblMethod->id,
            'driver' => CardTerminalDrivers::SIGNED_CALLBACK, 'secret' => self::SECRET, 'is_active' => true,
        ]);
        $this->handMachine = CardTerminal::query()->create([
            'name' => 'Pubali counter 1', 'payment_method_id' => $this->pubaliMethod->id,
            'driver' => CardTerminalDrivers::MANUAL, 'is_active' => true,
        ]);
    }

    /**
     * ⭐ কাউন্টারের পাতা মেশিন আর QR-এর পদ্ধতি জানে — নাহলে F9 চার্জ ছাড়াই বিল পাঠায় (s10, ডেমো ১৮ ডিসেম্বর ২০২৬)।
     * ⓘ বন্ধ মেশিন আর QR-হীন পদ্ধতি তালিকায় আসে না; মেশিনের গোপন চাবি পাতায় যায় না।
     */
    public function test_the_counter_page_knows_the_machines_and_the_qr_methods(): void
    {
        $off = $this->method('OFFCM', 'Off', $this->bankAccount('1102-OFFCM', 'Off'));
        CardTerminal::query()->create(['name' => 'Off machine', 'payment_method_id' => $off->id, 'driver' => CardTerminalDrivers::MANUAL, 'is_active' => false]);
        $till = app(CashTillService::class)->create(['name_en' => 'Counter S10', 'name_bn' => 'কাউন্টার S10', 'holder_id' => $this->owner->id]);
        app(ShiftService::class)->open($till, '0');

        $page = $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->assertViewIs('sales::pos.counter');

        $terminals = collect($page->viewData('cardTerminals'));
        $this->assertSame([(string) $this->eblMethod->id, (string) $this->pubaliMethod->id], $terminals->sortBy('name')->pluck('method_id')->values()->all());
        $this->assertSame(['id', 'name', 'method_id'], array_keys($terminals->first()));
        $this->assertStringNotContainsString(self::SECRET, (string) $page->getContent());
        $this->assertNotContains((string) $this->eblMethod->id, collect($page->viewData('qrMethodIds'))->all());
    }

    /** ⭐ হাতের উদাহরণ — অঙ্ক মেশিনে, সই-করা ফল, বিল পাকা, টাকা EBL-এ, পথ "কার্ড মেশিন", অনুমোদন একবারই খরচ */
    public function test_the_machine_pulls_the_amount_and_its_signed_result_pays_the_bill(): void
    {
        $charge = $this->startCharge('44839', 'POS-1-3307');

        $this->signedGet($this->machine)->assertOk()
            ->assertJsonPath('data.charge', $charge->public_id)
            ->assertJsonPath('data.amount', '44839.00')
            ->assertJsonPath('data.bill_no', 'POS-1-3307');

        $this->signedResult($this->machine, $this->approved($charge, '44839.00'))->assertOk();

        $charge->refresh();
        $this->assertSame(CardCharge::APPROVED, $charge->status);
        $this->assertSame('482913', $charge->approval_code);
        $this->assertSame('4417', $charge->card_last4);
        $this->assertFalse($charge->by_hand);

        // ⓘ মেশিনের কাছে আর কিছু নেই
        $this->signedGet($this->machine)->assertOk()->assertJsonPath('data', null);

        $this->checkout('44839', $this->cardPart($charge, '44839', $this->npsb))->assertSessionHasNoErrors()->assertRedirect();

        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)->sole();
        $this->assertSame('482913', $receipt->instrument_no);
        // ⓘ পর্দা NPSB বললেও মেশিনের চার্জ মানে কার্ড মেশিন
        $this->assertSame($this->card->id, (int) $receipt->transfer_mode_id);
        $this->assertSame(0, bccomp($this->ebl->fresh()->balanceOn(), '44839', 4));
        $this->assertSame(0, bccomp(SalesInvoice::query()->latest('id')->firstOrFail()->dueAmount(), '0', 4));
        $this->assertSame($receipt->id, (int) $charge->fresh()->voucher_id);
    }

    /** ⛔ ভুল চাবি, পুরনো সময় বা সই নেই — ৪০১, কিছুই বসে না */
    public function test_a_result_without_the_machines_signature_writes_nothing(): void
    {
        $charge = $this->startCharge('1500', 'POS-1-3308');
        $body = $this->approved($charge, '1500.00');

        $this->signedResult($this->machine, $body, 'another-secret')->assertStatus(401);
        $this->signedResult($this->machine, $body, self::SECRET, time() - 301)->assertStatus(401);
        $this->call('POST', $this->url($this->machine, 'result'), [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(401);
        $this->getJson($this->url($this->machine, 'next'))->assertStatus(401);

        // ⓘ হাতে-লেখার মেশিনের কোনো সই-দরজা নেই
        $this->signedResult($this->handMachine, $body)->assertStatus(404);

        $this->assertSame(CardCharge::SENT, $charge->fresh()->status);
    }

    /** @return array<string, array{0: string}> */
    public static function badResults(): array
    {
        return [
            'another amount' => ['amount'],
            'a broken approval code' => ['code'],
            'no card digits' => ['last4'],
            'a charge of another machine' => ['other'],
        ];
    }

    /** ⛔ অন্য অঙ্ক, ভাঙা নম্বর, বা অন্য মেশিনের চার্জ — বসে না */
    #[DataProvider('badResults')]
    public function test_a_wrong_result_is_refused(string $case): void
    {
        $charge = $this->startCharge('1500', 'POS-1-3309');

        $other = CardTerminal::query()->create([
            'name' => 'EBL counter 2', 'payment_method_id' => $this->eblMethod->id,
            'driver' => CardTerminalDrivers::SIGNED_CALLBACK, 'secret' => self::SECRET, 'is_active' => true,
        ]);

        [$machine, $body, $status] = match ($case) {
            'amount' => [$this->machine, $this->approved($charge, '1500.01'), 422],
            'code' => [$this->machine, $this->approved($charge, '1500.00', 'AB-12'), 422],
            'last4' => [$this->machine, $this->approved($charge, '1500.00', '482913', ''), 422],
            'other' => [$other, $this->approved($charge, '1500.00'), 404],
        };

        $this->signedResult($machine, $body)->assertStatus($status);
        $this->assertSame(CardCharge::SENT, $charge->fresh()->status);
    }

    /** ⓘ একই ফল দুইবার — ঠিক আছে; অন্য ফল — ৪০৯, আগেরটা থাকে */
    public function test_the_same_result_twice_is_fine_and_a_different_one_conflicts(): void
    {
        $charge = $this->startCharge('1500', 'POS-1-3310');
        $body = $this->approved($charge, '1500.00');

        $this->signedResult($this->machine, $body)->assertOk();
        $this->signedResult($this->machine, $body)->assertOk();

        $declined = json_encode(['charge' => $charge->public_id, 'status' => 'declined', 'amount' => '1500.00'], JSON_THROW_ON_ERROR);
        $this->signedResult($this->machine, $declined)->assertStatus(409);

        $this->assertSame(CardCharge::APPROVED, $charge->fresh()->status);
    }

    /**
     * ⛔ জোড়া মেশিনে হাতে নম্বর কেবল মেশিন চুপ থাকলে, আর তখনও আরেকজনের (ম্যানেজারের) PIN-এ — খাতায় কে লিখলেন, কে অনুমোদন দিলেন।
     * ⓘ জোড়া-ছাড়া মেশিনে ক্যাশিয়ার নিজেই, সাথে সাথে (আজকের TrxID-এর মতো)।
     */
    public function test_a_code_by_hand_waits_for_a_silent_machine_and_a_managers_pin(): void
    {
        $charge = $this->startCharge('1500', 'POS-1-3311');
        $slip = ['approval_code' => '482913', 'card_last4' => '4417', 'approver_id' => $this->manager->id, 'approver_pin' => '2580'];

        $this->byHand($charge, $slip)->assertStatus(422)
            ->assertJsonPath('errors.approval_code.0', __('sales::card_machine.by_hand_too_soon', ['seconds' => CardTerminalDrivers::SILENT_SECONDS]));

        $this->travel(CardTerminalDrivers::SILENT_SECONDS + 1)->seconds();

        $this->byHand($charge, ['approver_id' => null] + $slip)->assertStatus(422)
            ->assertJsonPath('errors.approver_id.0', __('sales::card_machine.by_hand_needs_manager'));
        $this->byHand($charge, ['approver_id' => $this->owner->id] + $slip)->assertStatus(422)
            ->assertJsonPath('errors.approver_id.0', __('sales::card_machine.approver_is_you'));
        $this->byHand($charge, ['approver_pin' => '0000'] + $slip)->assertStatus(422)->assertJsonValidationErrors('approver_pin');
        $this->assertSame(CardCharge::SENT, $charge->fresh()->status);

        $this->byHand($charge, $slip)->assertOk()
            ->assertJsonPath('data.status', CardCharge::APPROVED)->assertJsonPath('data.by_hand', true);

        $charge->refresh();
        $this->assertSame($this->owner->id, (int) $charge->typed_by);
        $this->assertSame($this->manager->id, (int) $charge->decided_by);

        $byHand = $this->startCharge('900', 'POS-1-3312', $this->handMachine);
        $this->byHand($byHand, ['approval_code' => 'a1b2c3', 'card_last4' => '0042'])
            ->assertOk()->assertJsonPath('data.approval_code', 'A1B2C3')->assertJsonPath('data.needs_manager', false);
        $this->assertSame($this->owner->id, (int) $byHand->fresh()->decided_by);
    }

    /** ⛔ একটা মেশিনে একসাথে একটাই — চুপ হয়ে যাওয়া পুরনোটা আপনিই বাতিল */
    public function test_one_running_charge_per_machine(): void
    {
        $first = $this->startCharge('1500', 'POS-1-3313');

        $this->postJson(route('sales.pos.card_charge.start'), [
            'card_terminal_id' => $this->machine->id, 'amount' => '700', 'bill_no' => 'POS-1-3314',
        ])->assertStatus(422)->assertJsonPath('errors.card_terminal_id.0', __('sales::card_machine.busy', ['bill' => 'POS-1-3313']));

        $this->travel(CardTerminalDrivers::SILENT_SECONDS + 1)->seconds();

        $this->startCharge('700', 'POS-1-3314');
        $this->assertSame(CardCharge::CANCELLED, $first->fresh()->status);
    }

    /** @return array<string, array{0: string}> */
    public static function wrongCardParts(): array
    {
        return [
            'card money with no charge' => ['none'],
            'a declined charge' => ['declined'],
            'a charge of another amount' => ['amount'],
            'a charge of another bank' => ['bank'],
            'a charge already used' => ['used'],
        ];
    }

    /** ⛔ মেশিন-বাঁধা হিসাবে কার্ডের টাকা কেবল অনুমোদিত, অখরচ, একই অঙ্কের চার্জে — নইলে বিল বা রসিদ কিছুই নয় */
    #[DataProvider('wrongCardParts')]
    public function test_card_money_needs_an_approved_unused_charge_of_that_amount(string $case): void
    {
        $charge = $this->startCharge('1500', 'POS-1-3315');
        $this->signedResult($this->machine, $this->approved($charge, '1500.00'))->assertOk();

        if ($case === 'used') {
            $this->checkout('1500', $this->cardPart($charge, '1500'))->assertSessionHasNoErrors();
        }

        $invoices = SalesInvoice::query()->count();
        $receipts = Voucher::query()->where('type', Voucher::RECEIPT)->count();

        [$part, $expected] = match ($case) {
            'none' => [['payment_method_id' => (string) $this->eblMethod->id, 'amount' => '1500', 'reference' => 'SLIP-1',
                'transfer_mode_id' => (string) $this->card->id], fn () => __('sales::card_machine.charge_required', ['method' => $this->eblMethod->name()])],
            'declined' => [$this->cardPart($this->declinedCharge(), '1500')['payments'][0], fn () => __('sales::card_machine.charge_not_approved')],
            'amount' => [$this->cardPart($charge, '1400')['payments'][0],
                fn () => __('sales::card_machine.charge_other_amount', ['charge' => '1500.00', 'part' => '1400.00'])],
            'bank' => [['payment_method_id' => (string) $this->pubaliMethod->id, 'amount' => '1500', 'reference' => '',
                'card_charge_id' => (string) $charge->id], fn () => __('sales::card_machine.charge_other_method')],
            'used' => [$this->cardPart($charge, '1500')['payments'][0], fn () => __('sales::card_machine.charge_used', ['code' => '482913'])],
        };

        $rate = $case === 'amount' ? '1400' : '1500';
        $this->checkout($rate, ['paid' => $rate, 'payments' => [$part]])->assertSessionHasErrors('payments');
        // ⓘ বার্তা অনুরোধের পরে — দরজা ব্যবহারকারীর ভাষা বসায়, তাই আগে বানালে ইংরেজি হত (Mac run bqr4)
        $this->assertSame($expected(), (string) session('errors')->first('payments'));

        $this->assertSame($invoices, SalesInvoice::query()->count(), '⛔ চার্জ ছাড়া বিল বসে গেছে');
        $this->assertSame($receipts, Voucher::query()->where('type', Voucher::RECEIPT)->count(), '⛔ চার্জ ছাড়া রসিদ বসে গেছে');
    }

    /** ⓘ একই EBL হিসাবে ব্যাংক ট্রান্সফার (NPSB) আগের মতোই — মেশিনের চার্জ লাগে না */
    public function test_a_bank_transfer_to_the_same_account_needs_no_machine(): void
    {
        $this->checkout('2500', ['paid' => '2500', 'payments' => [
            ['payment_method_id' => (string) $this->eblMethod->id, 'amount' => '2500', 'reference' => 'NPSB-77',
                'transfer_mode_id' => (string) $this->npsb->id],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(0, bccomp($this->ebl->fresh()->balanceOn(), '2500', 4));
    }

    /**
     * ⭐ কার্ডে কিস্তি (EMI) মেশিনেও — দুই শাখা মিলল (১২ ডিসেম্বর ২০২৬)। হাতে মেলানো:
     *   ৳44,839 মেশিনে, EBL · ১২ মাস · 4.5% → চার্জ 2,017.755 → ৳2,017.76; EBL-এ ৳44,839 − 2,017.76 = ৳42,821.24; বাকি ০।
     * ⛔ চার্জ ছাড়া কার্ড-মেশিনের EMI ভাগও থামে — কিস্তি বলে মেশিনের পাহারা ছাড় পায় না।
     */
    public function test_an_instalment_on_the_machine_keeps_both_the_charge_and_the_bank_fee(): void
    {
        $plan = app(EmiPlanService::class)->save([
            'payment_method_id' => $this->eblMethod->id, 'months' => 12, 'merchant_rate' => '4.5', 'min_amount' => '5000',
        ]);

        $bare = ['paid' => '44839', 'payments' => [[
            'payment_method_id' => (string) $this->eblMethod->id, 'amount' => '44839', 'reference' => 'APR-1',
            'transfer_mode_id' => (string) $this->card->id, 'emi_plan_id' => (string) $plan->id,
        ]]];
        $this->checkout('44839', $bare)->assertSessionHasErrors('payments');
        $this->assertSame(0, SalesInvoice::query()->count(), '⛔ চার্জ ছাড়া EMI বিল বসে গেছে');
        $this->assertSame(0, CounterEmi::query()->count());

        $charge = $this->startCharge('44839', 'POS-1-3307');
        $this->signedResult($this->machine, $this->approved($charge, '44839.00'))->assertOk();

        $money = $this->cardPart($charge, '44839');
        $money['payments'][0]['emi_plan_id'] = (string) $plan->id;
        $this->checkout('44839', $money)->assertSessionHasNoErrors()->assertRedirect();

        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)->sole();
        $this->assertSame('482913', $receipt->instrument_no, '⛔ রসিদে মেশিনের অনুমোদন নম্বর নেই।');
        $this->assertSame($this->card->id, (int) $receipt->transfer_mode_id, '⛔ রসিদে "কার্ড মেশিন" পথ নেই।');
        $this->assertStringContainsString($plan->label(), (string) $receipt->narration, '⛔ রসিদে প্ল্যান নেই।');
        $this->assertSame($receipt->id, (int) $charge->fresh()->voucher_id, '⛔ মেশিনের চার্জ খরচ হয়নি।');

        $emi = CounterEmi::query()->sole();
        $this->assertSame(0, bccomp((string) $emi->charge, '2017.76', 4), '⛔ ব্যাংকের চার্জ ২,০১৭.৭৬ নয়।');
        $this->assertSame($receipt->id, (int) $emi->receipt_voucher_id);
        $this->assertSame(0, bccomp($this->ebl->fresh()->balanceOn(), '42821.24', 4), '⛔ EBL-এ ৳42,821.24 নয়।');
        $this->assertSame(0, bccomp(SalesInvoice::query()->latest('id')->firstOrFail()->dueAmount(), '0', 4));
    }

    /**
     * ⭐ এক চার্জ = এক বিক্রি, ধীর সংযোগে বা অফলাইন সারি থেকে একই বিক্রি আবার এলেও (Nexus CO, ১২ ডিসেম্বর ২০২৬):
     *   একই চাবিতে দ্বিতীয়বার → আগের বিলটাই, নতুন বিল-রসিদ নেই, চার্জ "আগেই খরচ" বলে থামে না।
     * ⛔ অন্য চাবিতে একই চার্জ → থামে (দ্বিতীয় ক্রেতার বিলে একই কার্ডের টাকা নয়)।
     */
    public function test_a_replayed_sale_with_its_key_spends_the_charge_once(): void
    {
        $charge = $this->startCharge('2500', 'POS-1-3320');
        $this->signedResult($this->machine, $this->approved($charge, '2500.00'))->assertOk();

        $money = $this->cardPart($charge, '2500') + ['idempotency_key' => 'till-1-cart-77'];
        $this->checkout('2500', $money)->assertSessionHasNoErrors()->assertRedirect();
        $this->checkout('2500', $money)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, SalesInvoice::query()->count(), '⛔ একই চাবিতে দুই বিল');
        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->sole();
        $this->assertSame($receipt->id, (int) $charge->fresh()->voucher_id);
        $this->assertSame(0, bccomp($this->ebl->fresh()->balanceOn(), '2500', 4), '⛔ EBL-এ টাকা দুবার');

        $other = $this->cardPart($charge, '2500') + ['idempotency_key' => 'till-1-cart-78'];
        $this->checkout('2500', $other)->assertSessionHasErrors('payments');
        $this->assertSame(1, SalesInvoice::query()->count(), '⛔ একই চার্জে দ্বিতীয় বিল');
    }

    // ── যন্ত্রপাতি ──────────────────────────────────────────────────────

    private function startCharge(string $amount, string $billNo, ?CardTerminal $machine = null): CardCharge
    {
        $id = $this->postJson(route('sales.pos.card_charge.start'), [
            'card_terminal_id' => ($machine ?? $this->machine)->id, 'amount' => $amount, 'bill_no' => $billNo,
        ])->assertCreated()->json('data.id');

        return CardCharge::query()->findOrFail($id);
    }

    /** @param  array<string, mixed>  $slip */
    private function byHand(CardCharge $charge, array $slip): TestResponse
    {
        return $this->postJson(route('sales.pos.card_charge.by_hand', $charge->public_id), $slip);
    }

    private function declinedCharge(): CardCharge
    {
        $this->travel(CardTerminalDrivers::SILENT_SECONDS + 1)->seconds();
        $charge = $this->startCharge('1500', 'POS-1-3399');
        $body = json_encode(['charge' => $charge->public_id, 'status' => 'declined', 'amount' => '1500.00'], JSON_THROW_ON_ERROR);
        $this->signedResult($this->machine, $body)->assertOk();

        return $charge->fresh();
    }

    private function approved(CardCharge $charge, string $amount, string $code = '482913', string $last4 = '4417'): string
    {
        return json_encode([
            'charge' => $charge->public_id, 'status' => 'approved', 'amount' => $amount,
            'approval_code' => $code, 'card_last4' => $last4, 'scheme' => 'VISA', 'rrn' => '334912345678',
        ], JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function cardPart(CardCharge $charge, string $amount, ?TransferMode $mode = null): array
    {
        return ['paid' => $amount, 'payments' => [[
            'payment_method_id' => (string) $this->eblMethod->id, 'amount' => $amount, 'reference' => '',
            'transfer_mode_id' => (string) ($mode ?? $this->card)->id, 'card_charge_id' => (string) $charge->id,
        ]]];
    }

    private function url(CardTerminal $machine, string $what): string
    {
        return '/api/v1/card-terminals/'.$this->company->public_id.'/'.$machine->public_id.'/'.$what;
    }

    private function signedGet(CardTerminal $machine): TestResponse
    {
        $ts = (string) time();

        return $this->withHeaders([
            'X-ABOS-Timestamp' => $ts,
            'X-ABOS-Signature' => 'sha256='.hash_hmac('sha256', $ts.'.', self::SECRET),
        ])->getJson($this->url($machine, 'next'));
    }

    private function signedResult(CardTerminal $machine, string $body, string $secret = self::SECRET, ?int $at = null): TestResponse
    {
        $ts = (string) ($at ?? time());

        return $this->call('POST', $this->url($machine, 'result'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ABOS_TIMESTAMP' => $ts,
            'HTTP_X_ABOS_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, $secret),
        ], $body);
    }

    private function bankAccount(string $code, string $name): Account
    {
        return Account::query()->create([
            'company_id' => $this->company->id, 'code' => $code, 'name_en' => $name, 'name_bn' => $name,
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
    }

    private function method(string $code, string $name, Account $account): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => $code, 'name_en' => $name, 'name_bn' => $name, 'kind' => 'bank',
            'account_id' => $account->id, 'needs_reference' => true, 'is_active' => true,
        ]);
    }

    private function mode(string $code, string $name): TransferMode
    {
        return TransferMode::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'code' => $code],
            ['name_en' => $name, 'name_bn' => $name, 'applies_to' => 'bank', 'is_active' => true],
        );
    }

    /** @param  array<string, mixed>  $money */
    private function checkout(string $rate, array $money): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => $rate]],
            ...$money,
        ]);
    }
}
