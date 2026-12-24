<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Sales\Models\Doctor;
use App\Modules\Sales\Models\InvoiceExtra;
use App\Modules\Sales\Models\InvoiceRx;
use App\Modules\Sales\Models\RefillReminder;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কাউন্টার-পরিকল্পনা ১–৮ (মালিকের ok, ১৮ ডিসেম্বর ২০২৬; [[PosController::keepExtra()]], [[PosController::keepRefill()]], [[PosController::keepRx()]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - বিলের উৎস বা বাকির তারিখ না রাখলে, বা "দোকানে" আর তারিখ-ছাড়া বিলেও সারি বানালে — উৎসের পরীক্ষা লাল।
 * - প্রতিটা ওষুধে আলাদা সারি না হলে, সারির ক্রম ভুল পণ্যে বসালে, বা পুরো বিলের দিনটা হারালে — refill-এর পরীক্ষা লাল।
 * - তালিকার ডাক্তারের id না রাখলে, নাম না এলে "নাম, পদবি" না বসালে, বা অন্য কোম্পানির/বন্ধ ডাক্তারের id নিলে — ডাক্তারের পরীক্ষা লাল।
 */
final class TheCounterPlanKeepsSourceRefillAndDoctorTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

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
    }

    private function pharmacyOn(): void
    {
        $kind = BusinessKind::query()->where('key', CounterFeatures::PHARMACY_KIND)->first()
            ?? BusinessKind::query()->create(['key' => CounterFeatures::PHARMACY_KIND, 'name_bn' => 'ফার্মেসি', 'name_en' => 'Pharmacy', 'sort' => 99, 'is_active' => true]);
        $kind->forceFill(['is_active' => true])->save();
        KindSetting::query()->create(['company_id' => $this->company->id, 'business_kind_id' => $kind->id, 'enabled' => true]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  list<int>|null  $products
     */
    private function sell(string $key, array $extra, ?array $products = null): SalesInvoice
    {
        $products ??= [Product::query()->orderBy('id')->firstOrFail()->id];

        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => array_map(fn (int $id) => ['product_id' => $id, 'qty' => '1', 'rate' => '100'], $products),
        ] + $extra)->assertSessionHasNoErrors()->assertRedirect();

        return SalesInvoice::query()->latest('id')->firstOrFail();
    }

    public function test_the_bill_source_and_the_credit_due_date_are_kept_and_a_plain_shop_bill_makes_no_row(): void
    {
        $due = today()->addDays(10)->toDateString();
        $bill = $this->sell('cp-src-1', ['extra' => ['source' => 'phone', 'credit_due_on' => $due]]);

        $row = InvoiceExtra::query()->where('invoice_id', $bill->id)->firstOrFail();
        $this->assertSame('phone', $row->source);
        // ⛔ বিল পুরো শোধ — বাকি নেই, তাই শোধের তারিখও নেই (abos-64 রিভিউ: তারিখ কেবল সত্যিকারের বাকিতে, [[PosController::keepExtra()]])
        $this->assertNull($row->credit_due_on, 'পুরো শোধের বিলে শোধের তারিখ বসে না।');

        $plain = $this->sell('cp-src-2', ['extra' => ['source' => 'walkin', 'credit_due_on' => '']]);
        // ⓘ ২১ ডিসেম্বর থেকে ফেরত দেওয়া টাকার জন্য একই সারি আসে ([[PosController::keepTender()]], জমা/ফেরত বিলে) — এখানে ১,০০,০০০ দিয়ে
        //   ১০০-র বিল, তাই সারি থাকে; দাবিটা তাই উৎস/তারিখের: দোকানে, তারিখ ছাড়া বিলে উৎস বা বাকির কিছু বসে না।
        $plainRow = InvoiceExtra::query()->where('invoice_id', $plain->id)->first();
        $this->assertSame(['walkin', null, null], [$plainRow?->source ?? 'walkin', $plainRow?->credit_due_on, $plainRow?->sale_kind],
            'দোকানে, তারিখ ছাড়া — উৎস বা বাকির সারি নয়।');
        $this->assertNotNull($plainRow?->change_given, 'ফেরতের টাকা বিলে থাকে — সারিটা সেটারই।');

        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'paid' => '100', 'idempotency_key' => 'cp-src-3',
            'lines' => [['product_id' => Product::query()->orderBy('id')->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'extra' => ['source' => 'pigeon'],
        ])->assertSessionHasErrors('extra.source');
    }

    public function test_each_medicine_gets_its_own_refill_row_and_the_whole_bill_day_stays(): void
    {
        $this->pharmacyOn();
        [$napa, $seclo] = Product::query()->orderBy('id')->limit(2)->pluck('id')->all();

        $bill = $this->sell('cp-rf-1', ['refill' => ['lines' => ['0' => '7', '1' => '30'], 'days' => '15', 'phone' => '01711-000000']], [$napa, $seclo]);

        $rows = RefillReminder::query()->where('invoice_id', $bill->id)->get();
        $this->assertCount(3, $rows, 'দুই ওষুধে দুই সারি, আর পুরো বিলের দিনে একটা (পণ্য ছাড়া) — একই বিলে কয়েকটা সারি চলে।');
        $byProduct = $rows->keyBy(fn (RefillReminder $r) => (int) $r->product_id);
        $this->assertSame(now()->addDays(7)->toDateString(), $byProduct[$napa]->due_on->toDateString());
        $this->assertSame(now()->addDays(30)->toDateString(), $byProduct[$seclo]->due_on->toDateString());
        $this->assertSame(now()->addDays(15)->toDateString(), $byProduct[0]->due_on->toDateString());
        $this->assertTrue($rows->every(fn (RefillReminder $r) => $r->phone === '01711000000' && $r->status === RefillReminder::WAITING));

        // ⓘ ফাঁকা দিনের ওষুধে সারি নেই
        $bill = $this->sell('cp-rf-2', ['refill' => ['lines' => ['0' => '', '1' => '10'], 'phone' => '01711-000000']], [$napa, $seclo]);
        $this->assertSame([(int) $seclo], RefillReminder::query()->where('invoice_id', $bill->id)->pluck('product_id')->map(fn ($v) => (int) $v)->all());
    }

    /**
     * ⛔ একই চাবিতে দ্বিতীয়বার (দুবার Enter, অফলাইন সারি) — বিল একটাই, রসিদ ফেরে, আর প্রেসক্রিপশন/রিফিল দুবার বসে না
     *   (শেষ অডিট, ২৪ ডিসেম্বর ২০২৬; [[PosController::checkout()]] `replayed`)। ⓘ আগে দ্বিতীয় উত্তরটা ৫০০ — প্রেসক্রিপশনের সারি প্রতি বিলে একটাই।
     */
    public function test_the_same_bill_sent_twice_comes_back_as_its_receipt_and_writes_nothing_twice(): void
    {
        $this->pharmacyOn();
        $extra = ['rx' => ['doctor' => 'Dr. Twice', 'patient' => 'Rahim'], 'refill' => ['days' => '15', 'phone' => '01711-000000']];

        $bill = $this->sell('cp-twice-1', $extra);
        $again = $this->sell('cp-twice-1', $extra);

        $this->assertSame($bill->id, $again->id, 'একই চাবিতে দ্বিতীয় বিল নয়।');
        $this->assertSame(1, InvoiceRx::query()->where('invoice_id', $bill->id)->count(), 'প্রেসক্রিপশন একবারই।');
        $this->assertSame(1, RefillReminder::query()->where('invoice_id', $bill->id)->count(), 'রিফিলের সারি একবারই।');
    }

    public function test_the_doctor_from_the_list_is_kept_by_id_and_another_companys_doctor_is_not(): void
    {
        $doc = Doctor::query()->create(['company_id' => $this->company->id, 'name' => 'Dr. Ayesha', 'designation' => 'MBBS, FCPS', 'is_active' => true]);

        // ⓘ নাম না এলে তালিকার "নাম, পদবি"
        $bill = $this->sell('cp-dr-1', ['rx' => ['doctor_id' => (string) $doc->id, 'patient' => 'Salma']]);
        $rx = InvoiceRx::query()->where('invoice_id', $bill->id)->firstOrFail();
        $this->assertSame($doc->id, (int) $rx->doctor_id);
        $this->assertSame('Dr. Ayesha, MBBS, FCPS', $rx->getAttribute('doctor'));

        // ⛔ অন্য কোম্পানির ডাক্তারের id — নাম থাকে, id নয়
        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        $theirs = CompanyContext::forCompany($other->id, fn () => Doctor::query()->create(['company_id' => $other->id, 'name' => 'Dr. Elsewhere', 'is_active' => true]));
        $bill = $this->sell('cp-dr-2', ['rx' => ['doctor' => 'Dr. Typed', 'doctor_id' => (string) $theirs->id]]);
        $rx = InvoiceRx::query()->where('invoice_id', $bill->id)->firstOrFail();
        $this->assertNull($rx->doctor_id);
        $this->assertSame('Dr. Typed', $rx->getAttribute('doctor'));

        // ⛔ বন্ধ ডাক্তারও নয়
        $doc->forceFill(['is_active' => false])->save();
        $bill = $this->sell('cp-dr-3', ['rx' => ['doctor' => 'Dr. Ayesha', 'doctor_id' => (string) $doc->id]]);
        $this->assertNull(InvoiceRx::query()->where('invoice_id', $bill->id)->value('doctor_id'));
    }
}
