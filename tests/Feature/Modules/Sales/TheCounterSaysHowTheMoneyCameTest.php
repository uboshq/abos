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
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের টাকা বলে কীভাবে এল — পে-বিল, বাংলা QR, না ব্যাংক ট্রান্সফার (মালিক, ১২ ডিসেম্বর ২০২৬):
 *   "বাংলা কিউআর আলাদা কোনো জিনিস না … প্রত্যেকটা অ্যাকাউন্টে এই দুইটা জিনিস দিলেই তো হয়ে যায়।"
 *
 * ⓘ হিসাব একবারই (বিকাশ মার্চেন্ট, ইসলামী ব্যাংক); পথটা কেবল রসিদে লেখা (`transfer_mode_id`)। টাকা কোন খাতে বসে তা বদলায় না।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - রসিদে `transfer_mode_id` না পাঠালে — পথ লেখার পরীক্ষা লাল।
 * - নগদের পাহারা তুলে দিলে — নগদে পথের পরীক্ষা লাল।
 * - ধরনের পাহারা তুলে দিলে — ব্যাংকে পে-বিলের পরীক্ষা লাল।
 */
final class TheCounterSaysHowTheMoneyCameTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    private Account $bkash;

    private Account $islami;

    private PaymentMethod $bkashMethod;

    private PaymentMethod $islamiMethod;

    private TransferMode $qr;

    private TransferMode $payBill;

    private TransferMode $npsb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $this->bkash = $this->moneyAccount($company, '1105-BKHOW', 'bKash Merchant', StandardChart::MOBILE_MONEY, Account::MFS);
        $this->islami = $this->moneyAccount($company, '1102-IBHOW', 'Islami Bank', StandardChart::BANK, Account::BANK);

        $this->bkashMethod = $this->method($company, 'BKHOW', 'bKash', 'mfs', $this->bkash);
        $this->islamiMethod = $this->method($company, 'IBHOW', 'Islami Bank', 'bank', $this->islami);

        $this->qr = $this->mode($company, 'BANGLA_QR', 'Bangla QR', null);
        $this->payBill = $this->mode($company, 'PAY_BILL', 'Pay bill / Merchant pay', 'mfs');
        $this->npsb = $this->mode($company, 'NPSB', 'NPSB', 'bank');
    }

    /** ⭐ ২,৩০০-এর বিল: ২,০০০ বিকাশে পে-বিলে, ৩০০ ইসলামী ব্যাংকে বাংলা QR-এ — প্রতিটা রসিদে নিজের পথ, টাকা নিজের খাতে */
    public function test_each_part_of_a_split_carries_how_it_came(): void
    {
        $this->checkout('2300', [
            'paid' => '2300',
            'payments' => [
                ['payment_method_id' => (string) $this->bkashMethod->id, 'amount' => '2000', 'reference' => 'TRX-HOW-1',
                    'transfer_mode_id' => (string) $this->payBill->id],
                ['payment_method_id' => (string) $this->islamiMethod->id, 'amount' => '300', 'reference' => 'BQR-HOW-1',
                    'transfer_mode_id' => (string) $this->qr->id],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $byRef = $this->counterReceipts()->keyBy('instrument_no');
        $this->assertSame($this->payBill->id, (int) $byRef['TRX-HOW-1']->transfer_mode_id);
        $this->assertSame($this->qr->id, (int) $byRef['BQR-HOW-1']->transfer_mode_id);

        // ⓘ পথ টাকার খাত বদলায় না। ⭐ MFS-এর টাকা আগে পদ্ধতির ক্লিয়ারিং খাতে, settlement-এর সইয়ে তবেই বিকাশের খাতে (মালিকের বিকল্প খ,
        //   ১৩ ডিসেম্বর ২০২৬) — তাই বিকাশের খাত এখনো শূন্য, ক্লিয়ারিং-এ ২,০০০
        $clearing = app(\App\Modules\Sales\Services\CardClearing::class)->accountFor($this->bkashMethod);
        $this->assertNotNull($clearing, '⛔ MFS-এর ক্লিয়ারিং খাত নেই।');
        $this->assertSame(0, bccomp(\App\Modules\Accounts\Models\Account::query()->findOrFail($clearing)->balanceOn(), '2000', 4));
        $this->assertSame(0, bccomp($this->bkash->fresh()->balanceOn(), '0', 4));
        $this->assertSame(0, bccomp($this->islami->fresh()->balanceOn(), '300', 4));
        $this->assertSame(0, bccomp($this->lastInvoice()->dueAmount(), '0', 4));
    }

    /** ⓘ বাংলা QR বিকাশের হিসাবেও চলে (applies_to খালি), এক-উপায়ের বিলেও পথ বসে */
    public function test_a_single_tender_carries_how_it_came_and_bangla_qr_works_on_mfs_too(): void
    {
        // ⓘ পর্দা এক উপায়েও এক সারি পাঠায় (দরজা উপরের payment_method_id নেয় না)
        $this->checkout('700', ['paid' => '700', 'payments' => [
            ['payment_method_id' => (string) $this->bkashMethod->id, 'amount' => '700', 'reference' => 'TRX-HOW-2',
                'transfer_mode_id' => (string) $this->qr->id],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($this->qr->id, (int) $this->counterReceipts()->sole()->transfer_mode_id);
    }

    /** ⓘ না বললে আগের মতোই — পথ খালি */
    public function test_saying_nothing_leaves_the_way_empty(): void
    {
        $this->checkout('700', ['paid' => '700', 'payments' => [
            ['payment_method_id' => (string) $this->islamiMethod->id, 'amount' => '700', 'reference' => 'BQR-HOW-3'],
        ]])->assertSessionHasNoErrors();

        $this->assertNull($this->counterReceipts()->sole()->transfer_mode_id);
    }

    /** @return array<string, array{0: string}> */
    public static function wrongWays(): array
    {
        return [
            'a way on cash' => ['cash'],
            'pay bill on a bank account' => ['payBillOnBank'],
            'NPSB on bKash' => ['npsbOnBkash'],
            'a way that does not exist' => ['unknown'],
            'a way that is turned off' => ['off'],
        ];
    }

    /** ⛔ ভুল পথ — দরজাতেই থামে, বিল বা রসিদ কিছুই নয় */
    #[DataProvider('wrongWays')]
    public function test_a_wrong_way_is_refused_and_nothing_is_written(string $case): void
    {
        $invoices = SalesInvoice::query()->count();
        $receipts = Voucher::query()->where('type', Voucher::RECEIPT)->count();

        if ($case === 'off') {
            $this->payBill->update(['is_active' => false]);
        }

        $kind = fn (TransferMode $m, PaymentMethod $p) => __('sales::validation.transfer_mode_not_for_kind', ['mode' => $m->name(), 'method' => $p->name()]);

        [$part, $expected] = match ($case) {
            'cash' => [['payment_method_id' => '', 'amount' => '300', 'reference' => '', 'transfer_mode_id' => (string) $this->qr->id],
                __('sales::validation.transfer_mode_not_for_cash')],
            'payBillOnBank' => [['payment_method_id' => (string) $this->islamiMethod->id, 'amount' => '300', 'reference' => 'X1',
                'transfer_mode_id' => (string) $this->payBill->id], $kind($this->payBill, $this->islamiMethod)],
            'npsbOnBkash' => [['payment_method_id' => (string) $this->bkashMethod->id, 'amount' => '300', 'reference' => 'X2',
                'transfer_mode_id' => (string) $this->npsb->id], $kind($this->npsb, $this->bkashMethod)],
            'unknown' => [['payment_method_id' => (string) $this->bkashMethod->id, 'amount' => '300', 'reference' => 'X3',
                'transfer_mode_id' => '999999'], __('sales::validation.unknown_transfer_mode')],
            'off' => [['payment_method_id' => (string) $this->bkashMethod->id, 'amount' => '300', 'reference' => 'X4',
                'transfer_mode_id' => (string) $this->payBill->id], __('sales::validation.unknown_transfer_mode')],
        };

        $this->checkout('300', ['paid' => '300', 'payments' => [$part]])->assertSessionHasErrors('payments');
        $this->assertSame($expected, (string) session('errors')->first('payments'));

        $this->assertSame($invoices, SalesInvoice::query()->count(), '⛔ ভুল পথে বিল বসে গেছে');
        $this->assertSame($receipts, Voucher::query()->where('type', Voucher::RECEIPT)->count(), '⛔ ভুল পথে রসিদ বসে গেছে');
    }

    // ── যন্ত্রপাতি ──────────────────────────────────────────────────────

    private function moneyAccount(Company $company, string $code, string $name, string $parent, string $kind): Account
    {
        return Account::query()->create([
            'company_id' => $company->id,
            'code' => $code,
            'name_en' => $name,
            'name_bn' => $name,
            'parent_id' => StandardChart::find($parent)->id,
            'type' => Account::ASSET,
            'nature' => Account::DEBIT,
            'money_kind' => $kind,
            'is_active' => true,
            'status' => DocumentStatus::CONFIRMED,
        ]);
    }

    private function method(Company $company, string $code, string $name, string $kind, Account $account): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'company_id' => $company->id,
            'code' => $code, 'name_en' => $name, 'name_bn' => $name, 'kind' => $kind,
            'account_id' => $account->id,
            'needs_reference' => true, 'is_active' => true,
        ]);
    }

    private function mode(Company $company, string $code, string $name, ?string $appliesTo): TransferMode
    {
        return TransferMode::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => $code],
            ['name_en' => $name, 'name_bn' => $name, 'applies_to' => $appliesTo, 'is_active' => true],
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

    private function lastInvoice(): SalesInvoice
    {
        return SalesInvoice::query()->latest('id')->firstOrFail();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Voucher> */
    private function counterReceipts()
    {
        return Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)->orderBy('id')->get();
    }
}
