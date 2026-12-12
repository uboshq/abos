<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\BanglaQr;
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
use App\Modules\Sales\Models\QrNoticeSource;
use App\Modules\Sales\Models\QrPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\QrPaymentService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ বাংলা QR ধাপ গ — ব্যাংকের "টাকা এল" খবরেই বিল মেটে (১২ ডিসেম্বর ২০২৬; কার্ড মেশিন আর MFS-এর যমজ)।
 *
 * ⓘ হাতের উদাহরণ — নমুনার বিল POS-1-3307, ৳44,839, ইসলামী ব্যাংকের বাংলা QR: সার্ভার QR-এ বসায় 44839 আর POS-1-3307;
 *   ব্যাংক খবর দেয় paid, রেফারেন্স IBL2612120001, দাতা 20501234567। বিল পাকা হলে ইসলামীর খাতে 44,839, রসিদের নম্বর
 *   IBL2612120001, পথ "বাংলা QR", দাতার কেবল ********567, বিলের বাকি ০।
 * ⓘ স্থির QR বানানো (কোনো আসল মার্চেন্টের নয়), গড়ন বাংলা QR-এর।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - খবরের অঙ্ক-মেলানো তুলে দিলে — অন্য অঙ্কের খবর বসে যায়।
 * - সই-যাচাই তুলে দিলে — ভুল চাবির খবর বসে যায়।
 * - `spend()` না ডাকলে — একই রেফারেন্স দুই বিলে চলে।
 * - মেয়াদের পাহারা তুলে দিলে — ১০ মিনিট পেরোনো QR-এ খবর বসে যায়।
 */
final class TheBanksQrNoticeSettlesTheBillTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'islami-qr-notice-secret-for-tests';

    private const REF = 'IBL2612120001';

    private const BILL = 'POS-1-3307';

    private Company $company;

    private Warehouse $warehouse;

    private Product $product;

    private Account $islami;

    private PaymentMethod $islamiQr;

    private PaymentMethod $eblQr;

    private TransferMode $banglaQr;

    private QrNoticeSource $source;

    private QrNoticeSource $handSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $this->islami = $this->bankAccount('1102-IBQRN', 'Islami Bank');
        $this->islamiQr = $this->method('IBQRN', 'Islami Bangla QR', $this->islami, 'bank', self::shopQr());
        $this->eblQr = $this->method('EBQRN', 'EBL Bangla QR', $this->bankAccount('1102-EBQRN', 'EBL'), 'bank', self::shopQr());

        $this->banglaQr = TransferMode::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'BANGLA_QR'],
            ['name_en' => 'Bangla QR', 'name_bn' => 'বাংলা QR', 'applies_to' => null, 'is_active' => true],
        );

        $this->source = QrNoticeSource::query()->create([
            'payment_method_id' => $this->islamiQr->id, 'driver' => QrNoticeSource::SIGNED_CALLBACK, 'secret' => self::SECRET, 'is_active' => true,
        ]);
        $this->handSource = QrNoticeSource::query()->create([
            'payment_method_id' => $this->eblQr->id, 'driver' => QrNoticeSource::MANUAL, 'is_active' => true,
        ]);
    }

    /** ⭐ হাতের উদাহরণ — ৳44,839 → বিলের QR → ব্যাংকের খবর → রসিদ */
    public function test_the_banks_notice_for_the_bill_qr_pays_the_bill(): void
    {
        $started = $this->postJson(route('sales.pos.qr_payment.start'), [
            'payment_method_id' => $this->islamiQr->id, 'amount' => '44839', 'bill_no' => self::BILL,
        ])->assertCreated();
        $qr = QrPayment::query()->findOrFail($started->json('data.id'));
        $payload = (string) $started->json('data.payload');

        // ⓘ QR-এ সার্ভারের অঙ্ক আর বিল নম্বর — ক্যাশিয়ার টাইপ করেন না
        $this->assertSame('44839', BanglaQr::amountOf($payload));
        $this->assertSame(self::BILL, BanglaQr::billNoOf($payload));
        $this->assertSame(hash('sha256', $payload), $qr->payload_hash);
        $this->assertSame(QrPayment::PENDING, $qr->status);

        $this->notice($this->paid(self::BILL, '44839.00'))->assertOk();

        $qr->refresh();
        $this->assertSame(QrPayment::PAID, $qr->status);
        $this->assertSame(self::REF, $qr->bank_ref);
        $this->assertSame('********567', $qr->payer_account, '⛔ দাতার পুরো হিসাব নম্বর খাতায় বসেছে');

        $this->checkout('44839', $this->qrPart($qr, '44839'))->assertSessionHasNoErrors()->assertRedirect();

        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)->sole();
        $this->assertSame(self::REF, $receipt->instrument_no);
        $this->assertSame($this->banglaQr->id, (int) $receipt->transfer_mode_id, '⛔ পথ বাংলা QR নয়');
        $this->assertSame(0, bccomp($this->islami->fresh()->balanceOn(), '44839', 4), '⛔ ইসলামীতে ৪৪,৮৩৯ নয়');
        $this->assertSame(0, bccomp(SalesInvoice::query()->latest('id')->firstOrFail()->dueAmount(), '0', 4));
        $this->assertSame($receipt->id, (int) $qr->fresh()->voucher_id);
    }

    /** ⛔ ভুল চাবি, পুরনো সময় বা সই নেই — ৪০১, কিছুই বসে না; হাতের উৎসের সই-দরজাই নেই */
    public function test_a_notice_without_the_banks_signature_writes_nothing(): void
    {
        $qr = $this->start('1500', 'POS-1-3308');
        $body = $this->paid('POS-1-3308', '1500.00');
        $rows = QrPayment::query()->count();

        $this->notice($body, 'another-secret')->assertStatus(401);
        $this->notice($body, self::SECRET, time() - 301)->assertStatus(401);
        $this->call('POST', $this->url($this->source), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body)
            ->assertStatus(401);
        $this->notice($body, self::SECRET, null, $this->handSource)->assertStatus(404);

        $this->assertSame(QrPayment::PENDING, $qr->fresh()->status);
        $this->assertSame($rows, QrPayment::query()->count(), '⛔ সই ছাড়া খবর খাতায় বসেছে');
    }

    /** @return array<string, array{0: string}> */
    public static function badNotices(): array
    {
        return [
            'one paisa more' => ['more'],
            'one paisa less' => ['less'],
            'a broken bank reference' => ['ref'],
            'a broken payer account' => ['payer'],
        ];
    }

    /** ⛔ অঙ্ক পয়সা পর্যন্ত, ঠিক রেফারেন্স, ঠিক হিসাব নম্বর — নইলে কিছুই বসে না */
    #[DataProvider('badNotices')]
    public function test_a_wrong_notice_is_refused(string $case): void
    {
        $qr = $this->start('1500', 'POS-1-3309');
        $rows = QrPayment::query()->count();

        $body = match ($case) {
            'more' => $this->paid('POS-1-3309', '1500.01'),
            'less' => $this->paid('POS-1-3309', '1499.99'),
            'ref' => $this->paid('POS-1-3309', '1500.00', 'IB-1'),
            'payer' => $this->paid('POS-1-3309', '1500.00', self::REF, '12'),
        };

        $this->notice($body)->assertStatus(422);
        $this->assertSame(QrPayment::PENDING, $qr->fresh()->status);
        $this->assertSame($rows, QrPayment::query()->count());
    }

    /** ⓘ একই খবর দুইবার — ঠিক আছে; একই রেফারেন্স অন্য বিলে, বা পরিশোধের পরে "ব্যর্থ" — ৪০৯ */
    public function test_the_same_notice_twice_is_fine_and_a_different_one_conflicts(): void
    {
        $qr = $this->start('1500', 'POS-1-3310');
        $body = $this->paid('POS-1-3310', '1500.00');

        $this->notice($body)->assertOk();
        $this->notice($body)->assertOk();

        $other = $this->start('1500', 'POS-1-3311');
        $this->notice($this->paid('POS-1-3311', '1500.00'))->assertStatus(409);
        $this->assertSame(QrPayment::PENDING, $other->fresh()->status, '⛔ একটা রেফারেন্স দুই বিলে বসেছে');

        $failed = json_encode(['bill_no' => 'POS-1-3310', 'amount' => '1500.00', 'status' => 'failed'], JSON_THROW_ON_ERROR);
        $this->notice($failed)->assertStatus(409);
        $this->notice($this->paid('POS-1-3310', '1500.00', 'IBL2612129999'))->assertStatus(409);

        $this->assertSame(QrPayment::PAID, $qr->fresh()->status);
        $this->assertSame(self::REF, $qr->fresh()->bank_ref);
    }

    /** ⛔ অপেক্ষায় QR নেই (অচেনা বিল, বা মেয়াদ গেছে) — খবর হারায় না, `orphan` হয়ে থাকে; বিলের QR বসে না */
    public function test_a_notice_with_no_waiting_qr_is_kept_as_an_orphan(): void
    {
        $this->notice($this->paid('POS-9-0001', '700.00', 'IBL2612120777'))->assertStatus(202);

        $orphan = QrPayment::query()->where('bank_ref', 'IBL2612120777')->sole();
        $this->assertSame(QrPayment::ORPHAN, $orphan->status);
        $this->assertSame('POS-9-0001', $orphan->bill_no);
        $this->assertSame(0, bccomp((string) $orphan->amount, '700', 4));
        $this->assertNull($orphan->payload);

        $late = $this->start('1500', 'POS-1-3312');
        $this->travel(QrPaymentService::LIFETIME_MINUTES + 1)->minutes();

        $this->notice($this->paid('POS-1-3312', '1500.00'))->assertStatus(202);
        $this->assertSame(QrPayment::PENDING, $late->fresh()->status, '⛔ মেয়াদ পেরোনো QR-এ ব্যাংকের খবর বসেছে');
        $this->assertTrue($late->fresh()->hasLapsed());
        $this->assertSame(QrPayment::ORPHAN, QrPayment::query()->where('bank_ref', self::REF)->sole()->status);

        // ⓘ একই খবর আবার — অনাথ সারিটা একটাই থাকে
        $this->notice($this->paid('POS-1-3312', '1500.00'))->assertOk();
        $this->assertSame(1, QrPayment::query()->where('bank_ref', self::REF)->count());
    }

    /** ⓘ একই বিলের নতুন QR পুরনোটা বাতিল করে — গ্রাহকের ফোনে দুটো চলতি QR থাকে না */
    public function test_a_new_qr_for_the_same_bill_cancels_the_older_one(): void
    {
        $first = $this->start('1500', 'POS-1-3313');
        $second = $this->start('1600', 'POS-1-3313');

        $this->assertSame(QrPayment::CANCELLED, $first->fresh()->status);
        $this->assertSame(QrPayment::PENDING, $second->fresh()->status);

        $this->notice($this->paid('POS-1-3313', '1600.00'))->assertOk();
        $this->assertSame(QrPayment::PAID, $second->fresh()->status);
    }

    /** @return array<string, array{0: string}> */
    public static function closedMethods(): array
    {
        return [
            'a cash method' => ['cash'],
            'a method with no bank QR' => ['none'],
            'a switched-off method' => ['off'],
            'no amount' => ['zero'],
        ];
    }

    /** ⛔ নগদ, QR ছাড়া, বন্ধ পদ্ধতি বা শূন্য অঙ্ক — QR খোলে না, কিছুই লেখে না */
    #[DataProvider('closedMethods')]
    public function test_a_bill_qr_opens_only_on_a_live_bank_or_mfs_method_with_a_qr(string $case): void
    {
        $method = $this->islamiQr;
        $amount = '1500';

        if ($case === 'cash') {
            $method = $this->method('CSQRN', 'Cash', app(CashTillService::class)->ensurePrimaryTill()->account, 'cash', self::shopQr());
        } elseif ($case === 'none') {
            $method = $this->method('NOQRN', 'No QR', $this->bankAccount('1102-NOQRN', 'No QR bank'), 'bank', null);
        } elseif ($case === 'off') {
            $method->update(['is_active' => false]);
        } else {
            $amount = '0';
        }

        $message = match ($case) {
            'cash' => __('sales::qr_notice.not_bank_or_mfs'),
            'none' => __('sales::bangla_qr.none'),
            'off' => __('sales::bangla_qr.unknown_method'),
            'zero' => __('sales::bangla_qr.bad_amount'),
        };

        $before = QrPayment::query()->count();

        $this->postJson(route('sales.pos.qr_payment.start'), ['payment_method_id' => $method->id, 'amount' => $amount, 'bill_no' => 'POS-1-3314'])
            ->assertStatus(422)->assertJsonPath('errors.payment_method_id.0', $message);

        $this->assertSame($before, QrPayment::query()->count(), '⛔ ভুল পদ্ধতিতে QR খুলেছে');
    }

    /** @return array<string, array{0: string}> */
    public static function wrongQrParts(): array
    {
        return [
            'Bangla QR money with no bill QR' => ['none'],
            'a QR the bank has not paid' => ['pending'],
            'an expired QR' => ['expired'],
            'a QR of another amount' => ['amount'],
            'a QR of another account' => ['method'],
            'a QR already used' => ['used'],
            'an orphan notice' => ['orphan'],
        ];
    }

    /** ⛔ বাংলা QR-এর টাকা কেবল পরিশোধিত, মেয়াদের ভেতরের, অখরচ, একই অঙ্কের QR-এ — নইলে বিল বা রসিদ কিছুই নয় */
    #[DataProvider('wrongQrParts')]
    public function test_qr_money_needs_a_paid_unused_qr_of_that_amount(string $case): void
    {
        $qr = $this->start('1500', 'POS-1-3315');

        if (! in_array($case, ['pending', 'expired'], true)) {
            $this->notice($this->paid('POS-1-3315', '1500.00'))->assertOk();
        }

        if ($case === 'expired') {
            $this->travel(QrPaymentService::LIFETIME_MINUTES + 1)->minutes();
        }

        if ($case === 'used') {
            $this->checkout('1500', $this->qrPart($qr, '1500'))->assertSessionHasNoErrors();
        }

        if ($case === 'orphan') {
            $this->notice($this->paid('POS-9-0002', '1500.00', 'IBL2612120888'))->assertStatus(202);
            $qr = QrPayment::query()->where('bank_ref', 'IBL2612120888')->sole();
        }

        $invoices = SalesInvoice::query()->count();
        $receipts = Voucher::query()->where('type', Voucher::RECEIPT)->count();

        [$part, $expected] = match ($case) {
            'none' => [['payment_method_id' => (string) $this->islamiQr->id, 'amount' => '1500', 'reference' => 'TYPED123',
                'transfer_mode_id' => (string) $this->banglaQr->id], __('sales::qr_notice.payment_required', ['method' => $this->islamiQr->name()])],
            'pending', 'orphan' => [$this->qrPart($qr, '1500')['payments'][0], __('sales::qr_notice.not_paid')],
            'expired' => [$this->qrPart($qr, '1500')['payments'][0], __('sales::qr_notice.expired', ['minutes' => QrPaymentService::LIFETIME_MINUTES])],
            'amount' => [$this->qrPart($qr, '1400')['payments'][0], __('sales::qr_notice.other_amount', ['qr' => '1500.00', 'part' => '1400.00'])],
            'method' => [['payment_method_id' => (string) $this->eblQr->id, 'amount' => '1500', 'reference' => '',
                'qr_payment_id' => (string) $qr->id], __('sales::qr_notice.other_method')],
            'used' => [$this->qrPart($qr, '1500')['payments'][0], __('sales::qr_notice.ref_used', ['ref' => self::REF])],
        };

        $rate = $case === 'amount' ? '1400' : '1500';
        $this->checkout($rate, ['paid' => $rate, 'payments' => [$part]])->assertSessionHasErrors('payments');
        $this->assertSame($expected, (string) session('errors')->first('payments'));

        $this->assertSame($invoices, SalesInvoice::query()->count(), '⛔ QR ছাড়া বিল বসে গেছে');
        $this->assertSame($receipts, Voucher::query()->where('type', Voucher::RECEIPT)->count(), '⛔ QR ছাড়া রসিদ বসে গেছে');
    }

    /** ⓘ খবর জোড়া নেই এমন হিসাবে (EBL, হাতের উৎস) আগের পথ ভাঙে না — ক্যাশিয়ার রেফারেন্স লেখেন */
    public function test_a_typed_reference_still_works_where_no_notice_is_connected(): void
    {
        $this->checkout('2500', ['paid' => '2500', 'payments' => [
            ['payment_method_id' => (string) $this->eblQr->id, 'amount' => '2500', 'reference' => 'EBL-TYPED-1',
                'transfer_mode_id' => (string) $this->banglaQr->id],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)->sole();
        $this->assertSame('EBL-TYPED-1', $receipt->instrument_no);
        $this->assertSame($this->banglaQr->id, (int) $receipt->transfer_mode_id);
    }

    /** ⓘ ভাষার প্রতিটা চাবি দুই ভাষাতেই আছে */
    public function test_every_message_exists_in_both_languages(): void
    {
        $bn = require base_path('app/Modules/Sales/Resources/lang/bn/qr_notice.php');
        $en = require base_path('app/Modules/Sales/Resources/lang/en/qr_notice.php');

        $this->assertSame(array_keys($bn), array_keys($en));
    }

    // ── যন্ত্রপাতি ──────────────────────────────────────────────────────

    /** @param  array<string, string>  $fields */
    private static function tlv(array $fields): string
    {
        $out = '';
        foreach ($fields as $tag => $value) {
            $out .= sprintf('%02d%02d%s', (int) $tag, strlen($value), $value);
        }

        return $out;
    }

    private static function shopQr(): string
    {
        $body = self::tlv([
            '00' => '01',
            '01' => '11',
            '26' => self::tlv(['00' => 'bd.gov.bb.banglaqr', '01' => '1234567890', '02' => '0001112223334']),
            '52' => '5732',
            '53' => '050',
            '58' => 'BD',
            '59' => 'ADI GADGET SHOP',
            '60' => 'DHAKA',
            '62' => self::tlv(['07' => 'POS1']),
        ]).'6304';

        return $body.BanglaQr::crc($body);
    }

    private function start(string $amount, string $billNo): QrPayment
    {
        $id = $this->postJson(route('sales.pos.qr_payment.start'), [
            'payment_method_id' => $this->islamiQr->id, 'amount' => $amount, 'bill_no' => $billNo,
        ])->assertCreated()->json('data.id');

        return QrPayment::query()->findOrFail($id);
    }

    private function paid(string $billNo, string $amount, string $ref = self::REF, string $payer = '20501234567'): string
    {
        return json_encode(['bill_no' => $billNo, 'amount' => $amount, 'status' => 'paid', 'bank_ref' => $ref, 'payer' => $payer], JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function qrPart(QrPayment $qr, string $amount): array
    {
        return ['paid' => $amount, 'payments' => [[
            'payment_method_id' => (string) $this->islamiQr->id, 'amount' => $amount, 'reference' => '',
            'qr_payment_id' => (string) $qr->id,
        ]]];
    }

    private function url(QrNoticeSource $source): string
    {
        return '/api/v1/qr-notices/'.$this->company->public_id.'/'.$source->public_id.'/result';
    }

    private function notice(string $body, string $secret = self::SECRET, ?int $at = null, ?QrNoticeSource $source = null): TestResponse
    {
        $ts = (string) ($at ?? time());

        return $this->call('POST', $this->url($source ?? $this->source), [], [], [], [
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

    private function method(string $code, string $name, Account $account, string $kind, ?string $qr): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => $code, 'name_en' => $name, 'name_bn' => $name, 'kind' => $kind,
            'account_id' => $account->id, 'needs_reference' => $kind !== 'cash', 'is_active' => true, 'bangla_qr' => $qr,
        ]);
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
