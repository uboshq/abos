<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\PartyMessage;
use App\Models\SmsGatewayPhone;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Sales\Models\RefillReminder;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\CounterFeatures;
use App\Modules\Sales\Services\SalesReturnService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ আবার কেনার SMS — বিল আর নেই (মোছা), বাতিল, অচূড়ান্ত, বা পাকা ফেরত আছে: SKIPPED, কোনো PartyMessage নয়
 *   (CO ce36ec4eb, Apollo রিভিউয়ের ঘ)। ⓘ নিয়ন্ত্রণ: ঠিকঠাক বিল আর কেবল খসড়া ফেরতের বিল — SMS যায়।
 * ⓘ SMS-এর পথ খোলা রাখতে অফিসের ফোন বসানো ([[PartyMessageDispatcher::smsOn()]]) — নাহলে সবই SKIPPED হত আর টেস্ট কিছুই প্রমাণ করত না।
 */
final class ARefillReminderSleepsWhenTheBillIsGoneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        $settings = app(SettingsService::class);
        $settings->set('sales.screen_pos', true);
        $settings->set(CounterFeatures::key('refill'), true);

        $kind = BusinessKind::query()->where('key', CounterFeatures::PHARMACY_KIND)->first()
            ?? BusinessKind::query()->create(['key' => CounterFeatures::PHARMACY_KIND, 'name_bn' => 'ফার্মেসি', 'name_en' => 'Pharmacy', 'sort' => 99, 'is_active' => true]);
        $kind->forceFill(['is_active' => true])->save();
        KindSetting::query()->create(['company_id' => $this->company->id, 'business_kind_id' => $kind->id, 'enabled' => true]);

        SmsGatewayPhone::query()->create([
            'company_id' => $this->company->id, 'name' => 'অফিসের ফোন', 'token_hash' => hash('sha256', 'refill-sleeps-test'),
            'daily_limit' => 500, 'is_active' => true,
        ]);

        $walkIn = (int) $settings->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($walkIn)->orderBy('id')->firstOrFail();
        $this->buyer->forceFill(['credit_limit' => 1000000])->save();
    }

    private function sell(string $key): SalesInvoice
    {
        $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'customer_id' => $this->buyer->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
            'refill' => ['days' => '7', 'phone' => '01711-000000'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertTrue(RefillReminder::query()->where('invoice_id', $invoice->id)->exists(), 'ⓘ সাজানো ভুল: মনে করানো বসেনি।');

        return $invoice;
    }

    private function returnOf(SalesInvoice $invoice): SalesReturn
    {
        return app(SalesReturnService::class)->create(
            ['customer_id' => $invoice->customer_id, 'warehouse_id' => $invoice->warehouse_id, 'sales_invoice_id' => $invoice->id,
                'trx_date' => now()->toDateString(),
                'reason_code_id' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->where('code', 'DAMAGE')->firstOrFail()->id],
            [['product_id' => $invoice->lines()->firstOrFail()->product_id, 'sales_invoice_line_id' => $invoice->lines()->firstOrFail()->id,
                'qty' => '1', 'rate' => (string) $invoice->lines()->firstOrFail()->rate]],
        );
    }

    private function statusOf(SalesInvoice $invoice): string
    {
        return (string) RefillReminder::query()->where('invoice_id', $invoice->id)->value('status');
    }

    private function messagesFor(SalesInvoice $invoice): int
    {
        return PartyMessage::query()->where('document_type', 'sales_invoice')->where('document_id', $invoice->id)->count();
    }

    public function test_a_gone_cancelled_unposted_or_returned_bill_is_skipped_without_a_message(): void
    {
        $healthy = $this->sell('rs-1');
        $draftReturn = $this->sell('rs-2');
        $deleted = $this->sell('rs-3');
        $cancelled = $this->sell('rs-4');
        $unposted = $this->sell('rs-5');
        $returned = $this->sell('rs-6');

        $this->returnOf($draftReturn); // ⓘ কেবল খসড়া ফেরত — মনে করানো চলে
        SalesReturn::query()->whereKey($this->returnOf($returned)->id)->update(['status' => DocumentStatus::CONFIRMED]);
        SalesInvoice::query()->whereKey($deleted->id)->update(['deleted_at' => now()]);
        SalesInvoice::query()->whereKey($cancelled->id)->update(['cancelled_at' => now()]);
        SalesInvoice::query()->whereKey($unposted->id)->update(['status' => DocumentStatus::DRAFT]);

        $this->travel(8)->days();
        $this->artisan('abos:refill-reminders')->assertSuccessful();

        foreach (['মোছা' => $deleted, 'বাতিল' => $cancelled, 'অচূড়ান্ত' => $unposted, 'পাকা ফেরত' => $returned] as $why => $invoice) {
            $this->assertSame(RefillReminder::SKIPPED, $this->statusOf($invoice), "⛔ {$why} বিলের মনে করানো চলল।");
            $this->assertSame(0, $this->messagesFor($invoice), "⛔ {$why} বিলের জন্য SMS বানানো হল।");
        }

        foreach (['ঠিকঠাক' => $healthy, 'খসড়া ফেরত' => $draftReturn] as $why => $invoice) {
            $this->assertSame(RefillReminder::SENT, $this->statusOf($invoice), "⛔ {$why} বিলের মনে করানো গেল না।");
            $this->assertSame(1, $this->messagesFor($invoice), "⛔ {$why} বিলের SMS বানানো হল না।");
        }
    }
}
