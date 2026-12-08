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
 * ডিস্ট্রিবিউটরের পর্দা — সেলস ইন্টেলিজেন্স ধাপ ২ (নমুনা v2-এর পর্দা ৫, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - তালিকা খোলে, নাম আর কোড দেখায়; মেনু "শীঘ্রই আসছে"-তে আর যায় না।
 * - ডিস্ট্রিবিউটর বসে কেবল টেরিটরিতে — অঞ্চল বা অন্য কোম্পানির টেরিটরিতে নয়।
 * - একই কোড দুবার নয়; বাকির সীমা খালি = সীমা নেই।
 * - চাবি ছাড়া কেউ তালিকা দেখেন না, বদলাতে পারেন না।
 */
final class ADistributorIsWrittenOnceAndInItsTerritoryTest extends TestCase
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

    public function test_the_list_opens_and_shows_the_distributor(): void
    {
        $territory = $this->aTerritory();
        Distributor::query()->create(['code' => 'D-0217', 'name' => 'মেসার্স রহমান ট্রেডার্স', 'territory_id' => $territory->id, 'credit_limit' => '500000']);

        $this->get(route('sales_intel.distributors.index'))
            ->assertOk()
            ->assertSee('D-0217')
            ->assertSee('মেসার্স রহমান ট্রেডার্স')
            ->assertSee('মিরপুর-২');

        $this->get('/sales-intel/distributors')->assertDontSee('শীঘ্রই আসছে');
    }

    public function test_a_distributor_is_saved_in_a_territory_with_a_blank_limit_meaning_none(): void
    {
        $territory = $this->aTerritory();

        $this->post(route('sales_intel.distributors.store'), [
            'code' => 'D-0108', 'name' => 'নিউ মদিনা স্টোর', 'territory_id' => $territory->id,
            'credit_limit' => '', 'opening_due' => '1250.50', 'is_active' => '1',
        ])->assertRedirect(route('sales_intel.distributors.index'));

        $saved = Distributor::query()->where('code', 'D-0108')->firstOrFail();
        $this->assertNull($saved->credit_limit, '⛔ খালি সীমা শূন্য হয়ে গেল');
        $this->assertSame('1250.5000', $saved->opening_due);
        $this->assertTrue($saved->is_active);
    }

    public function test_a_region_or_another_companys_territory_is_refused(): void
    {
        $territory = $this->aTerritory();
        $region = GeoUnit::query()->findOrFail($territory->parent?->parent_id);

        $this->post(route('sales_intel.distributors.store'), ['code' => 'D-1', 'name' => 'X', 'territory_id' => $region->id])
            ->assertSessionHasErrors('territory_id');

        $other = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();
        $foreign = CompanyContext::forCompany($other->id, fn () => GeoUnit::query()->create(['level' => 'territory', 'code' => 'OTH-T', 'name_bn' => 'অন্যের টেরিটরি']));

        $this->post(route('sales_intel.distributors.store'), ['code' => 'D-2', 'name' => 'Y', 'territory_id' => $foreign->id])
            ->assertSessionHasErrors('territory_id');

        $this->assertSame(0, Distributor::query()->count(), '⛔ ভুল জায়গায় ডিস্ট্রিবিউটর বসে গেল');
    }

    public function test_the_same_code_is_not_written_twice(): void
    {
        $territory = $this->aTerritory();
        Distributor::query()->create(['code' => 'D-0217', 'name' => 'A', 'territory_id' => $territory->id]);

        $this->post(route('sales_intel.distributors.store'), ['code' => 'D-0217', 'name' => 'B', 'territory_id' => $territory->id])
            ->assertSessionHasErrors('code');
    }

    public function test_someone_without_the_key_can_neither_see_nor_change(): void
    {
        $territory = $this->aTerritory();
        $d = Distributor::query()->create(['code' => 'D-0217', 'name' => 'A', 'territory_id' => $territory->id]);
        $stranger = User::factory()->create();
        $stranger->companies()->attach($this->company->id, ['is_active' => true]);

        $this->actingAs($stranger);
        $this->get(route('sales_intel.distributors.index'))->assertForbidden();
        $this->put(route('sales_intel.distributors.update', $d), ['code' => 'D-0217', 'name' => 'হ্যাক', 'territory_id' => $territory->id])->assertForbidden();
        $this->assertSame('A', $d->fresh()?->name);
    }

    private function aTerritory(): GeoUnit
    {
        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);

        return GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
    }
}
