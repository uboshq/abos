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
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\MasterData\Models\PaymentMethod;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ বাংলা QR ধাপ ক/খ — পেমেন্ট পদ্ধতি ব্যাংকের QR রাখে, কাউন্টার তা থেকে বিলের টাকাসহ QR পায় (মালিক, ১২ ডিসেম্বর ২০২৬:
 *   "সবভাবেই যাতে করা যায়"; ইসলামী আর ইস্টার্ন ব্যাংকের বাংলা QR)।
 *
 * ⓘ স্থির QR বানানো (কোনো আসল মার্চেন্টের নয়), গড়ন বাংলা QR-এর।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - [[PaymentMethod]]-এর saving-এ যাচাই তুলে দিলে — ভাঙা QR রাখা যায়, প্রত্যাখ্যানের পরীক্ষা লাল।
 * - রাখার আগে trim না করলে — রাখা লেখার পরীক্ষা লাল।
 * - দরজা অঙ্ক/বিল নম্বর না বসিয়ে স্থির QR-টাই ফেরালে — বিলের QR-এর পরীক্ষা লাল।
 */
final class ABanglaQrMethodMakesEachBillsOwnQrTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Account $islami;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        // ⓘ কাউন্টারের দরজা এই চাবি ছাড়া বন্ধ (404) — অন্য কাউন্টারের পরীক্ষার মতোই
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->islami = Account::query()->create([
            'company_id' => $this->company->id,
            'code' => '1102-IBQR',
            'name_en' => 'Islami Bank',
            'name_bn' => 'ইসলামী ব্যাংক',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id,
            'type' => Account::ASSET,
            'nature' => Account::DEBIT,
            'money_kind' => Account::BANK,
            'is_active' => true,
            'status' => DocumentStatus::CONFIRMED,
        ]);
    }

    /** @param  array<string, string>  $fields */
    private static function tlv(array $fields): string
    {
        $out = '';
        foreach ($fields as $tag => $value) {
            $out .= sprintf('%02d%02d%s', (int) $tag, strlen($value), $value);
        }

        return $out;
    }

    private static function shopQr(string $currency = '050', string $country = 'BD'): string
    {
        $body = self::tlv([
            '00' => '01',
            '01' => '11',
            '26' => self::tlv(['00' => 'bd.gov.bb.banglaqr', '01' => '1234567890', '02' => '0001112223334']),
            '52' => '5732',
            '53' => $currency,
            '58' => $country,
            '59' => 'ADI GADGET SHOP',
            '60' => 'DHAKA',
            '62' => self::tlv(['07' => 'POS1']),
        ]).'6304';

        return $body.BanglaQr::crc($body);
    }

    private function method(?string $qr, string $code = 'IBQR'): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'company_id' => $this->company->id,
            'code' => $code, 'name_en' => 'Islami Bangla QR', 'name_bn' => 'ইসলামী বাংলা QR', 'kind' => 'bank',
            'account_id' => $this->islami->id,
            'needs_reference' => true, 'is_active' => true,
            'bangla_qr' => $qr,
        ]);
    }

    public function test_the_banks_qr_is_kept_as_given_without_the_spaces_around_it(): void
    {
        $method = $this->method("  ".self::shopQr()."\n");

        $this->assertSame(self::shopQr(), $method->fresh()->bangla_qr);
        $this->assertNull($this->method('   ', 'IBQR2')->fresh()->bangla_qr, 'ফাঁকা মানে QR নেই');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function badQrs(): array
    {
        $good = self::shopQr();
        $flipped = substr($good, 0, 30).($good[30] === 'A' ? 'B' : 'A').substr($good, 31);

        return [
            'not a QR' => ['hello world', 'bangla_qr_broken'],
            'cut short, no check part' => [substr($good, 0, -8), 'bangla_qr_no_crc'],
            'one character changed' => [$flipped, 'bangla_qr_bad_crc'],
            'dollars' => [self::shopQr('840'), 'bangla_qr_not_taka'],
            'not Bangladesh' => [self::shopQr('050', 'IN'), 'bangla_qr_not_taka'],
        ];
    }

    #[DataProvider('badQrs')]
    public function test_a_qr_that_cannot_make_a_bill_qr_is_refused_on_the_day_it_is_saved(string $qr, string $key): void
    {
        $before = PaymentMethod::query()->count();

        try {
            $this->method($qr);
            $this->fail('ভাঙা QR রাখা হয়ে গেল');
        } catch (ValidationException $e) {
            $this->assertSame([__('master_data::validation.'.$key)], $e->errors()['bangla_qr'] ?? null);
        }

        $this->assertSame($before, PaymentMethod::query()->count(), 'কিছুই রাখা হয়নি');
    }

    public function test_an_existing_method_cannot_be_changed_to_a_broken_qr(): void
    {
        $method = $this->method(self::shopQr());

        $this->expectException(ValidationException::class);
        $method->update(['bangla_qr' => substr(self::shopQr(), 0, -1).'0']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function bills(): array
    {
        return [
            'whole taka' => ['44839', 'POS-1-3307'],
            'with paisa' => ['12345.67', 'EX-2026-00001'],
            'one taka' => ['1', 'A'],
            'largest' => ['9999999999.99', str_repeat('9', 25)],
        ];
    }

    #[DataProvider('bills')]
    public function test_the_counter_gets_a_qr_with_this_bills_amount_and_number(string $amount, string $billNo): void
    {
        $method = $this->method(self::shopQr());

        $res = $this->getJson(route('sales.pos.bill_qr', ['payment_method_id' => $method->id, 'amount' => $amount, 'bill_no' => $billNo]))
            ->assertOk()
            ->assertJson(['amount' => $amount, 'bill_no' => $billNo]);

        $fields = BanglaQr::parse($res->json('payload'));
        $shop = BanglaQr::parse(self::shopQr());

        $this->assertSame('12', $fields['01'], 'প্রতি বিলে নতুন QR');
        $this->assertSame($amount, $fields['54']);
        $this->assertSame($shop['26'], $fields['26'], 'টাকা যে হিসাবে যায় তা অটুট');
        $this->assertSame($shop['59'], $fields['59']);
        $this->assertStringContainsString(self::tlv(['07' => 'POS1']), $fields['62'], 'ব্যাংকের টার্মিনালের ট্যাগ অটুট');
    }

    public function test_the_counter_is_told_why_no_qr_can_be_made(): void
    {
        $noQr = $this->method(null);
        $off = $this->method(self::shopQr(), 'IBQROFF');
        $off->update(['is_active' => false]);
        $good = $this->method(self::shopQr(), 'IBQR3');

        $ask = fn (int $id, string $amount = '100', string $bill = 'POS-1-1') => $this->getJson(route('sales.pos.bill_qr', [
            'payment_method_id' => $id, 'amount' => $amount, 'bill_no' => $bill,
        ]));

        $ask($noQr->id)->assertStatus(422)->assertJson(['message' => __('sales::bangla_qr.none')]);
        $ask($off->id)->assertStatus(422)->assertJson(['message' => __('sales::bangla_qr.unknown_method')]);
        $ask(999999)->assertStatus(422)->assertJson(['message' => __('sales::bangla_qr.unknown_method')]);
        $ask($good->id, '0')->assertStatus(422)->assertJson(['message' => __('sales::bangla_qr.bad_amount')]);
        $ask($good->id, '100', 'বিল-১')->assertStatus(422)->assertJson(['message' => __('sales::bangla_qr.bad_bill_no')]);
        $ask($good->id, '1e3')->assertStatus(422)->assertJsonValidationErrors('amount');
        $ask($good->id, '10.555')->assertStatus(422)->assertJsonValidationErrors('amount');
    }
}
