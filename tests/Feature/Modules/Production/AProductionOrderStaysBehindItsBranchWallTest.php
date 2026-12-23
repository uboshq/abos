<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ উৎপাদন আদেশ শাখার কাগজ — এক শাখায় সীমিত মানুষ অন্য শাখার আদেশ তালিকায় দেখেন না, খুলতে বা চালাতে পারেন না
 *   (নিজের পরীক্ষায় ধরা, ২২ ডিসেম্বর ২০২৬: মডেলে `ScopedToUserBranch` ছিল না, আর শাখার পাহারা কেবল
 *   `HasDocumentStatus`-ওয়ালা কাগজ দেখে বলে চুপ ছিল)।
 */
final class AProductionOrderStaysBehindItsBranchWallTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_of_one_branch_does_not_see_or_run_another_branchs_order(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branches = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->orderBy('id')->pluck('id')->all();
        $this->assertGreaterThanOrEqual(2, count($branches), 'TDEPOT needs two branches for this test');
        [$mine, $other] = [(int) $branches[0], (int) $branches[1]];

        CompanyContext::set($company->id, $other);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $unit = (int) \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->value('id');
        [$in, $out] = array_map(fn (string $c) => Product::query()->create(['code' => $c, 'name_en' => $c, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['PRD-W-IN', 'PRD-W-OUT']);
        $bom = Bom::query()->create(['company_id' => $company->id, 'product_id' => $out->id, 'code' => 'BOM-W', 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $in->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);
        $order = app(ProductionOrders::class)->plan(['bom_id' => $bom->id, 'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'), 'planned_qty' => '5']);
        $this->assertSame($other, (int) $order->branch_id);

        $user = User::factory()->create(['current_company_id' => $company->id, 'is_active' => true]);
        $user->companies()->attach($company->id, ['is_active' => true]);
        CompanyContext::forCompany($company->id, function () use ($user): void {
            foreach (['production.view', 'production.order.manage'] as $key) {
                $user->givePermissionTo(Permission::findOrCreate($key, 'web'));
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        UserDataScope::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'user_id' => $user->id,
            'scope_type' => UserDataScope::BRANCH, 'scope_id' => $mine]);
        app(DataScope::class)->forget();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
        CompanyContext::set($company->id, $mine);

        $this->get(route('production.order.index'))->assertOk()->assertDontSee($order->document_no);
        $this->get(route('production.order.show', $order))->assertNotFound();
        $this->post(route('production.order.release', $order))->assertNotFound();
        $this->assertSame(ProductionOrder::PLANNED, ProductionOrder::acrossBranches()->find($order->id)->status);
    }
}
