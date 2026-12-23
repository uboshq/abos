<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Approval\Services\ApprovalFlowService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ উৎপাদন আদেশ ছাড়ার অনুমোদন — প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬ ([[ProductionOrders::release()]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - ছক না থাকলেও সই চাইলে (বন্ধ মানে বন্ধ) — এক চাপের দাবি লাল।
 * - ছক চালু অথচ সই ছাড়াই ছাড়া হলে, বা অপেক্ষার সময় দ্বিতীয় অনুরোধ বসলে — সইয়ের দাবি লাল।
 * - সইয়ের পরে আদর্শ খরচ না আটকালে, বা সইদাতা কাঁচামালের সারি না দেখলে — সইয়ের দাবি লাল।
 * - "না"-র পরে আবার চাওয়া না গেলে, বা বাতিল আদেশের সই ঝুলে থাকলে — ফেরানোর দাবি লাল।
 */
final class AnOrderGoesToTheFloorOnlyWhenItsReleaseIsSignedTest extends TestCase
{
    use RefreshDatabase;

    private int $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
    }

    private function order(string $code): ProductionOrder
    {
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        $in = Product::query()->create(['code' => $code.'-IN', 'name_en' => $code.'-IN', 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false, 'purchase_price' => '10']);
        $out = Product::query()->create(['code' => $code.'-OUT', 'name_en' => $code.'-OUT', 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]);
        $bom = Bom::query()->create(['product_id' => $out->id, 'code' => $code, 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $in->id, 'kind' => BomLine::INPUT, 'qty' => '2', 'scrap_percent' => '0']);

        return app(ProductionOrders::class)->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse, 'planned_qty' => '3']);
    }

    private function flowOn(): void
    {
        app(ApprovalFlowService::class)->create(['module' => 'production', 'action' => ProductionOrders::RELEASE_ACTION, 'is_active' => true],
            [['level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => User::query()->where('email', 'accounts@abos.test')->value('id'), 'requires_all' => false]]);
        $this->app->forgetInstance(ApprovalEngine::class);
        $this->app->forgetInstance(ProductionOrders::class);
    }

    private function approvalOf(ProductionOrder $order): Approval
    {
        return Approval::query()->where('approvable_type', ProductionOrder::class)->where('approvable_id', $order->id)->latest('id')->firstOrFail();
    }

    private function signer(): User
    {
        return User::query()->where('email', 'accounts@abos.test')->firstOrFail();
    }

    public function test_with_no_signing_flow_one_press_releases_and_freezes_the_standard(): void
    {
        $order = $this->order('REL-A');
        $this->post(route('production.order.release', $order))->assertRedirect(route('production.order.show', $order));

        $order->refresh();
        $this->assertSame(ProductionOrder::RELEASED, $order->status, '⛔ ছক নেই, তবু সই চাইল — বন্ধ মানে বন্ধ');
        $this->assertNotNull($order->standard);
        $this->assertSame(0, Approval::query()->where('approvable_type', ProductionOrder::class)->count());
    }

    public function test_with_a_signing_flow_the_order_waits_and_goes_to_the_floor_only_when_signed(): void
    {
        $this->flowOn();
        $order = $this->order('REL-B');
        $this->post(route('production.order.release', $order))->assertRedirect()->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(ProductionOrder::PLANNED, $order->status, '⛔ ছক চালু, তবু সই ছাড়াই মেঝেতে গেল');
        $this->assertNull($order->standard);
        $this->get(route('production.order.show', $order))->assertOk()->assertSee('data-release-waiting', false);

        // ⛔ অপেক্ষার সময় দ্বিতীয় অনুরোধ নয়
        try {
            app(ProductionOrders::class)->release($order);
            $this->fail('⛔ অপেক্ষার সময় আবার ছাড়া চাওয়া গেল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->assertSame(1, Approval::query()->where('approvable_type', ProductionOrder::class)->count());

        $approval = $this->approvalOf($order);
        $this->assertSame(0, bccomp('60', (string) $approval->amount, 2), '⛔ সইয়ের অঙ্ক আদর্শ খরচ নয় (৩ × ২ × ১০)');
        $sheet = $order->signingSheet();
        $this->assertCount(1, $sheet['rows'], '⛔ সইদাতা কাঁচামাল না দেখে সই দিতেন');

        app(ApprovalEngine::class)->approve($approval, $this->signer());

        $order->refresh();
        $this->assertSame(ProductionOrder::RELEASED, $order->status, '⛔ সই পড়ল, তবু আদেশ ছাড়া হলো না');
        $this->assertNotNull($order->standard, '⛔ ছাড়ার সময় আদর্শ খরচ আটকানো হলো না');
        $this->assertNotNull($order->released_at);
    }

    public function test_a_sent_back_release_stays_planned_and_can_be_asked_again(): void
    {
        $this->flowOn();
        $order = $this->order('REL-C');
        $orders = app(ProductionOrders::class);
        $orders->release($order);
        app(ApprovalEngine::class)->reject($this->approvalOf($order), $this->signer(), 'Not this week');

        $this->assertSame(ProductionOrder::PLANNED, $order->fresh()->status);
        $this->assertFalse($orders->releaseWaiting($order->fresh()));

        $orders->release($order->fresh());
        $this->assertSame(Approval::PENDING, $this->approvalOf($order)->status, '⛔ "না"-র পরে আবার চাওয়া গেল না');
        $this->assertSame(2, Approval::query()->where('approvable_type', ProductionOrder::class)->count());
    }

    public function test_cancelling_a_waiting_order_withdraws_its_release_request(): void
    {
        $this->flowOn();
        $order = $this->order('REL-D');
        app(ProductionOrders::class)->release($order);
        $this->post(route('production.order.cancel', $order))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(ProductionOrder::CANCELLED, $order->fresh()->status);
        $this->assertSame(Approval::CANCELLED, $this->approvalOf($order)->status, '⛔ বাতিল আদেশের সই ঝুলে রইল');
    }
}
