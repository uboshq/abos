<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ গ্যাজেট কাউন্টারের খাতা — মালিক, ১১ ডিসেম্বর ২০২৬ ("ওকে ঠিক আছে কাজ শুরু করো")।
 *
 * ⓘ একটা ফোনের দুইটা IMEI, দুইটাই খাতায়, দুইটাই ইউনিক — ধরন বাদ দিয়ে ([[SerialIdentifier]])। পুরনো কেনা যন্ত্র
 *   গ্রেড নিয়ে `in_qc`-তে ঢোকে, আর QC পাসের আগে বেচা যায় না ([[SerialNumberService::passQc()]])।
 */
final class APhoneCarriesTwoImeisAndAUsedOneWaitsForQcTest extends TestCase
{
    use RefreshDatabase;

    /* ⓘ শেষ অঙ্ক মেলানো আসল IMEI-র চেহারা (Luhn) */
    private const A1 = '356938035643809';

    private const A2 = '356938035643817';

    private const B1 = '860123456789014';

    private const B2 = '860123456789022';

    private function phone(): Product
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        return Product::query()->create(['code' => 'PH-'.mb_substr(md5(microtime()), 0, 6), 'name_en' => 'Phone probe',
            'name_bn' => 'ফোনের নমুনা', 'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id,
            'is_active' => true, 'track_serial' => true]);
    }

    private function refused(callable $act, string $key, array $with = []): void
    {
        try {
            $act();
            $this->fail("⛔ {$key} হওয়ার কথা ছিল, হলো না।");
        } catch (ValidationException $e) {
            $this->assertContains(__('inventory::validation.'.$key, $with), $e->validator->errors()->all());
        }
    }

    public function test_both_imeis_are_on_the_books_and_either_one_finds_the_phone(): void
    {
        $product = $this->phone();
        $svc = app(SerialNumberService::class);

        [$piece] = $svc->receive($product, [['no' => self::A1, 'no2' => self::A2]], ['kind' => 'imei']);

        $this->assertSame([SerialIdentifier::IMEI1 => self::A1, SerialIdentifier::IMEI2 => self::A2],
            $piece->identifiers()->orderBy('kind')->pluck('value', 'kind')->all(), '⛔ দুইটা IMEI খাতায় নেই।');
        $this->assertSame($piece->id, SerialNumber::query()->numbered(self::A2)->value('id'), '⛔ IMEI-২ দিয়ে ফোন মিলল না।');

        // ⭐ বাক্সে IMEI-২ স্ক্যান করেও বেচা যায় — একই পিস বেরোয়
        $out = $svc->issue([self::A2], ['sold_to' => 'Rahim']);
        $this->assertSame($piece->id, $out[0]->id);
        $this->assertSame(SerialNumber::SOLD, $piece->fresh()->status);
    }

    public function test_one_phones_second_imei_cannot_come_in_as_another_phones_first(): void
    {
        $product = $this->phone();
        $svc = app(SerialNumberService::class);
        $svc->receive($product, [['no' => self::A1, 'no2' => self::A2]], ['kind' => 'imei']);

        // ⛔ ধরন আলাদা, নম্বর এক — ধরা পড়ে
        $this->refused(fn () => $svc->receive($product, [['no' => self::A2, 'no2' => self::B2]], ['kind' => 'imei']),
            'serial_taken', ['no' => self::A2]);
        $this->assertSame(0, SerialIdentifier::query()->where('value', self::B2)->count(), '⛔ বাতিল চালানের নম্বর খাতায় রয়ে গেল।');

        // ⛔ এক পিসের দুই নম্বর এক — ভুল টাইপ
        $this->refused(fn () => $svc->receive($product, [['no' => self::B1, 'no2' => self::B1]], ['kind' => 'imei']),
            'serial_twice', ['no' => self::B1]);

        // ⛔ শেষ অঙ্ক মেলে না
        $bad = substr(self::B1, 0, 14).((((int) self::B1[14]) + 1) % 10);
        $this->refused(fn () => $svc->receive($product, [['no' => $bad]], ['kind' => 'imei']), 'imei_invalid', ['no' => $bad]);

        // ⓘ ঠিক নম্বরে আসে
        $this->assertCount(1, $svc->receive($product, [['no' => self::B1, 'no2' => self::B2]], ['kind' => 'imei']));
    }

    public function test_a_piece_made_any_other_way_still_guards_its_number(): void
    {
        $product = $this->phone();

        // ⓘ সেবা ছাড়া সরাসরি তৈরি পিস (আমদানি, পুরনো পথ) — নম্বরটা তবু নম্বরের টেবিলে
        $old = SerialNumber::query()->create(['company_id' => CompanyContext::id(), 'product_id' => $product->id,
            'serial_no' => 'old-77', 'received_on' => now()->toDateString(), 'status' => SerialNumber::IN_STOCK]);
        $this->assertSame('OLD-77', $old->identifiers()->value('value'));

        $this->refused(fn () => app(SerialNumberService::class)->receive($product, [['no' => 'X-1', 'no2' => 'Old-77']]),
            'serial_taken', ['no' => 'OLD-77']);
    }

    public function test_a_used_phone_waits_for_qc_before_it_can_be_sold(): void
    {
        $product = $this->phone();
        $svc = app(SerialNumberService::class);
        UsedGrade::ensureFor();
        $b = UsedGrade::query()->where('code', 'B')->firstOrFail();
        $c = UsedGrade::query()->where('code', 'C')->firstOrFail();

        // ⛔ পুরনো যন্ত্র গ্রেড ছাড়া নয়, বন্ধ গ্রেডে নয়
        $this->refused(fn () => $svc->receive($product, [['no' => self::A1]], ['kind' => 'imei', 'item_condition' => 'used']), 'grade_needed');
        $c->update(['is_active' => false]);
        $this->refused(fn () => $svc->receive($product, [['no' => self::A1]], ['kind' => 'imei', 'item_condition' => 'used',
            'grade_id' => $c->id]), 'grade_needed');
        $c->update(['is_active' => true]);

        [$used] = $svc->receive($product, [['no' => self::A1, 'no2' => self::A2]],
            ['kind' => 'imei', 'item_condition' => 'used', 'grade_id' => $b->id]);
        $this->assertSame([SerialNumber::IN_QC, SerialNumber::USED, $b->id], [$used->status, $used->item_condition, $used->grade_id]);

        // ⛔ QC-র আগে বেচা যায় না — যে নম্বরেই স্ক্যান হোক
        $this->refused(fn () => $svc->issue([self::A2], ['sold_to' => 'X']), 'serial_waiting_qc', ['no' => self::A2]);

        // ⓘ QC-তে আটকাল → মেরামত; তখনো বেচা যায় না
        $svc->sendToRepair($used, 'ডিসপ্লেতে দাগ');
        $this->assertSame(SerialNumber::IN_REPAIR, $used->fresh()->status);
        $this->refused(fn () => $svc->issue([self::A1], ['sold_to' => 'X']), 'serial_waiting_qc', ['no' => self::A1]);
        $this->refused(fn () => $svc->sendToRepair($used->fresh()), 'serial_not_in_qc', ['no' => self::A1]);

        // ⭐ মেরামতের পরে QC পাস, গ্রেড নেমে C — এবার বেচা যায়
        // ⓘ পুরনো যন্ত্রে নিজের দাম আর দোকানের ওয়ারেন্টি এখন বাধ্যতামূলক (POS তালিকার ৬, ১১ ডিসেম্বর ২০২৬) — দাম ছাড়া মানা
        $this->refused(fn () => $svc->passQc($used->fresh(), $c->id), 'used_price_needed');
        $passed = $svc->passQc($used->fresh(), $c->id, 'ডিসপ্লে বদলানো', '18500', 15);
        $this->assertSame([SerialNumber::IN_STOCK, $c->id], [$passed->status, $passed->grade_id]);
        $this->assertNotNull($passed->qc_passed_at);
        $this->assertSame(auth()->id(), $passed->qc_passed_by, '⛔ কে QC পাস করালেন, পিসে নেই।');
        foreach (['serial_to_repair', 'serial_qc_passed'] as $action) {
            $this->assertSame(1, AuditTrail::query()->where('action', $action)->where('auditable_id', $used->id)->count(),
                "⛔ {$action} অডিটে নেই।");
        }
        $this->refused(fn () => $svc->passQc($passed), 'serial_not_in_qc', ['no' => self::A1]);

        $this->assertSame(SerialNumber::SOLD, $svc->issue([self::A1], ['sold_to' => 'Karim'])[0]->status);
    }

    public function test_every_company_starts_with_four_grades_and_keeps_its_own(): void
    {
        $this->phone();
        UsedGrade::ensureFor();

        $this->assertSame(['A', 'B', 'C', 'D'], UsedGrade::query()->orderBy('sort')->pluck('code')->all());

        // ⓘ আরেকটা কোম্পানি — খালি; ensureFor() চারটা বসায়, দ্বিতীয়বার কিছু করে না
        $fresh = Company::query()->where('id', '!=', CompanyContext::id())->firstOrFail();
        $this->assertSame(0, UsedGrade::query()->withoutGlobalScopes()->where('company_id', $fresh->id)->count());
        UsedGrade::ensureFor($fresh->id);
        UsedGrade::ensureFor($fresh->id);
        $this->assertSame(4, UsedGrade::query()->withoutGlobalScopes()->where('company_id', $fresh->id)->count());

        // ⛔ অন্য কোম্পানির গ্রেড এই কোম্পানির পিসে বসে না
        $foreign = UsedGrade::query()->withoutGlobalScopes()->where('company_id', $fresh->id)->where('code', 'A')->firstOrFail();
        $product = Product::query()->where('track_serial', true)->firstOrFail();
        $this->refused(fn () => app(SerialNumberService::class)->receive($product, [['no' => self::B1]],
            ['kind' => 'imei', 'item_condition' => 'used', 'grade_id' => $foreign->id]), 'grade_needed');
    }
}
