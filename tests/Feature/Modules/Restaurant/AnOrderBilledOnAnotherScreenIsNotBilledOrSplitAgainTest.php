<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⛔ এক অর্ডার, দুই পর্দা (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬; [[RestaurantOrders::bill()]], [[RestaurantOrders::splitOff()]])।
 *
 * ⓘ কাউন্টারে আর অর্ডারের পাতায় একই অর্ডার খোলা থাকে। খোলা-যাচাইটা আগে তালার বাইরে, পুরনো ছবির উপর হত —
 *   তাই অন্য পর্দায় বিল হয়ে গেলেও এই পর্দার হাতের অর্ডারটা "খোলা" দেখাত: আবার বিলে তুললে দ্বিতীয় বিল, ভাগ করলে বিলের পদ
 *   নতুন অর্ডারে সরে আবার বিলের পথে। ⓘ দুই যন্ত্রের একসাথে চাপা টেস্টে বানানো যায় না; পুরনো ছবিটা হাতে রেখে সেটাই ধরা হয়।
 */
final class AnOrderBilledOnAnotherScreenIsNotBilledOrSplitAgainTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('restaurant.enabled', true);
    }

    /** @return array{0: RestOrder, 1: list<int>} */
    private function seatedWithTwoDishes(string $code): array
    {
        $table = DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(),
            'code' => $code, 'area' => 'Hall', 'seats' => 4, 'shape' => 'square', 'is_active' => true]);
        [$tea, $rice] = Product::query()->orderBy('id')->take(2)->get()->all();
        $this->post(route('restaurant.order.store'), ['kind' => 'dine_in', 'table_id' => $table->id, 'covers' => 2]);
        $order = RestOrder::query()->where('table_id', $table->id)->latest('id')->firstOrFail();
        $this->post(route('restaurant.order.line.add', $order->id), ['product' => $tea->code, 'qty' => 1]);
        $this->post(route('restaurant.order.line.add', $order->id), ['product' => $rice->code, 'qty' => 1]);

        return [$order->fresh(), $order->lines()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all()];
    }

    public function test_a_second_screen_holding_the_open_order_cannot_bill_it_again(): void
    {
        [$order] = $this->seatedWithTwoDishes('R1');
        $stale = RestOrder::query()->findOrFail($order->id);
        $this->assertSame(RestOrder::OPEN, $stale->status);

        app(RestaurantOrders::class)->bill(RestOrder::query()->findOrFail($order->id), $this->owner);
        $this->assertSame(RestOrder::BILLED, $order->fresh()->status);
        $bills = SalesInvoice::query()->count();

        // ⓘ পুরনো ছবিতে অর্ডার এখনো "খোলা" — তবু দ্বিতীয় বিল নয়
        $this->assertSame(RestOrder::OPEN, $stale->status);
        try {
            app(RestaurantOrders::class)->bill($stale, $this->owner);
            $this->fail('⛔ অন্য পর্দায় বিল হওয়া অর্ডার আবার বিলে উঠল');
        } catch (ValidationException) {
        }
        $this->assertSame($bills, SalesInvoice::query()->count(), '⛔ একই অর্ডারের দ্বিতীয় বিল');
    }

    public function test_a_second_screen_cannot_split_dishes_off_an_order_already_billed(): void
    {
        [$order, $lineIds] = $this->seatedWithTwoDishes('R2');
        $stale = RestOrder::query()->findOrFail($order->id);

        app(RestaurantOrders::class)->bill(RestOrder::query()->findOrFail($order->id), $this->owner);

        try {
            app(RestaurantOrders::class)->splitOff($stale, [$lineIds[1]], $this->owner);
            $this->fail('⛔ বিল হয়ে যাওয়া অর্ডারের পদ ভাগ হল');
        } catch (ValidationException) {
        }
        $this->assertSame(0, RestOrder::query()->where('split_of_id', $order->id)->count(), '⛔ বিলের পদ নতুন অর্ডারে সরেছে');
        $this->assertSame(2, $order->lines()->whereNull('voided_at')->count());
    }
}
