<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Services\FloorBoard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ রেস্টুরেন্টের টেবিল ও মেনু কার্ড — "শীঘ্রই" থেকে আসল পর্দা (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ যা ধরে: টেবিল যোগ/বদল, একই শাখায় একই নম্বর দুবার নয়, "পরিষ্কার বাকি" থেকে "খালি"; কার্ডের দিন আর সময়
 *   (মাঝরাত পেরোনোসহ) আর পথ; কার্ডে পদ যোগ, দাম ফাঁকা = পণ্যের দাম, "শেষ" আর ফেরা; দেখার লোক বদলাতে পারেন না।
 */
final class TheTableAndTheCardWereOnlyPromisesTest extends TestCase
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

    public function test_tables_are_added_kept_unique_and_cleaned(): void
    {
        $branch = CompanyContext::branchId();
        $this->get(route('restaurant.table.index'))->assertOk()->assertSee('data-rest-tables', false);

        $this->post(route('restaurant.table.store'), ['branch_id' => $branch, 'code' => 'T1', 'area' => 'Hall', 'seats' => 4, 'shape' => 'round'])
            ->assertRedirect();
        $this->post(route('restaurant.table.store'), ['branch_id' => $branch, 'code' => 'T1', 'seats' => 2, 'shape' => 'square'])
            ->assertSessionHasErrors('code');

        $table = DiningTable::query()->where('code', 'T1')->firstOrFail();
        $this->assertSame(FloorBoard::FREE, app(FloorBoard::class)->statesFor($branch)[$table->id]);

        $this->put(route('restaurant.table.update', $table->id), ['code' => 'T1', 'area' => 'Roof', 'seats' => 6, 'shape' => 'booth', 'is_active' => '1'])
            ->assertRedirect();
        $this->assertSame(['Roof', 6, 'booth'], [$table->fresh()->area, $table->fresh()->seats, $table->fresh()->shape]);

        $table->update(['needs_cleaning' => true]);
        $this->assertSame(FloorBoard::CLEANING, app(FloorBoard::class)->statesFor($branch)[$table->id]);
        $this->get(route('restaurant.table.index'))->assertSee('data-state="cleaning"', false);
        $this->post(route('restaurant.table.cleaned', $table->id))->assertRedirect();
        $this->assertFalse($table->fresh()->needs_cleaning);

        $table->update(['is_active' => false]);
        $this->assertSame(FloorBoard::OFF, app(FloorBoard::class)->statesFor($branch)[$table->id]);
    }

    public function test_a_card_runs_on_its_days_hours_and_channel(): void
    {
        $lunch = new MenuCard(['code' => 'LUNCH', 'name_en' => 'Lunch', 'channel' => 'dine_in', 'days' => '12345', 'starts_at' => '12:00:00', 'ends_at' => '15:00:00', 'is_active' => true]);
        $monday = Carbon::parse('2027-01-04 13:00');
        $this->assertTrue($lunch->isOpenAt($monday));
        $this->assertTrue($lunch->isOpenAt($monday, 'dine_in'));
        $this->assertFalse($lunch->isOpenAt($monday, 'delivery'), 'বসে খাওয়ার কার্ড ডেলিভারিতে নয়।');
        $this->assertFalse($lunch->isOpenAt(Carbon::parse('2027-01-04 16:00')), 'সময়ের বাইরে।');
        $this->assertFalse($lunch->isOpenAt(Carbon::parse('2027-01-09 13:00')), 'শনিবার নয়।');

        $late = new MenuCard(['code' => 'LATE', 'name_en' => 'Late', 'channel' => 'all', 'days' => '1234567', 'starts_at' => '22:00:00', 'ends_at' => '02:00:00', 'is_active' => true]);
        $this->assertTrue($late->isOpenAt(Carbon::parse('2027-01-04 23:30')));
        $this->assertTrue($late->isOpenAt(Carbon::parse('2027-01-05 01:30')), 'মাঝরাত পেরোনো কার্ড।');
        $this->assertFalse($late->isOpenAt(Carbon::parse('2027-01-05 03:00')));
    }

    public function test_dishes_go_on_a_card_with_their_price_and_can_sell_out(): void
    {
        $this->post(route('restaurant.card.store'), ['code' => 'day', 'name_en' => 'All day', 'name_bn' => 'সারাদিন', 'channel' => 'all', 'days' => [1, 2, 3, 4, 5, 6, 7]])
            ->assertRedirect();
        $card = MenuCard::query()->where('code', 'DAY')->firstOrFail();
        $this->get(route('restaurant.card.index'))->assertOk()->assertSee('DAY');

        $product = Product::query()->firstOrFail();
        $product->forceFill(['sale_price' => '250'])->save();

        $this->post(route('restaurant.card.item.add', $card->id), ['product' => $product->code.' · '.$product->name(), 'section' => 'Mains'])->assertRedirect();
        $this->post(route('restaurant.card.item.add', $card->id), ['product' => $product->code])->assertSessionHasErrors('product');
        $this->post(route('restaurant.card.item.add', $card->id), ['product' => 'NO-SUCH-CODE'])->assertSessionHasErrors('product');

        $item = MenuCardItem::query()->where('menu_card_id', $card->id)->firstOrFail();
        $this->assertSame(0, bccomp($item->effectivePrice(), '250', 4), 'দাম ফাঁকা হলে পণ্যের দাম।');

        $this->put(route('restaurant.card.item.update', $item->id), ['section' => 'Mains', 'price' => '199'])->assertRedirect();
        $this->assertSame(0, bccomp($item->fresh()->effectivePrice(), '199', 4), 'কার্ডের দাম।');

        $this->post(route('restaurant.card.item.availability', $item->id))->assertRedirect();
        $this->assertFalse($item->fresh()->is_available);
        $this->get(route('restaurant.card.show', $card->id))->assertOk()->assertSee('data-available="0"', false);
        $this->post(route('restaurant.card.item.availability', $item->id));
        $this->assertTrue($item->fresh()->is_available);

        $this->delete(route('restaurant.card.item.remove', $item->id))->assertRedirect();
        $this->assertFalse(MenuCardItem::query()->whereKey($item->id)->exists());
    }

    public function test_a_viewer_sees_but_cannot_change(): void
    {
        $viewer = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, function () use ($viewer): void {
            $role = \Spatie\Permission\Models\Role::create(['name' => 'rest-view-'.\Illuminate\Support\Str::random(5), 'guard_name' => 'web']);
            $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('restaurant.view', 'web'));
            $viewer->assignRole($role);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $viewer = $viewer->fresh();

        $this->actingAs($viewer)->get(route('restaurant.table.index'))->assertOk()->assertDontSee('data-table-new', false);
        $this->actingAs($viewer)->get(route('restaurant.table.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('restaurant.card.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('restaurant.card.index'))->assertOk()->assertDontSee('data-card-new', false);
        $this->actingAs($viewer)->post(route('restaurant.table.store'), ['branch_id' => CompanyContext::branchId(), 'code' => 'X', 'seats' => 2, 'shape' => 'bar'])
            ->assertForbidden();
        $this->actingAs($viewer)->post(route('restaurant.card.store'), ['code' => 'X', 'name_en' => 'X', 'channel' => 'all', 'days' => [1]])->assertForbidden();
    }

    /**
     * CO, 19 Dec 2026: the two set-up screens were raw tables with the add form inside - now house lists (filter bar,
     * search, row "Action" menu, pages) with their own new/edit forms, and a way to add many rows at once.
     */
    public function test_tables_and_cards_open_their_own_forms_and_take_many_rows(): void
    {
        $branch = CompanyContext::branchId();

        $this->get(route('restaurant.table.index'))->assertOk()->assertSee('data-table-new', false)->assertSee('data-floor', false)
            ->assertDontSee('data-table-editor', false);
        $this->get(route('restaurant.table.create', ['branch' => $branch]))->assertOk()->assertSee('data-table-form', false)->assertSee('data-form-actions', false);

        // "Save and add another" - the next form opens on the same branch and area
        $this->post(route('restaurant.table.store'), ['branch_id' => $branch, 'code' => 'H1', 'area' => 'Hall', 'seats' => 4, 'shape' => 'round', 'again' => '1'])
            ->assertRedirect(route('restaurant.table.create', ['branch' => $branch, 'area' => 'Hall']));
        $this->get(route('restaurant.table.create', ['branch' => $branch, 'area' => 'Hall']))->assertOk()->assertSee('value="Hall"', false);
        $table = DiningTable::query()->where('code', 'H1')->firstOrFail();

        $this->get(route('restaurant.table.edit', $table->id))->assertOk()->assertSee('H1');
        $this->get(route('restaurant.table.index', ['q' => 'H1']))->assertOk()->assertSee('data-table-row="H1"', false);
        $this->post(route('restaurant.table.toggle', $table->id))->assertRedirect();
        $this->assertFalse($table->fresh()->is_active);
        $this->get(route('restaurant.table.index', ['state' => 'on']))->assertOk()->assertDontSee('data-table-row="H1"', false);

        $this->post(route('restaurant.card.store'), ['code' => 'lunch', 'name_en' => 'Lunch', 'channel' => 'dine_in', 'days' => [1, 2, 3]])->assertRedirect();
        $card = MenuCard::query()->where('code', 'LUNCH')->firstOrFail();
        $this->get(route('restaurant.card.create'))->assertOk()->assertSee('data-card-form', false);
        $this->get(route('restaurant.card.edit', $card->id))->assertOk()->assertSee('LUNCH');
        $this->get(route('restaurant.card.index'))->assertOk()->assertSee('data-card-row="LUNCH"', false);

        // many dishes in one go - blank rows skipped; one bad row adds nothing and names its own row
        $products = Product::query()->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $products);
        $this->post(route('restaurant.card.item.add', $card->id), ['items' => [
            ['product' => $products[0]->code, 'section' => 'Mains', 'price' => '120'],
            ['product' => 'NO-SUCH-CODE'],
        ]])->assertSessionHasErrors('items.1.product');
        $this->assertSame(0, MenuCardItem::query()->where('menu_card_id', $card->id)->count());

        $this->post(route('restaurant.card.item.add', $card->id), ['items' => [
            ['product' => $products[0]->code, 'section' => 'Mains', 'price' => '120'],
            ['product' => '', 'section' => ''],
            ['product' => $products[1]->code.' · '.$products[1]->name(), 'section' => 'Sides'],
        ]])->assertRedirect(route('restaurant.card.show', $card->id));
        $this->assertSame(2, MenuCardItem::query()->where('menu_card_id', $card->id)->count());
        $this->post(route('restaurant.card.item.add', $card->id), ['items' => [['product' => $products[0]->code]]])->assertSessionHasErrors('items.0.product');
        $this->post(route('restaurant.card.item.add', $card->id), ['items' => [['product' => '']]])->assertSessionHasErrors('items');

        $this->get(route('restaurant.card.show', $card->id))->assertOk()->assertSee('data-add-rows="5"', false)->assertSee('data-more-rows', false);
        $this->get(route('restaurant.card.show', ['card' => $card->id, 'rows' => 10]))->assertOk()->assertSee('data-add-rows="10"', false);
        $this->get(route('restaurant.card.show', ['card' => $card->id, 'available' => 'on', 'q' => $products[1]->code]))->assertOk()
            ->assertSee('data-card-item="'.$products[1]->code.'"', false)->assertDontSee('data-card-item="'.$products[0]->code.'"', false);

        $item = MenuCardItem::query()->where('menu_card_id', $card->id)->where('product_id', $products[0]->id)->firstOrFail();
        $this->get(route('restaurant.card.item.edit', $item->id))->assertOk()->assertSee('data-card-item-form', false);
        $this->post(route('restaurant.card.toggle', $card->id))->assertRedirect();
        $this->assertFalse($card->fresh()->is_active);
    }
}
