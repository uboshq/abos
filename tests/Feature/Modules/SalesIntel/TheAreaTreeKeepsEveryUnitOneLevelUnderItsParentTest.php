<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ভূগোল ও এলাকা — সেলস ইন্টেলিজেন্স ধাপ ২ (নমুনা "এলাকা ও দল", মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - তালিকা গাছের ক্রমে খোলে: বিভাগের নিচে অঞ্চল, তার নিচে এলাকা, তার নিচে টেরিটরি; মেনু আর "শীঘ্রই আসছে"-তে যায় না।
 * - ডিস্ট্রিবিউটরের গোনা নিচের সব টেরিটরি মিলিয়ে; ▸ দিয়ে বন্ধ করলে নিচের ঘর লুকায়।
 * - উপরের ঘর ঠিক এক ধাপ উপরের — স্তর লাফানো, বিভাগের উপরে কিছু, অন্য কোম্পানির ঘর, নিজের নিচে নিজে: সব ফেরত।
 * - নিচে ঘর থাকলে স্তর বদলানো যায় না; একই কোড দুবার নয়; ম্যানেজার কেবল এই কোম্পানির।
 * - চাবি ছাড়া কেউ দেখেন না, বদলাতে পারেন না।
 */
final class TheAreaTreeKeepsEveryUnitOneLevelUnderItsParentTest extends TestCase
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
    }

    public function test_the_list_opens_in_tree_order_with_rolled_up_distributors(): void
    {
        [$division, $region, $area, $territory] = $this->aBranch();
        GeoUnit::query()->create(['level' => 'division', 'code' => 'AAA', 'name_bn' => 'আগের বিভাগ']);
        Distributor::query()->create(['code' => 'D-1', 'name' => 'এক', 'territory_id' => $territory->id]);
        Distributor::query()->create(['code' => 'D-2', 'name' => 'দুই', 'territory_id' => $territory->id]);
        Distributor::query()->create(['code' => 'D-3', 'name' => 'বন্ধ', 'territory_id' => $territory->id, 'is_active' => false]);

        $page = $this->get(route('sales_intel.geography.index'))->assertOk();

        // ⓘ গাছের ক্রম: কোড "AAA" আগে, তারপর ঢাকা আর তার নিচের ঘরগুলো ধাপে ধাপে
        $page->assertSeeInOrder(['আগের বিভাগ', 'ঢাকা', 'ঢাকা উত্তর', 'মিরপুর', 'মিরপুর-২']);
        $page->assertSee('1টা অঞ্চল');

        $rows = $page->viewData('rows');
        $byCode = collect($rows->items())->keyBy('code');
        $this->assertSame(2, $byCode['DHK']->tree_distributors, '⛔ বিভাগের ডিস্ট্রিবিউটর নিচের টেরিটরি মিলিয়ে নয় (বা বন্ধটাও গোনা হল)');
        $this->assertSame(3, $byCode['MIR-2']->tree_depth);

        $this->get('/sales-intel/geography')->assertDontSee('শীঘ্রই আসছে');
    }

    public function test_folding_a_unit_hides_what_is_under_it(): void
    {
        [$division, $region] = $this->aBranch();

        $this->get(route('sales_intel.geography.index', ['closed' => (string) $region->id]))
            ->assertOk()
            ->assertSee('ঢাকা উত্তর')
            ->assertDontSee('মিরপুর-২');
    }

    public function test_a_unit_is_saved_one_level_under_its_parent(): void
    {
        [, , $area] = $this->aBranch();

        $this->post(route('sales_intel.geography.store'), [
            'level' => 'territory', 'parent_id' => $area->id, 'code' => 'MIR-10', 'name_bn' => 'মিরপুর-১০',
            'manager_user_id' => $this->owner->id, 'is_active' => '1',
        ])->assertRedirect(route('sales_intel.geography.index'));

        $saved = GeoUnit::query()->where('code', 'MIR-10')->firstOrFail();
        $this->assertSame($area->id, $saved->parent_id);
        $this->assertSame($this->owner->id, $saved->manager_user_id);
    }

    public function test_a_skipped_level_a_parent_over_a_division_and_another_companys_unit_are_refused(): void
    {
        [$division, $region] = $this->aBranch();

        // ⛔ টেরিটরি সরাসরি অঞ্চলের নিচে — এলাকা লাফানো
        $this->post(route('sales_intel.geography.store'), ['level' => 'territory', 'parent_id' => $region->id, 'code' => 'T-X', 'name_bn' => 'X'])
            ->assertSessionHasErrors('parent_id');
        // ⛔ বিভাগের উপরে কিছু
        $this->post(route('sales_intel.geography.store'), ['level' => 'division', 'parent_id' => $division->id, 'code' => 'D-X', 'name_bn' => 'Y'])
            ->assertSessionHasErrors('parent_id');
        // ⛔ বাবা ছাড়া অঞ্চল
        $this->post(route('sales_intel.geography.store'), ['level' => 'region', 'code' => 'R-X', 'name_bn' => 'Z'])
            ->assertSessionHasErrors('parent_id');

        $other = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();
        $foreign = CompanyContext::forCompany($other->id, fn () => GeoUnit::query()->create(['level' => 'division', 'code' => 'OTH', 'name_bn' => 'অন্যের বিভাগ']));
        $this->post(route('sales_intel.geography.store'), ['level' => 'region', 'parent_id' => $foreign->id, 'code' => 'R-Y', 'name_bn' => 'W'])
            ->assertSessionHasErrors('parent_id');

        $this->assertFalse(GeoUnit::query()->whereIn('code', ['T-X', 'D-X', 'R-X', 'R-Y'])->exists(), '⛔ ভুল জায়গায় ঘর বসে গেল');
    }

    public function test_a_unit_cannot_move_under_its_own_child_nor_change_level_with_units_under_it(): void
    {
        [$division, $region, $area] = $this->aBranch();
        $secondDivision = GeoUnit::query()->create(['level' => 'division', 'code' => 'CTG', 'name_bn' => 'চট্টগ্রাম']);

        // ⓘ অন্য বিভাগে সরানো চলে
        $this->put(route('sales_intel.geography.update', $region), ['level' => 'region', 'parent_id' => $secondDivision->id, 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর', 'is_active' => '1'])
            ->assertRedirect(route('sales_intel.geography.index'));
        $this->assertSame($secondDivision->id, $region->fresh()?->parent_id);

        // ⛔ নিচে এলাকা আছে — অঞ্চল থেকে এলাকা বানানো যায় না
        $this->put(route('sales_intel.geography.update', $region), ['level' => 'area', 'parent_id' => $region->id, 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর'])
            ->assertSessionHasErrors();
        $this->assertSame('region', $region->fresh()?->level);
    }

    public function test_the_same_code_and_a_stranger_as_manager_are_refused(): void
    {
        [$division] = $this->aBranch();

        $this->post(route('sales_intel.geography.store'), ['level' => 'division', 'code' => 'DHK', 'name_bn' => 'আবার'])
            ->assertSessionHasErrors('code');

        $stranger = User::factory()->create();
        $this->post(route('sales_intel.geography.store'), ['level' => 'region', 'parent_id' => $division->id, 'code' => 'R-S', 'name_bn' => 'S', 'manager_user_id' => $stranger->id])
            ->assertSessionHasErrors('manager_user_id');
    }

    public function test_someone_without_the_key_can_neither_see_nor_change(): void
    {
        [$division] = $this->aBranch();
        $stranger = User::factory()->create();
        $stranger->companies()->attach($this->company->id, ['is_active' => true]);

        $this->actingAs($stranger);
        $this->get(route('sales_intel.geography.index'))->assertForbidden();
        $this->put(route('sales_intel.geography.update', $division), ['level' => 'division', 'code' => 'DHK', 'name_bn' => 'হ্যাক'])->assertForbidden();
        $this->assertSame('ঢাকা', $division->fresh()?->name_bn);
    }

    /** @return list<GeoUnit> বিভাগ, অঞ্চল, এলাকা, টেরিটরি */
    private function aBranch(): array
    {
        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);

        return [$division, $region, $area, $territory];
    }
}
