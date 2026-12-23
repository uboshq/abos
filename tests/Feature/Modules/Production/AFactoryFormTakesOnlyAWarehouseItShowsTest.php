<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ প্রোডাকশন নিরীক্ষা (CO, ২৩ ডিসেম্বর ২০২৬), ধাপ ১: আদেশের ফর্ম গুদাম দেখত কেবল কোম্পানি ধরে — নাগালের বাইরের বা বন্ধ গুদামের
 *   id হাতে বসালে আদেশ বসত, আর কাঁচামাল দিতে গেলে ৪০৪। এখন ফর্ম যা দেখায় তা-ই নেয় ([[WarehouseInReach]])।
 */
final class AFactoryFormTakesOnlyAWarehouseItShowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_order_refuses_a_warehouse_out_of_reach_or_switched_off(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$in, $out] = array_map(fn (string $c) => Product::query()->create(['code' => $c, 'name_en' => $c, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['PRD-R-IN', 'PRD-R-OUT']);
        $bom = Bom::query()->create(['company_id' => $company->id, 'product_id' => $out->id, 'code' => 'BOM-R', 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $in->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);
        $mine = Warehouse::query()->create(['code' => 'PRD-R-MINE', 'name_en' => 'PRD-R-MINE', 'is_active' => true, 'branch_id' => $branch]);
        $theirs = Warehouse::query()->create(['code' => 'PRD-R-THEIRS', 'name_en' => 'PRD-R-THEIRS', 'is_active' => true, 'branch_id' => $branch]);
        $off = Warehouse::query()->create(['code' => 'PRD-R-OFF', 'name_en' => 'PRD-R-OFF', 'is_active' => false, 'branch_id' => $branch]);

        $user = User::factory()->create(['current_company_id' => $company->id, 'is_active' => true]);
        $user->companies()->attach($company->id, ['is_active' => true]);
        CompanyContext::forCompany($company->id, function () use ($user): void {
            foreach (['production.view', 'production.order.manage'] as $key) {
                $user->givePermissionTo(Permission::findOrCreate($key, 'web'));
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // ⓘ এই মানুষের নাগাল একটাই গুদাম
        foreach ([$mine->id, $off->id] as $reach) {
            UserDataScope::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'user_id' => $user->id,
                'scope_type' => UserDataScope::WAREHOUSE, 'scope_id' => $reach]);
        }
        app(DataScope::class)->forget();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
        CompanyContext::set($company->id, $branch);

        $form = $this->get(route('production.order.create'))->assertOk();
        $form->assertSee('PRD-R-MINE')->assertDontSee('PRD-R-THEIRS')->assertDontSee('PRD-R-OFF');

        $before = ProductionOrder::acrossBranches()->count();
        foreach ([$theirs->id, $off->id] as $wrong) {
            $this->post(route('production.order.store'), ['bom_id' => $bom->id, 'warehouse_id' => $wrong, 'planned_qty' => '5'])
                ->assertSessionHasErrors('warehouse_id');
        }
        $this->assertSame($before, ProductionOrder::acrossBranches()->count(), '⛔ নাগালের বাইরের বা বন্ধ গুদামে আদেশ বসল');

        $this->post(route('production.order.store'), ['bom_id' => $bom->id, 'warehouse_id' => $mine->id, 'planned_qty' => '5'])
            ->assertSessionHasNoErrors();
        $this->assertSame($before + 1, ProductionOrder::acrossBranches()->count());
    }
}
