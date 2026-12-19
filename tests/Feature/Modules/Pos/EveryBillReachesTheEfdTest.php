<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Contracts\ReceiptFiscalMark;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Contracts\EfdDriver;
use App\Modules\Pos\Listeners\SendTheBillToTheEfd;
use App\Modules\Pos\Models\EfdDevice;
use App\Modules\Pos\Models\EfdSend;
use App\Modules\Pos\Services\EfdLink;
use App\Modules\Pos\Support\EfdDrivers;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ EFD / SDC সংযোগ (NBR) — মালিক, ১৭ ডিসেম্বর ২০২৬ ([[EfdLink]], [[EfdController]])।
 *
 * ⓘ যা ধরে: কাউন্টারের বিল শাখার যন্ত্রে লগ হয়, অফিসের বিল হয় না, যন্ত্র না থাকলে বা বন্ধ থাকলে লগ নেই;
 *   হাতের যন্ত্রে বিল "নম্বর বাকি", নম্বর বসালে রসিদের ছাপ আসে, দ্বিতীয়বার বসে না; যন্ত্র ফেরালে বিক্রি ভাঙে না,
 *   "ব্যর্থ" লেখা থাকে, আবার চেষ্টায় যায়, আর সীমার পরে নিজে থেকে চেষ্টা থামে; পাতা খোলে, ফর্ম চলে, অনুমতি মানে।
 */
final class EveryBillReachesTheEfdTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private EfdDevice $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->device = EfdDevice::query()->create(['company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(),
            'device_no' => 'SDC-0001', 'name' => 'Front', 'driver' => EfdDrivers::MANUAL, 'is_active' => true]);
    }

    public function test_the_listener_is_wired_to_a_confirmed_bill(): void
    {
        $module = require base_path('app/Modules/Pos/module.php');
        $this->assertContains(SendTheBillToTheEfd::class, $module['listeners'][InvoiceConfirmed::class] ?? []);
        $this->assertInstanceOf(EfdLink::class, app(ReceiptFiscalMark::class), '⛔ রসিদ EFD-র ছাপ চেনে না।');
    }

    public function test_a_counter_bill_is_logged_and_an_office_bill_is_not(): void
    {
        $counter = $this->aBill(true);
        app(SendTheBillToTheEfd::class)->handle(InvoiceConfirmed::from($counter));
        $send = EfdSend::query()->where('sales_invoice_id', $counter->id)->first();
        $this->assertNotNull($send, '⛔ কাউন্টারের বিল যন্ত্রের লগে এল না।');
        $this->assertSame($this->device->id, (int) $send->device_id);
        $this->assertSame(EfdSend::AWAITING, $send->status, 'হাতের যন্ত্রে বিল নম্বরের অপেক্ষায়।');
        $this->assertSame(1, $send->attempts);

        $office = $this->aBill(false);
        app(SendTheBillToTheEfd::class)->handle(InvoiceConfirmed::from($office));
        $this->assertFalse(EfdSend::query()->where('sales_invoice_id', $office->id)->exists(), '⛔ অফিসের চালানের বিলও যন্ত্রে গেল।');

        $this->device->update(['is_active' => false]);
        $later = $this->aBill(true);
        app(EfdLink::class)->queue($later);
        $this->assertFalse(EfdSend::query()->where('sales_invoice_id', $later->id)->exists(), '⛔ বন্ধ যন্ত্রে বিল লগ হলো।');
    }

    public function test_the_hand_number_lands_on_the_receipt_once(): void
    {
        $bill = $this->aBill(true);
        $send = app(EfdLink::class)->queue($bill);
        $this->assertNull(app(ReceiptFiscalMark::class)->forInvoice((int) $bill->id), 'নম্বরের আগে রসিদে ছাপ নেই।');

        app(EfdLink::class)->recordManual($send, ' 778899 ', null, $this->owner);
        $send->refresh();
        $this->assertSame(EfdSend::SENT, $send->status);
        $this->assertSame('778899', $send->efd_no);
        $this->assertStringContainsString('NO:778899', (string) $send->qr_payload);
        $this->assertStringContainsString('BILL:'.$bill->document_no, (string) $send->qr_payload);

        $mark = app(ReceiptFiscalMark::class)->forInvoice((int) $bill->id);
        $this->assertSame('778899', $mark['number'] ?? null, '⛔ রসিদে EFD নম্বর এল না।');
        $this->assertSame('SDC-0001', $mark['device'] ?? null);

        try {
            app(EfdLink::class)->recordManual($send, '000', null, $this->owner);
            $this->fail('⛔ পাঠানো বিলের EFD নম্বর বদলে গেল।');
        } catch (ValidationException) {
            $this->assertSame('778899', $send->fresh()->efd_no);
        }
    }

    public function test_a_failing_device_never_breaks_the_sale_and_is_retried(): void
    {
        $drivers = new EfdDrivers;
        $box = new class implements EfdDriver
        {
            public bool $down = true;

            public function key(): string
            {
                return 'fake';
            }

            public function send(\App\Modules\Pos\Models\EfdDevice $device, SalesInvoice $invoice): ?array
            {
                if ($this->down) {
                    throw new \RuntimeException('device offline');
                }

                return ['efd_no' => 'EFD-'.$invoice->id, 'qr' => 'QR-'.$invoice->id];
            }
        };
        $drivers->extend($box);
        $this->app->instance(EfdDrivers::class, $drivers);
        $this->device->update(['driver' => 'fake']);

        $bill = $this->aBill(true);
        app(SendTheBillToTheEfd::class)->handle(InvoiceConfirmed::from($bill));
        $send = EfdSend::query()->where('sales_invoice_id', $bill->id)->firstOrFail();
        $this->assertSame(EfdSend::FAILED, $send->status, '⛔ যন্ত্র ফেরালেও "ব্যর্থ" লেখা হলো না।');
        $this->assertStringContainsString('device offline', (string) $send->error);
        $this->assertSame(DocumentStatus::CONFIRMED, $bill->fresh()->status, 'বিক্রি যেমন ছিল।');

        $box->down = false;
        $this->assertSame(1, app(EfdLink::class)->retryDue());
        $send->refresh();
        $this->assertSame(EfdSend::SENT, $send->status);
        $this->assertSame('EFD-'.$bill->id, $send->efd_no);
        $this->assertSame('QR-'.$bill->id, $send->qr_payload);

        // সীমার পরে নিজে থেকে আর নয়
        $box->down = true;
        $stuck = $this->aBill(true);
        $s2 = app(EfdLink::class)->queue($stuck);
        $s2->forceFill(['attempts' => EfdSend::MAX_AUTO_ATTEMPTS])->save();
        $this->assertSame(0, app(EfdLink::class)->retryDue(), '⛔ সীমার পরেও নিজে থেকে চেষ্টা চলল।');
    }

    public function test_the_page_opens_and_only_the_keyholder_changes_it(): void
    {
        $bill = $this->aBill(true);
        $send = app(EfdLink::class)->queue($bill);

        $this->get(route('pos.efd_link'))->assertOk()->assertSee('SDC-0001')->assertSee('data-efd-record', false);
        $this->get(route('pos.efd_link', ['status' => EfdSend::AWAITING]))->assertOk()->assertSee($bill->document_no);

        $this->post(route('pos.efd_link.devices.store'), ['branch_id' => CompanyContext::branchId(), 'cash_till_id' => '',
            'device_no' => 'SDC-0002', 'name' => 'Back', 'driver' => EfdDrivers::MANUAL])->assertRedirect(route('pos.efd_link'));
        $this->assertTrue(EfdDevice::query()->where('device_no', 'SDC-0002')->where('is_active', true)->exists());
        $this->post(route('pos.efd_link.devices.store'), ['branch_id' => CompanyContext::branchId(), 'device_no' => 'SDC-0002', 'driver' => EfdDrivers::MANUAL])
            ->assertSessionHasErrors('device_no');

        $this->post(route('pos.efd_link.toggle', $this->device->id))->assertRedirect(route('pos.efd_link'));
        $this->assertFalse($this->device->fresh()->is_active);

        $this->post(route('pos.efd_link.record', $send->id), ['efd_no' => '4455'])->assertRedirect();
        $this->assertSame('4455', $send->fresh()->efd_no);

        $viewer = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($viewer): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'efd-test-'.\Illuminate\Support\Str::random(5), 'guard_name' => 'web']);
            $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('pos.view', 'web'));
            $viewer->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($viewer->fresh())->get(route('pos.efd_link'))->assertOk()->assertDontSee('data-efd-add', false);
        $this->actingAs($viewer->fresh())->post(route('pos.efd_link.toggle', $this->device->id))->assertForbidden();
    }

    /**
     * ⓘ পাতার "আবার পাঠান" (pos.efd_link.retry) — টেস্ট-ফাঁক খোঁজায় (২০ ডিসেম্বর ২০২৬) দরজাটার কোনো টেস্ট ছিল না।
     *   ব্যর্থ পাঠানো পাতা থেকে আবার যায়; পাঠানো হয়ে গেলে আবার চাপলেও কিছু বদলায় না (দুটো EFD নম্বর নয়);
     *   কেবল দেখার চাবিতে আবার পাঠানো বা হাতের নম্বর বসানো ফেরে।
     */
    public function test_the_page_retries_a_failed_send_once_and_only_for_the_keyholder(): void
    {
        $drivers = new EfdDrivers;
        $box = new class implements EfdDriver
        {
            public bool $down = true;

            public int $calls = 0;

            public function key(): string
            {
                return 'fake';
            }

            public function send(\App\Modules\Pos\Models\EfdDevice $device, SalesInvoice $invoice): ?array
            {
                $this->calls++;
                if ($this->down) {
                    throw new \RuntimeException('device offline');
                }

                return ['efd_no' => 'EFD-'.$invoice->id.'-'.$this->calls];
            }
        };
        $drivers->extend($box);
        $this->app->instance(EfdDrivers::class, $drivers);
        $this->device->update(['driver' => 'fake']);

        $send = app(EfdLink::class)->queue($this->aBill(true));
        $this->assertSame(EfdSend::FAILED, $send->status);

        $box->down = false;
        $this->post(route('pos.efd_link.retry', $send->id))->assertRedirect();
        $sent = $send->fresh();
        $this->assertSame(EfdSend::SENT, $sent->status, '⛔ পাতার "আবার পাঠান" বিল যন্ত্রে পাঠাল না।');
        $this->assertSame(2, (int) $sent->attempts);

        $this->post(route('pos.efd_link.retry', $send->id))->assertRedirect();
        $this->assertSame($sent->efd_no, $send->fresh()->efd_no, '⛔ পাঠানো বিল আবার গেল — একই বিলের দুটো EFD নম্বর।');
        $this->assertSame(2, $box->calls, '⛔ পাঠানো বিলেও যন্ত্রকে আবার ডাকা হলো।');

        $viewer = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($viewer): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'efd-retry-'.\Illuminate\Support\Str::random(5), 'guard_name' => 'web']);
            $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('pos.view', 'web'));
            $viewer->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $box->down = true;
        $failed = app(EfdLink::class)->queue($this->aBill(true));
        $this->assertSame(EfdSend::FAILED, $failed->status);
        $this->actingAs($viewer->fresh())->post(route('pos.efd_link.retry', $failed->id))->assertForbidden();
        $this->actingAs($viewer->fresh())->post(route('pos.efd_link.record', $failed->id), ['efd_no' => '9999'])->assertForbidden();
        $this->assertNull($failed->fresh()->efd_no, '⛔ দেখার চাবিতে হাতের EFD নম্বর বসল।');
    }

    private function aBill(bool $fromTheCounter): SalesInvoice
    {
        return SalesInvoice::query()->create(['document_no' => 'EF-'.uniqid(), 'customer_id' => Customer::query()->value('id'),
            'branch_id' => CompanyContext::branchId(), 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '1150', 'discount' => '0', 'tax' => '150', 'total' => '1150', 'status' => DocumentStatus::CONFIRMED,
            'created_by' => $this->owner->id, 'idempotency_key' => $fromTheCounter ? (string) \Illuminate\Support\Str::uuid() : null]);
    }
}
