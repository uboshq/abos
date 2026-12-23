<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ উৎপাদনের প্রতিটা দরজা — ঠিক মানুষ ঠিক পাতা পান (২০০), চাবি না থাকলে ৪০৩, অন্য কোম্পানির বা না-থাকা কাগজে ৪০৪
 *   (CO, ২৩ ডিসেম্বর ২০২৬: প্রতিটা কন্ট্রোলারের ৪০৩/৪০৪/ঠিক পথ; রুটের চাবির তালিকা আছে
 *   [[AProductionOrderRunsFromItsScreensTest::test_every_production_door_asks_for_its_key]]-এ, এখানে সত্যিকারের ডাক)।
 */
final class EveryFactoryDoorOpensOnlyForItsOwnTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Bom $bom;

    private WorkCenter $center;

    private ProductionOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        [$this->bom, $this->center, $this->order] = $this->factoryOf($this->company, 'OWN');
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    /** @return array{Bom, WorkCenter, ProductionOrder} এক কোম্পানিতে একটা BOM, একটা কাজের জায়গা, একটা পরিকল্পিত আদেশ */
    private function factoryOf(Company $company, string $tag): array
    {
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$in, $out] = array_map(
            fn (string $c): Product => Product::query()->create(['code' => $c, 'name_en' => $c, 'name_bn' => $c, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ["PRD-D-{$tag}-IN", "PRD-D-{$tag}-OUT"],
        );
        $bom = Bom::query()->create(['company_id' => $company->id, 'product_id' => $out->id, 'code' => "BOM-{$tag}", 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $in->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);
        $center = WorkCenter::query()->create(['company_id' => $company->id, 'code' => "WC-{$tag}", 'name_en' => "Line {$tag}", 'name_bn' => "লাইন {$tag}",
            'kind' => 'machine', 'labour_rate' => '100', 'machine_rate' => '50', 'is_active' => true]);
        $order = app(ProductionOrders::class)->plan(['bom_id' => $bom->id,
            'warehouse_id' => $this->storeOf($company, $tag), 'planned_qty' => '5']);

        return [$bom, $center, $order];
    }

    /** ⓘ কোম্পানির নিজের গুদাম — ডেমোতে অন্য কোম্পানির (FMART) কোনো গুদাম নেই, তাই না থাকলে একটা বানানো হয় */
    private function storeOf(Company $company, string $tag): int
    {
        $id = Warehouse::query()->where('is_default', true)->value('id') ?? Warehouse::query()->value('id');

        return (int) ($id ?? Warehouse::query()->create(['company_id' => $company->id, 'branch_id' => $company->defaultBranch()?->id,
            'code' => "WH-{$tag}", 'name_en' => "Store {$tag}", 'name_bn' => "গুদাম {$tag}", 'is_default' => true, 'is_active' => true])->id);
    }

    /** @param  list<string>  $keys */
    private function personWith(array $keys): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($user, $keys): void {
            foreach ($keys as $key) {
                $user->givePermissionTo(Permission::findOrCreate($key, 'web'));
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app['auth']->forgetGuards();

        return $user;
    }

    /** @return array<string, string> প্রতিটা দেখার পাতা — নাম => ঠিকানা */
    private function pages(): array
    {
        return [
            'order.index' => route('production.order.index'),
            'order.show' => route('production.order.show', $this->order),
            'order.print' => route('production.order.print', $this->order),
            'bom.index' => route('production.bom.index'),
            'bom.show' => route('production.bom.show', $this->bom),
            'workcenter.index' => route('production.workcenter.index'),
            'mrp.index' => route('production.mrp.index'),
            'qc.index' => route('production.qc.index'),
            'jobwork.index' => route('production.jobwork.index'),
        ];
    }

    private ?Bom $spare = null;

    /** ⓘ কোনো আদেশ নেই এমন BOM — একবারই বানানো */
    private function spareBom(): Bom
    {
        return $this->spare ??= Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $this->bom->product_id,
            'code' => 'BOM-OWN-SPARE', 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
    }

    /** @return array<string, string> প্রতিটা সাজানোর পাতা — নাম => ঠিকানা */
    private function managePages(): array
    {
        return [
            'order.create' => route('production.order.create'),
            'bom.create' => route('production.bom.create'),
            // ⓘ অব্যবহৃত BOM — আদেশ আছে এমন BOM-এর সাজানোর পাতা নকশামাফিক BOM-এর পাতায় ফেরায় ("ব্যবহৃত", BomController::edit())
            'bom.edit' => route('production.bom.edit', $this->spareBom()),
            'workcenter.create' => route('production.workcenter.create'),
            'workcenter.edit' => route('production.workcenter.edit', $this->center),
        ];
    }

    public function test_the_owner_opens_every_page_and_every_report(): void
    {
        foreach ([...$this->pages(), ...$this->managePages()] as $name => $url) {
            $this->get($url)->assertOk();
        }

        foreach (['variance', 'material-use', 'work-center-hours', 'lead-time', 'goods-out'] as $slug) {
            $this->get(route('production.report.show', $slug))->assertOk();
        }

        $this->get(route('production.order.show', $this->order))->assertSee($this->order->document_no);
        $this->get(route('production.bom.show', $this->bom))->assertSee('BOM-OWN');
        $this->get(route('production.workcenter.index'))->assertSee('WC-OWN');
    }

    public function test_a_person_with_no_production_key_is_turned_away_at_every_door(): void
    {
        $this->actingAs($this->personWith([]));

        foreach ([...$this->pages(), ...$this->managePages()] as $name => $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(route('production.report.show', 'variance'))->assertForbidden();
    }

    public function test_a_person_who_only_looks_sees_the_pages_but_changes_nothing(): void
    {
        $this->actingAs($this->personWith(['production.view']));

        foreach ($this->pages() as $name => $url) {
            $this->get($url)->assertOk();
        }
        foreach ($this->managePages() as $name => $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(route('production.order.release', $this->order))->assertForbidden();
        $this->post(route('production.order.cancel', $this->order))->assertForbidden();
        $this->post(route('production.bom.toggle', $this->bom))->assertForbidden();
        $this->post(route('production.bom.version', $this->bom))->assertForbidden();
        $this->post(route('production.workcenter.toggle', $this->center))->assertForbidden();
        $this->post(route('production.mrp.make'), ['warehouse_id' => 1])->assertForbidden();
        $this->post(route('production.mrp.buy'))->assertForbidden();

        $this->assertSame(ProductionOrder::PLANNED, $this->order->fresh()->status);
        $this->assertTrue((bool) $this->bom->fresh()->is_active);
        $this->assertTrue((bool) $this->center->fresh()->is_active);
        $this->assertSame(1, Bom::query()->where('code', 'BOM-OWN')->count());
    }

    public function test_another_companys_papers_and_a_missing_number_answer_not_found(): void
    {
        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        [$bom, $center, $order] = $this->factoryOf($other, 'FAR');
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->get(route('production.order.show', $order))->assertNotFound();
        $this->get(route('production.order.print', $order))->assertNotFound();
        $this->post(route('production.order.release', $order))->assertNotFound();
        $this->post(route('production.order.cancel', $order))->assertNotFound();
        $this->get(route('production.bom.show', $bom))->assertNotFound();
        $this->get(route('production.bom.edit', $bom))->assertNotFound();
        $this->post(route('production.bom.toggle', $bom))->assertNotFound();
        $this->post(route('production.bom.version', $bom))->assertNotFound();
        $this->get(route('production.workcenter.edit', $center))->assertNotFound();
        $this->post(route('production.workcenter.toggle', $center))->assertNotFound();

        $this->get(route('production.order.index'))->assertOk()->assertDontSee($order->document_no);
        $this->get(route('production.bom.index'))->assertOk()->assertDontSee('BOM-FAR');
        $this->get(route('production.workcenter.index'))->assertOk()->assertDontSee('WC-FAR');

        $this->get(route('production.order.show', 999999999))->assertNotFound();
        $this->get(route('production.bom.show', 999999999))->assertNotFound();
        $this->get(route('production.report.show', 'no-such-report'))->assertNotFound();
        $this->get('/production/orders/abc')->assertNotFound();

        $this->assertSame(ProductionOrder::PLANNED, ProductionOrder::query()->withoutGlobalScopes()->find($order->id)->status);
        $this->assertTrue((bool) Bom::query()->withoutGlobalScopes()->find($bom->id)->is_active);
        $this->assertTrue((bool) WorkCenter::query()->withoutGlobalScopes()->find($center->id)->is_active);
    }
}
