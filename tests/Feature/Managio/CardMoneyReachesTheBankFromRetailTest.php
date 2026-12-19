<?php

declare(strict_types=1);

namespace Tests\Feature\Managio;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\CardSettlement;
use App\Modules\Sales\Services\CardSettlements;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কার্ড ও বিকাশের টাকা মেলানো রিটেইল থেকে — কমার্স বন্ধ Managio-তেও কাউন্টারের কার্ডের টাকা ব্যাংকে পৌঁছায়
 *   (CO, ২১ ডিসেম্বর ২০২৬; মালিকের বিকল্প খ, ১৩ ডিসেম্বর; [[CardSettleController]])।
 *
 * ⛔ পাহারা: Managio, কমার্স বন্ধ → কাউন্টারে কার্ডে বিক্রি → রিটেইলের পাতা থেকে কাগজ → ব্যাংকে নিট, ফি খরচে, clearing শূন্য;
 *   সইয়ের ছক বন্ধ (Managio-র নিয়ম) তাই তখনই খাতায়; রিপোর্ট পেস্টে মেলে; চালু কার্ড/MFS পদ্ধতি বা অপেক্ষার টাকা না থাকলে সারি নেই;
 *   চাবি ছাড়া দরজা বন্ধ।
 */
final class CardMoneyReachesTheBankFromRetailTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Account $bank;

    private PaymentMethod $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        // ⓘ Managio, কমার্স বন্ধ (module.php বুটের সময় পড়া হয়, তাই ডিফল্ট হাতে বসানো)
        config(['abos.edition' => 'managio']);
        app(SettingsService::class)->set('commerce.enabled', false);

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->bank = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-RTCB', 'name_en' => 'City Bank Card Account', 'name_bn' => 'City Bank Card Account',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $this->card = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'CARDRT', 'name_en' => 'City Bank card machine', 'name_bn' => 'সিটি ব্যাংক কার্ড মেশিন',
            'kind' => 'card', 'account_id' => $this->bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        config(['abos.edition' => 'abos']);
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_a_counter_card_sale_reaches_the_bank_from_retail_with_commerce_off(): void
    {
        $this->assertFalse(app(ApprovalEngine::class)->requires('sales', 'card_settlement', null, 'CardSettlement'), 'ডেমোতে ছক চালু — দাবিটা অন্য কিছু মাপছে।');
        $this->get(route('commerce.payment.settle'))->assertNotFound();

        $this->sell('1000', 'APR-R1');
        $this->sell('500', 'APR-R2');
        $this->assertSame(0, bccomp($this->clearing()->balanceOn(), '1500', 4));
        $charges = StandardChart::find(StandardChart::BANK_CHARGES);
        $chargesBefore = $charges->fresh()->balanceOn();

        $this->assertContains(route('pos.card_settle'), $this->menuUrls(), '⛔ রিটেইলের মেনুতে টাকা মেলানোর সারি নেই।');
        $this->get(route('pos.card_settle', ['method' => $this->card->id]))->assertOk()->assertSee('APR-R1')->assertSee('APR-R2');

        $ids = app(CardSettlements::class)->waitingReceipts($this->card)->map(fn (array $r) => (int) $r['receipt']->id)->all();
        $this->post(route('pos.card_settle.submit'), [
            'payment_method_id' => $this->card->id,
            'receipts' => $ids,
            'fee' => '22.50',
            'bank_date' => today()->toDateString(),
            'bank_reference' => 'STL-RT',
        ])->assertRedirect(route('pos.card_settle', ['method' => $this->card->id]))->assertSessionHasNoErrors();

        $doc = CardSettlement::query()->latest('id')->firstOrFail();
        $this->assertSame(CardSettlement::POSTED, $doc->status, '⛔ ছক বন্ধ, তবু কাগজ খাতায় বসেনি।');
        $this->assertNull($doc->approval_id);
        $this->assertSame(0, bccomp($this->bank->fresh()->balanceOn(), '1477.5', 4), '⛔ ব্যাংকে নিট নামেনি।');
        $this->assertSame(0, bccomp(bcsub($charges->fresh()->balanceOn(), $chargesBefore, 4), '22.5', 4), '⛔ ফি খরচে বসেনি।');
        $this->assertSame(0, bccomp($this->clearing()->balanceOn(), '0', 4), '⛔ clearing শূন্য হয়নি।');
        $this->assertCount(0, app(CardSettlements::class)->waitingReceipts($this->card), '⛔ বসা রসিদ এখনো অপেক্ষায়।');
    }

    public function test_a_pasted_report_ticks_only_the_matched_receipts(): void
    {
        $this->sell('1000', 'APR-M1');
        $this->sell('300', 'APR-M2');

        $page = $this->post(route('pos.card_settle.compare'), [
            'payment_method_id' => $this->card->id,
            'report' => "txn,amount\nAPR-M1,1000\nZZZ-9,50",
        ])->assertOk();

        $page->assertSee('APR-M1')->assertSee('ZZZ-9');
        $m1 = (int) app(CardSettlements::class)->waitingReceipts($this->card)->first(fn (array $r) => $r['receipt']->instrument_no === 'APR-M1')['receipt']->id;
        $page->assertViewHas('checked', fn (array $checked) => $checked === [$m1]);
    }

    public function test_no_row_without_a_card_or_mfs_method_or_waiting_money(): void
    {
        PaymentMethod::query()->whereIn('kind', PaymentMethod::SETTLES_LATER)->update(['is_active' => false]);

        $this->assertNotContains(route('pos.card_settle'), $this->menuUrls(), '⛔ কার্ড/MFS ছাড়াই টাকা মেলানোর সারি দেখা গেল।');

        // ⓘ পদ্ধতি বন্ধ, তবু আগের টাকা অপেক্ষায় — সারি ফেরে, যাতে টাকা আটকে না থাকে
        PaymentMethod::query()->whereKey($this->card->id)->update(['is_active' => true]);
        $this->sell('400', 'APR-W1');
        PaymentMethod::query()->whereKey($this->card->id)->update(['is_active' => false]);

        $this->assertContains(route('pos.card_settle'), $this->menuUrls(), '⛔ অপেক্ষার টাকা আছে, তবু সারি নেই।');
    }

    public function test_the_door_needs_its_own_key(): void
    {
        $clerk = User::create(['name' => 'Counter Clerk', 'email' => 'clerk-rt@abos.test', 'password' => 'x']);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);

        $this->actingAs($clerk)->get(route('pos.card_settle'))->assertForbidden();
    }

    private function sell(string $amount, string $reference): void
    {
        app(PosService::class)->checkout([
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'payments' => [['payment_method_id' => $this->card->id, 'amount' => $amount, 'reference' => $reference]],
        ], [
            ['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => $amount],
        ]);
    }

    private function clearing(): Account
    {
        return Account::query()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$this->card->id)->firstOrFail();
    }

    /** @return list<string> মেনুর সব ঠিকানা */
    private function menuUrls(): array
    {
        $urls = [];
        foreach (app(MenuBuilder::class)->forUser($this->owner, false) as $module) {
            foreach ($module['groups'] as $rows) {
                foreach ($rows as $row) {
                    if (($row['url'] ?? null) !== null) {
                        $urls[] = (string) $row['url'];
                    }
                }
            }
        }

        return $urls;
    }
}
