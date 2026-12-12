<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Support\CompanyContext;
use App\Core\Support\CounterMode;
use App\Core\Support\Money;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\Imei;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ রিটেইল ক্রয় কাউন্টার — মালিকের ok করা নমুনার পর্দা ২ (১২ ডিসেম্বর ২০২৬) আর কোঅর্ডিনেটরের দামের চার শর্ত।
 *
 * ⓘ (ক) সারাংশ আর বিলের কাগজে "আগের → নতুন"; (খ) নতুন বিক্রয় দাম পণ্যে বসে কেবল বিল নিশ্চিত হওয়ার মুহূর্তে, একই লেনদেনে — অনুমোদনে
 * আটকালে নয়; (গ) অডিটে `price_changed` আগের আর নতুন দাম; (ঘ) তিন দরজাই একই [[SalesPriceSetter]]। ⛔ পর্দার নিজের নিশ্চিত-করার কোড নেই।
 */
final class ThePurchaseCounterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $phone;

    private Product $cover;

    private Warehouse $warehouse;

    private Supplier $supplier;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();
        $plain = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('qc_required', false)->orderBy('id');
        $this->phone = (clone $plain)->firstOrFail();
        $this->phone->forceFill(['track_serial' => true, 'sale_price' => '150'])->save();
        $this->cover = (clone $plain)->where('id', '>', $this->phone->id)->firstOrFail();
        $this->cover->forceFill(['track_serial' => false, 'sale_price' => '40'])->save();
    }

    public function test_the_counter_opens_behind_its_own_right_and_the_bills_right(): void
    {
        $route = Route::getRoutes()->getByName('pos.purchase');
        $this->assertNotNull($route, '⛔ কাউন্টারের ঠিকানা নেই।');
        $this->assertContains('can:pos.purchase', $route->gatherMiddleware(), '⛔ কাউন্টার নিজের অনুমতি ছাড়াই খোলে।');
        $this->assertContains('can:purchase.bill.create', $route->gatherMiddleware(), '⛔ ক্রয় বিল বানানোর অনুমতি ছাড়াই খোলে।');

        $this->get(route('pos.purchase'))
            ->assertOk()
            ->assertSee('data-pcounter', false)
            ->assertSee(route('purchase.direct.store'), false)
            ->assertSee(route('purchase.direct.overview'), false)
            ->assertSee(__('purchase::counter.tab_counter'))
            // ⓘ খসড়া এই কম্পিউটারেই — পর্দায় বলা, আর চাবিতে কোম্পানি · শাখা · মানুষ
            ->assertSee(__('purchase::counter.draft_here'))
            ->assertSee('abos.pcounter.'.CompanyContext::id().'.'.(CompanyContext::branchId() ?? 0).'.'.$this->owner->id, false);
    }

    public function test_a_scanned_number_is_checked_by_the_same_rules_before_the_paper(): void
    {
        $good = $this->imei();
        $this->postJson(route('pos.purchase.piece'), ['product_id' => $this->phone->id, 'no' => $good, 'kind' => 'imei'])
            ->assertOk()->assertJson(['ok' => true]);

        $bad = substr($good, 0, 14).(((int) $good[14] + 1) % 10);
        $this->postJson(route('pos.purchase.piece'), ['product_id' => $this->phone->id, 'no' => $bad, 'kind' => 'imei'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        // ⛔ খাতায় চালু নম্বর আবার নয়
        $this->buy([['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '100', 'sales_price' => '150', 'serials' => [$good], 'serial_kind' => 'imei']]);
        $this->postJson(route('pos.purchase.piece'), ['product_id' => $this->phone->id, 'no' => $good, 'kind' => 'imei'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        // ⛔ নম্বর না-ধরা পণ্যে নম্বর নয়
        $this->postJson(route('pos.purchase.piece'), ['product_id' => $this->cover->id, 'no' => $this->imei(), 'kind' => 'imei'])
            ->assertStatus(422);
    }

    public function test_a_new_sale_price_lands_with_the_bill_is_audited_old_to_new_and_remembered_on_the_line(): void
    {
        $bill = $this->buy([['product_id' => $this->cover->id, 'qty' => '5', 'rate' => '30', 'sales_price' => '45']]);

        $this->assertSame(0, bccomp('45', (string) $this->cover->fresh()->sale_price, 4), '⛔ নতুন বিক্রয় দাম পণ্যে বসেনি।');
        $this->assertSame(0, bccomp('40', (string) $bill->lines()->value('prior_sale_price'), 4), '⛔ বিলের সারি আগের দাম মনে রাখেনি।');

        $audit = AuditTrail::query()->where('action', 'price_changed')->where('auditable_id', $this->cover->id)->latest('id')->first();
        $this->assertNotNull($audit, '⛔ অডিটে price_changed নেই।');
        $this->assertStringContainsString('40', (string) $audit->reason);
        $this->assertStringContainsString('45', (string) $audit->reason);
        $this->assertStringContainsString((string) $bill->document_no, (string) $audit->reason, '⛔ অডিটে কোন কাগজ, তা নেই।');

        // ⓘ একই দামে আবার কিনলে "বদল" নয় — অডিটে নতুন সারি নেই, সারিতে আগের দাম নেই
        $again = $this->buy([['product_id' => $this->cover->id, 'qty' => '5', 'rate' => '30', 'sales_price' => '45']]);
        $this->assertSame(1, AuditTrail::query()->where('action', 'price_changed')->where('auditable_id', $this->cover->id)->count());
        $this->assertNull($again->lines()->value('prior_sale_price'));
    }

    public function test_a_bill_held_for_approval_leaves_the_sale_price_alone(): void
    {
        $flow = ApprovalFlow::query()->create([
            'company_id' => CompanyContext::id(), 'module' => 'purchase', 'action' => 'bill',
            'document_type' => '', 'threshold_amount' => null, 'is_active' => true,
        ]);
        ApprovalFlowStep::query()->create([
            'approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => 'user', 'approver_id' => $this->owner->id,
        ]);

        try {
            $this->buy([['product_id' => $this->cover->id, 'qty' => '5', 'rate' => '30', 'sales_price' => '60']]);
            $this->fail('ⓘ দাবির ভিত্তি: ছক বসানো, তাই অনুমোদন লাগার কথা।');
        } catch (HeldForApproval) {
            // প্রত্যাশিত
        }

        $this->assertSame(0, bccomp('40', (string) $this->cover->fresh()->sale_price, 4), '⛔ অনুমোদনের আগেই নতুন দাম পণ্যে বসে গেল।');
        $this->assertSame(0, AuditTrail::query()->where('action', 'price_changed')->where('auditable_id', $this->cover->id)->count());

        // ⓘ পর্দার "দাম বদল" ট্যাগ তখন "অনুমোদন লাগবে" বলে
        $this->get(route('pos.purchase'))->assertOk()->assertSee('needsSignature: true', false);
    }

    public function test_the_overview_shows_the_old_price_next_to_the_new(): void
    {
        $this->post(route('purchase.direct.overview'), $this->form([
            ['product_id' => $this->cover->id, 'unit_id' => $this->cover->unit_id, 'qty' => '5', 'rate' => '30', 'sales_price' => '45'],
        ]))->assertOk()->assertSee(__('purchase::overview_confirm.sales_price_change', ['old' => Money::format('40'), 'new' => Money::format('45')]));
    }

    public function test_a_bill_sent_from_the_counter_comes_back_to_the_counter(): void
    {
        $before = PurchaseBill::query()->count();

        $this->post(route('purchase.direct.store'), $this->form([
            ['product_id' => $this->cover->id, 'unit_id' => $this->cover->unit_id, 'qty' => '3', 'rate' => '30', 'sales_price' => '40'],
        ]) + [CounterMode::PARAM => '1', 'from' => 'pos'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pos.purchase'))
            ->assertSessionHas('counter_done');

        $this->assertSame($before + 1, PurchaseBill::query()->count());
    }

    // ── যন্ত্রপাতি ──────────────────────────────────────────────────────

    /** @param list<array<string, mixed>> $lines */
    private function buy(array $lines): PurchaseBill
    {
        return app(DirectPurchaseService::class)->complete([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'PC-'.(++$this->n),
            'unload_mode' => 'supplier',
        ], $lines)['bill'];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function form(array $lines): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_bill_no' => 'PCF-'.(++$this->n),
            'unload_mode' => 'supplier',
            'lines' => $lines,
        ];
    }

    private function imei(): string
    {
        $body = '35'.str_pad((string) (++$this->n * 7919 + 5000), 12, '0', STR_PAD_LEFT);

        return $body.Imei::checkDigit($body);
    }
}
