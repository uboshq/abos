<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use Database\Seeders\DemoBusiness\BusinessFile;
use Database\Seeders\DemoBusiness\DemoRun;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Commerce\Demo\OnlineShopAfterSalesStep;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\CodBlock;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\RiderRun;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The demo shop's after-sales lists ([[OnlineShopAfterSalesStep]], CO 20 Dec 2026): reviews, left carts, a cash-on-delivery
 * block, a return waiting for its decision and the rider's pay settled - nothing sent out, and a second run adds nothing.
 * ⓘ mgo 20 Dec 2026: the buyers' query ran distinct() with orderBy('id') and MySQL 8 refused it (3065), stopping the whole
 * ecommerce file - this test runs the step on the real database the suite uses.
 */
final class TheDemoShopsAfterSalesFillsItsListsOnceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        Notification::fake();
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('commerce.enabled', true);
        config(['abos.demo_companies' => ['TDEPOT']]);
    }

    public function test_one_run_fills_the_after_sales_lists_and_a_second_run_adds_nothing(): void
    {
        $this->artisan('commerce:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $this->owner->id])->assertExitCode(0);
        $this->assertGreaterThan(0, RiderRun::query()->where('status', RiderRun::DELIVERED)->whereNull('settled_at')->count(), 'the rider has drops to settle');

        $first = $this->fillOnce();

        $this->assertSame(3, Review::query()->count(), 'three buyers\' reviews');
        $this->assertSame(2, Review::query()->where('status', Review::PUBLISHED)->whereNotNull('reply')->count(), 'two answered and published');
        $this->assertSame(1, Review::query()->where('status', Review::PENDING)->count(), 'one left for the staff');
        $this->assertSame(3, Cart::query()->where('status', Cart::OPEN)->where('consent', false)->count(), 'three left carts, never reminded');
        $this->assertSame(1, CodBlock::query()->where('is_active', true)->count());
        $this->assertSame(1, OnlineReturn::query()->where('status', OnlineReturn::REQUESTED)->count(), 'a return waits for its decision');
        $this->assertSame(0, RiderRun::query()->where('status', RiderRun::DELIVERED)->whereNull('settled_at')->count(), 'the rider is paid');
        $this->assertStringStartsWith('Cash voucher demo:ecommerce:', (string) RiderRun::query()->whereNotNull('settled_at')->value('settled_ref'));
        $this->assertSame([], $first->notes(), 'no part stopped');

        $second = $this->fillOnce();

        $this->assertSame([], $second->counts(), 'a second run adds nothing');
        $this->assertSame(3, Review::query()->count());
        $this->assertSame(3, Cart::query()->count());
        $this->assertSame(1, CodBlock::query()->count());
        $this->assertSame(1, OnlineReturn::query()->where('status', OnlineReturn::REQUESTED)->count());
        Notification::assertNothingSent();
    }

    private function fillOnce(): DemoRun
    {
        $run = new DemoRun(BusinessFile::load('ecommerce'), $this->company, $this->owner);
        $run->customers['C-004'] = Customer::query()->whereKeyNot((int) app(SettingsService::class)->get('sales.walkin_customer_id', 0))
            ->orderBy('id')->firstOrFail();
        app(OnlineShopAfterSalesStep::class)->run($run);

        return $run;
    }
}
