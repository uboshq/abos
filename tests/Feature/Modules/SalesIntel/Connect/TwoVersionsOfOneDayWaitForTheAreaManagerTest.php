<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ ডিস্ট্রিবিউটরের ABOS সংযোগ — নমুনা v4-এর পর্দা ২০ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - একই দিন, একই ডিস্ট্রিবিউটর, একই ধরন — SR-এর আর তাঁর ABOS-এর দুটো "জমা" এন্ট্রি পাশাপাশি দেখায়, পণ্য ধরে পার্থক্যসহ।
 * - Area Manager একটা বাছলে সেটা অনুমোদিত, অন্যটা কারণসহ বাতিল — কোনোটা মোছে না।
 * - জোড়া নয় এমন দুটো বাছা যায় না; যাচাইয়ের চাবি ছাড়া বাছা যায় না।
 * - সংযোগ: প্রথম ডাকের আগে "অপেক্ষায়", পরে "সংযুক্ত"।
 */
final class TwoVersionsOfOneDayWaitForTheAreaManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $sr;

    private User $am;

    private Distributor $rahman;

    private Product $product;

    private EntryService $entries;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);

        $make = function (array $keys) use ($company): User {
            $u = User::factory()->create(['is_active' => true, 'current_company_id' => $company->id]);
            $u->companies()->attach($company->id, ['is_active' => true]);
            CompanyContext::forCompany($company->id, fn () => $u->givePermissionTo(array_map(fn ($k) => Permission::findOrCreate($k, 'web'), $keys)));

            return $u;
        };
        $this->sr = $make(['sales_intel.view', 'sales_intel.entry.create']);
        $this->am = $make(['sales_intel.view', 'sales_intel.entry.approve']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->product = Product::query()->whereNotNull('code')->orderBy('id')->firstOrFail();
        $this->entries = app(EntryService::class);
    }

    /** @return array{0: Entry, 1: Entry} [SR-এরটা, ABOS-এরটা] — নমুনার মতো ABOS-এ 36 পিস বেশি */
    private function twoVersions(): array
    {
        $day = now()->subDay()->toDateString();
        $line = fn (int $qty) => [['product_id' => $this->product->id, 'qty' => $qty, 'rate' => '30']];
        $sr = $this->entries->submit($this->entries->save(['kind' => 'secondary', 'mode' => 'product', 'entry_date' => $day,
            'distributor_id' => $this->rahman->id, 'source' => 'sr', 'lines' => $line(1140)], $this->sr), $this->sr);
        $abos = $this->entries->submit($this->entries->save(['kind' => 'secondary', 'mode' => 'product', 'entry_date' => $day,
            'distributor_id' => $this->rahman->id, 'source' => 'abos', 'lines' => $line(1176)], $this->owner), $this->owner);

        return [$sr, $abos];
    }

    public function test_both_versions_stand_side_by_side_with_the_difference(): void
    {
        $this->twoVersions();
        $this->actingAs($this->am);

        $this->get(route('sales_intel.connect.link', ['tab' => 'twice']))->assertOk()
            ->assertSee('34,200.00')->assertSee('35,280.00')     // 1140 × 30 আর 1176 × 30
            ->assertSee('1,140')->assertSee('1,176')->assertSee('36');
    }

    public function test_the_area_manager_keeps_one_and_the_other_is_rejected_with_its_reason(): void
    {
        [$sr, $abos] = $this->twoVersions();
        $this->actingAs($this->am);

        $this->post(route('sales_intel.connect.link.pick', ['drop' => $sr->id]), ['keep' => $abos->id, 'note' => 'চালান মিলিয়ে দেখেছি'])
            ->assertRedirect(route('sales_intel.connect.link', ['tab' => 'twice']));

        $this->assertSame('approved', $abos->fresh()->status);
        $this->assertSame('rejected', $sr->fresh()->status);
        $this->assertStringContainsString('চালান মিলিয়ে দেখেছি', (string) $sr->fresh()->getAttribute('decision_note'));
        $this->assertSame(2, Entry::query()->count(), '⛔ বাদ পড়া তথ্য মুছে গেল');

        $this->get(route('sales_intel.connect.link', ['tab' => 'twice']))->assertOk()->assertSee(__('sales_intel::connect.no_twice'));
    }

    public function test_only_a_true_pair_and_only_the_approver_may_pick(): void
    {
        [$sr, $abos] = $this->twoVersions();
        // ⓘ আদায় — টাকায় দেওয়ার ধরন (ডেলিভারি এই কোম্পানিতে কেবল পণ্য ধরে)
        $other = $this->entries->submit($this->entries->save(['kind' => 'collection', 'mode' => 'value', 'entry_date' => now()->subDay()->toDateString(),
            'distributor_id' => $this->rahman->id, 'source' => 'sr', 'gross' => '100', 'method' => 'cash'], $this->sr), $this->sr);

        $this->actingAs($this->sr);
        $this->post(route('sales_intel.connect.link.pick', ['drop' => $sr->id]), ['keep' => $abos->id])->assertForbidden();

        $this->actingAs($this->am);
        $this->post(route('sales_intel.connect.link.pick', ['drop' => $other->id]), ['keep' => $abos->id])->assertSessionHasErrors('keep');
        $this->assertSame(['submitted', 'submitted', 'submitted'], [$sr->fresh()->status, $abos->fresh()->status, $other->fresh()->status]);
    }

    public function test_a_link_waits_for_the_first_call_and_then_is_linked(): void
    {
        [$key, $token] = ApiKey::issue(['name' => 'Rahman ABOS', 'kind' => 'abos', 'distributor_id' => $this->rahman->id,
            'scopes' => ['read', 'secondary'], 'remote_url' => 'https://rahman.abos.com.bd'], $this->owner->id);

        $this->get(route('sales_intel.connect.link', ['tab' => 'waiting']))->assertOk()->assertSee(__('sales_intel::connect.waiting_yes'));

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/sales-intel/ext/products')->assertOk();
        $this->assertNotNull($key->fresh()->last_used_at);

        $this->get(route('sales_intel.connect.link'))->assertOk()->assertSee('rahman.abos.com.bd')->assertSee(__('sales_intel::connect.linked'));
    }
}
