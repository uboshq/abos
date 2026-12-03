<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * আদায় ও জমার পর্দা — নমুনা v3-এর পর্দা ৯ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়: জমা লেখা মাত্র "মেলানোর অপেক্ষায়"; তালিকা আর মোট; চাবিওয়ালা অন্য কেউ মেলান; কীভাবে না বললে নেয় না।
 */
final class FinanceMatchesTheCollectionWithTheBankTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $distributor;

    private User $owner;

    private User $sr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->sr = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $t = GeoUnit::query()->create(['level' => 'territory', 'code' => 'T', 'name_bn' => 'টেরিটরি']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $t->id]);
    }

    public function test_a_collection_is_written_as_a_claim_and_listed_with_totals(): void
    {
        $this->post(route('sales_intel.collections.store'), ['entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'amount' => '40000', 'method' => 'bank', 'reference' => 'DBBL-77120', 'bank_name' => 'ডাচ-বাংলা'])
            ->assertRedirect(route('sales_intel.collections.index'));
        $this->post(route('sales_intel.collections.store'), ['entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'amount' => '35000'])
            ->assertSessionHasErrors('method');

        $entry = Entry::query()->where('kind', 'collection')->firstOrFail();
        $this->assertSame('claimed', $entry->getAttribute('match_status'));
        $this->assertSame('submitted', $entry->status);

        $this->get(route('sales_intel.collections.index'))->assertOk()->assertSee('DBBL-77120')->assertSee('মেলানোর অপেক্ষায়')->assertSee('40,000.00');
    }

    public function test_someone_else_with_the_key_matches_it(): void
    {
        $accountant = User::factory()->create();
        $accountant->companies()->attach(CompanyContext::id(), ['is_active' => true]);

        $this->post(route('sales_intel.collections.store'), ['entry_date' => '2026-12-01', 'distributor_id' => $this->distributor->id, 'amount' => '40000', 'method' => 'cash']);
        $entry = Entry::query()->where('kind', 'collection')->firstOrFail();

        // ⓘ লিখেছেন মালিক নিজে — তাই মালিক মেলাতে পারেন না
        $this->post(route('sales_intel.collections.match', $entry), ['outcome' => 'matched'])->assertSessionHasErrors('entry');

        // ⓘ চাবি ছাড়া হিসাবরক্ষক — পথেই আটকায়
        $this->actingAs($accountant);
        $this->post(route('sales_intel.collections.match', $entry), ['outcome' => 'matched'])->assertForbidden();
        $this->assertSame('claimed', $entry->fresh()?->getAttribute('match_status'));
    }
}
