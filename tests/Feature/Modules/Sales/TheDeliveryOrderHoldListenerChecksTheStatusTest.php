<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Events\DeliveryOrderSupervisorApproved;
use App\Modules\Sales\Listeners\HoldAndCheckTheDeliveryOrder;
use App\Modules\Sales\Models\DeliveryOrder;
use App\Modules\Sales\Models\DeliveryOrderStockHold;
use App\Modules\Sales\Services\DeliveryOrderService;
use App\Modules\Sales\Support\DeliveryOrderStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * ⭐ সুপারভাইজারের অনুমোদনের শ্রোতা DO-র অবস্থা দেখে ([[HoldAndCheckTheDeliveryOrder]]; CO, ২০ ডিসেম্বর ২০২৬ — abos-64-এর ডেমোতে ধরা)।
 *
 * ⛔ সংকেত আসে লেনদেন পাকা হওয়ার পরে (afterCommit)। মাঝখানে DO বিল বা বাতিল হয়ে গেলে শ্রোতা আগে তবু মাল আবার আটকাত — বিল হওয়া
 * বা বাতিল DO-র নামে মজুদ ধরা থাকত। ⭐ এখন লক নিয়ে আবার পড়ে, আর কেবল "সুপারভাইজার অনুমোদিত"-তে কাজ করে।
 */
final class TheDeliveryOrderHoldListenerChecksTheStatusTest extends TestCase
{
    use RefreshDatabase;

    private Customer $dealer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->dealer = Customer::query()->firstOrFail();
        $this->product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $this->product->forceFill(['sale_price' => '40'])->save();
    }

    public function test_the_ordinary_path_still_holds_the_goods_and_moves_on_to_accounts(): void
    {
        $order = app(DeliveryOrderService::class)->submit($this->draft(), $this->dealer);

        $this->assertGreaterThan(0, $this->holds($order), '⛔ সাধারণ পথে অনুমোদনের পরে মাল আটকানো হলো না।');
        $this->assertContains(DeliveryOrder::acrossBranches()->findOrFail($order->id)->status,
            [DeliveryOrderStatus::ACCOUNTS_APPROVED, DeliveryOrderStatus::ACCOUNTS_HELD], '⛔ হিসাবের যাচাই চলেনি।');
    }

    public function test_a_do_that_moved_on_before_the_commit_is_not_held_again(): void
    {
        foreach ([DeliveryOrderStatus::INVOICED, DeliveryOrderStatus::CANCELLED, DeliveryOrderStatus::REJECTED] as $moved) {
            // ⓘ শ্রোতা এখন চলে না — অনুমোদন পাকা, সংকেত ধরে রাখা; তারপর DO এগিয়ে যায়, তারপর সংকেত পৌঁছায়
            Event::fake([DeliveryOrderSupervisorApproved::class]);
            $order = app(DeliveryOrderService::class)->submit($this->draft(), $this->dealer);
            $this->assertSame(DeliveryOrderStatus::SUPERVISOR_APPROVED, $order->status, 'দৃশ্যটাই বানানো যায়নি।');

            $order->forceFill(['status' => $moved])->save();

            app(HoldAndCheckTheDeliveryOrder::class)->handle(DeliveryOrderSupervisorApproved::from($order));

            $this->assertSame(0, $this->holds($order), "⛔ {$moved} হওয়া DO-র নামে দেরিতে আসা সংকেতে আবার মাল আটকানো হলো।");
            $this->assertSame($moved, DeliveryOrder::acrossBranches()->findOrFail($order->id)->status, "⛔ {$moved} DO-র অবস্থা শ্রোতা বদলে দিল।");
        }
    }

    public function test_a_late_signal_for_an_approved_do_still_does_its_work(): void
    {
        Event::fake([DeliveryOrderSupervisorApproved::class]);
        $order = app(DeliveryOrderService::class)->submit($this->draft(), $this->dealer);

        app(HoldAndCheckTheDeliveryOrder::class)->handle(DeliveryOrderSupervisorApproved::from($order));

        $this->assertGreaterThan(0, $this->holds($order), '⛔ পাহারা ঠিক অবস্থাতেও শ্রোতাকে থামিয়ে দিল।');
    }

    private function draft(): DeliveryOrder
    {
        return app(DeliveryOrderService::class)->create([], [['product_id' => $this->product->id, 'qty' => '10']], $this->dealer);
    }

    private function holds(DeliveryOrder $order): int
    {
        return DeliveryOrderStockHold::query()->withoutGlobalScopes()->where('delivery_order_id', $order->id)->count();
    }
}
