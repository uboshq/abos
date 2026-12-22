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
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রেস্টুরেন্টের নিজের কাউন্টার (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৪ ক; [[CounterController]])।
 *
 * ⓘ যা ধরে: খালি টেবিলে চাপ দিলে অর্ডার খোলে আর কাউন্টারেই ফেরে; পদ যোগ, রান্নাঘরে পাঠানো, বিলে তোলা — প্রতিবার কাউন্টারে ফেরা;
 *   বসা টেবিল বাছা অর্ডারে নিয়ে যায়; নিয়ে-যাওয়া অর্ডার টেবিল ছাড়া তালিকায়; অর্ডারের পাতা থেকে এলে আগের মতো অর্ডারের পাতায় ফেরা।
 */
final class TheRestaurantCounterSeatsOrdersAndBillsOnOneScreenTest extends TestCase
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
        app(SettingsService::class)->set('restaurant.enabled', true);
    }

    public function test_a_table_is_seated_ordered_fired_and_billed_without_leaving_the_counter(): void
    {
        $table = DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(),
            'code' => 'C1', 'area' => 'Hall', 'seats' => 4, 'shape' => 'square', 'is_active' => true]);
        $dish = Product::query()->orderBy('id')->firstOrFail();
        $dish->forceFill(['sale_price' => '250'])->save();

        $this->get(route('restaurant.counter'))->assertOk()
            ->assertSee('data-counter-table="C1"', false)->assertSee('data-state="free"', false)->assertSee('data-counter-pick', false);

        $this->post(route('restaurant.order.store'), ['to' => 'counter', 'kind' => 'dine_in', 'table_id' => $table->id]);
        $order = RestOrder::query()->where('table_id', $table->id)->latest('id')->firstOrFail();
        $back = route('restaurant.counter', ['order' => $order->id]);

        $this->post(route('restaurant.order.line.add', $order->id), ['to' => 'counter', 'product' => $dish->code, 'qty' => 2, 'course' => 1])->assertRedirect($back);
        $this->get($back)->assertOk()
            ->assertSee('data-counter-order="'.$order->order_no.'"', false)
            ->assertSee('data-counter-line="'.$dish->code.'"', false)
            ->assertSee('data-state="occupied"', false);

        $this->post(route('restaurant.order.fire', $order->id), ['to' => 'counter'])->assertRedirect($back);
        $this->get($back)->assertSee('data-fired="1"', false);

        $this->post(route('restaurant.order.bill', $order->id), ['to' => 'counter'])->assertRedirect($back);
        $this->assertSame(RestOrder::BILLED, $order->fresh()->status);
        $this->get($back)->assertOk()->assertSee('data-counter-pay', false);
    }

    public function test_a_takeaway_order_sits_in_the_list_without_a_table_and_the_order_page_still_returns_to_itself(): void
    {
        $this->post(route('restaurant.order.store'), ['to' => 'counter', 'kind' => 'takeaway']);
        $order = RestOrder::query()->whereNull('table_id')->latest('id')->firstOrFail();

        $this->get(route('restaurant.counter'))->assertOk()->assertSee('data-counter-loose="'.$order->order_no.'"', false);

        $dish = Product::query()->orderBy('id')->firstOrFail();
        $this->post(route('restaurant.order.line.add', $order->id), ['product' => $dish->code, 'qty' => 1])
            ->assertRedirect(route('restaurant.order.show', $order->id));
    }
}
