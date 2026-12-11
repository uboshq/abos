<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\CodeMap;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\CodeBook;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ অন্য সফটওয়্যারের কোড — নমুনা v6-এর পর্দা ২৫ (মালিক, ৭ ডিসেম্বর ২০২৬: সেলস ইন্টেলিজেন্স আলাদা, যেকোনো ডিপোর সফটওয়্যার থেকে সংযোগ)।
 *
 * ⛔ যা পাহারা দেয়:
 * - অচেনা কোড এলে 202: কোন কোডগুলো চেনা হয়নি, সব একবারে; এন্ট্রি **পুরোটা** অপেক্ষায় — অর্ধেক ঢোকে না, রিপোর্টে কিছু গোনা হয় না।
 * - একই Idempotency-Key আবার এলে অপেক্ষার সারি একটাই।
 * - প্রস্তাব কেবল হুবহু আর একজনই মিললে (ফোন / বারকোড / নাম); দুজন মিললে প্রস্তাব নেই। প্রস্তাব নিজে কিছু ঢোকায় না।
 * - মানুষ পাকা করলে অপেক্ষার এন্ট্রি নিজে ঢোকে, টাকা সার্ভারে (পরিমাণ × দর); পরের পাঠানো সরাসরি 201।
 * - এক চাবির মেলানো অন্য চাবিতে খাটে না (দুই ডিপোর "SR-12" দুজন আলাদা মানুষ)।
 * - ডিস্ট্রিবিউটরের চাবিতে অন্য ডিস্ট্রিবিউটরের দোকান বাছা যায় না; বাদ দিলে কারণসহ থাকে, ঢোকে না।
 * - ফোন আর ওয়েবের পথ আগের মতো: অচেনা কোড = 422।
 */
final class AnUnknownCodeWaitsWholeUntilAPersonMatchesItTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $rahman;

    private Distributor $madina;

    private TeamMember $rafiq;

    private Product $product;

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
        $this->madina = Distributor::query()->create(['code' => 'D-0301', 'name' => 'মদিনা এন্টারপ্রাইজ', 'territory_id' => $territory->id]);
        $this->rafiq = TeamMember::query()->create(['code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'phone' => '01711-450921', 'position' => 'sr']);
        TeamMember::query()->create(['code' => 'SR-0211', 'name' => 'তানভীর আহমেদ', 'position' => 'sr']);
        TeamMember::query()->create(['code' => 'SR-0219', 'name' => 'তানভীর আহমেদ', 'position' => 'sr']);

        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
    }

    /** @return array{0: ApiKey, 1: string} */
    private function key(?Distributor $only = null, string $name = 'City Distribution'): array
    {
        return ApiKey::issue(['name' => $name, 'kind' => 'api', 'distributor_id' => $only?->id, 'scopes' => ['read', 'secondary']], $this->owner->id);
    }

    /** তাদের সফটওয়্যারের এক বিক্রি — SR আর পণ্যের কোড তাদের নিজের */
    private function theirSale(array $extra = []): array
    {
        return $extra + ['kind' => 'secondary', 'entry_date' => now()->toDateString(), 'distributor' => 'D-0217',
            'sr' => 'C-SR-12', 'sr_name' => 'Md. Rafiqul Islam', 'sr_phone' => '+880 1711 450921',
            'lines' => [
                ['product' => 'CITY-P-9', 'product_name' => 'Marie 250g', 'qty' => 10],
                ['product' => $this->product->code, 'qty' => 4],
            ]];
    }

    private function send(string $token, array $body, string $idem): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $idem])->postJson('/api/v1/sales-intel/ext/entries', $body);
    }

    public function test_an_unknown_code_parks_the_whole_entry_and_names_every_missing_code(): void
    {
        [$key, $token] = $this->key();

        $r = $this->send($token, $this->theirSale(), 'city-0001')->assertStatus(202);
        $this->assertSame('waiting', $r->json('data.status'));
        $this->assertEqualsCanonicalizing([['kind' => 'sr', 'code' => 'C-SR-12'], ['kind' => 'product', 'code' => 'CITY-P-9']], $r->json('data.waiting'),
            '⛔ সব অচেনা কোড একবারে বলা হয়নি');

        $this->assertSame(0, Entry::query()->count(), '⛔ অর্ধেক এন্ট্রি ঢুকে গেল — চেনা পণ্যের সারিটা আলাদা বসল');
        $this->assertSame(1, WaitingEntry::query()->where('api_key_id', $key->id)->where('status', 'waiting')->count());

        // ⛔ নেট ফিরে আসায় আবার — অপেক্ষার সারিও একটাই
        $this->send($token, $this->theirSale(), 'city-0001')->assertStatus(202);
        $this->assertSame(1, WaitingEntry::query()->count(), '⛔ একই পাঠানো দুবার অপেক্ষায় বসল');
    }

    public function test_a_suggestion_needs_one_exact_match_and_never_lands_anything_by_itself(): void
    {
        [$key, $token] = $this->key();
        $this->send($token, $this->theirSale(), 'city-0002')->assertStatus(202);
        $this->send($token, $this->theirSale(['sr' => 'C-SR-77', 'sr_name' => 'তানভীর আহমেদ', 'sr_phone' => null]), 'city-0003')->assertStatus(202);

        $rafiq = CodeMap::query()->where('kind', 'sr')->where('their_code', 'C-SR-12')->firstOrFail();
        $this->assertSame($this->rafiq->id, (int) $rafiq->suggested_id, 'ফোন হুবহু (+880 আর ড্যাশ বাদে) — প্রস্তাব হল না');
        $this->assertSame('phone', $rafiq->suggested_by);
        $this->assertNull($rafiq->our_id, '⛔ প্রস্তাব নিজে পাকা হয়ে গেল');

        $tanvir = CodeMap::query()->where('kind', 'sr')->where('their_code', 'C-SR-77')->firstOrFail();
        $this->assertNull($tanvir->suggested_id, '⛔ দুজন তানভীরের একজনকে আন্দাজে প্রস্তাব করা হল');

        $this->assertSame(0, Entry::query()->count());
    }

    public function test_matching_the_codes_lands_the_waiting_entry_whole_and_the_next_one_goes_straight_in(): void
    {
        [$key, $token] = $this->key();
        $this->send($token, $this->theirSale(), 'city-0004')->assertStatus(202);

        $sr = CodeMap::query()->where('kind', 'sr')->where('their_code', 'C-SR-12')->firstOrFail();
        $this->post(route('sales_intel.connect.codes.map', $sr), ['our_id' => $this->rafiq->id])->assertRedirect();
        $this->assertSame(0, Entry::query()->count(), '⛔ পণ্যের কোড বাকি থাকতেই এন্ট্রি ঢুকে গেল');
        $this->assertSame([['kind' => 'product', 'code' => 'CITY-P-9']], WaitingEntry::query()->firstOrFail()->missing);

        $product = CodeMap::query()->where('kind', 'product')->where('their_code', 'CITY-P-9')->firstOrFail();
        $this->post(route('sales_intel.connect.codes.map', $product), ['our_id' => $this->product->id])->assertRedirect();

        $entry = Entry::query()->firstOrFail();
        $waiting = WaitingEntry::query()->firstOrFail();
        $this->assertSame('landed', $waiting->status);
        $this->assertSame($entry->id, (int) $waiting->entry_id);
        $this->assertSame($this->rafiq->id, (int) $entry->sr_member_id);
        $this->assertSame(2, $entry->lines()->count(), '⛔ অপেক্ষার এন্ট্রি পুরোটা ঢোকেনি');
        $this->assertSame('submitted', $entry->status, 'এসেই জমা — নিজে পাশ নয়');
        // ⛔ টাকা সার্ভারে: (10 + 4) × পণ্যের দর
        $this->assertSame(0, bccomp(bcmul('14', (string) $this->product->sale_price, 4), (string) $entry->net_amount, 4), '⛔ টাকা পরিমাণ × দর নয়');

        $this->send($token, $this->theirSale(), 'city-0005')->assertCreated();
        $this->assertSame(2, Entry::query()->count(), 'মেলানোর পরের পাঠানো সরাসরি ঢোকেনি');
    }

    public function test_one_softwares_matching_does_not_count_for_another(): void
    {
        [$city, $cityToken] = $this->key();
        [$meghna, $meghnaToken] = $this->key(null, 'Meghna ERP');
        $this->send($cityToken, $this->theirSale(), 'm-000001')->assertStatus(202);
        foreach (CodeMap::query()->where('api_key_id', $city->id)->get() as $row) {
            app(CodeBook::class)->map($row, $row->kind === 'sr' ? $this->rafiq->id : $this->product->id, $this->owner->id);
        }
        $this->send($cityToken, $this->theirSale(), 'm-000002')->assertCreated();

        // ⛔ মেঘনার সফটওয়্যারের "C-SR-12" অন্য মানুষ হতে পারেন — সিটির মেলানো এখানে খাটে না
        $this->send($meghnaToken, $this->theirSale(), 'm-000003')->assertStatus(202);
        $this->assertSame(1, Entry::query()->count(), '⛔ এক সফটওয়্যারের মেলানো অন্য সফটওয়্যারের পাঠানোতে খাটল');
        $this->assertSame(2, CodeMap::query()->where('api_key_id', $meghna->id)->whereNull('our_id')->count());
    }

    public function test_a_distributors_key_cannot_map_to_another_distributors_outlet_and_a_drop_keeps_its_reason(): void
    {
        $other = \App\Modules\SalesIntel\Models\Outlet::query()->create(['code' => 'O-9001', 'name' => 'মদিনার দোকান', 'distributor_id' => $this->madina->id]);
        [$key, $token] = $this->key($this->rahman);
        $this->send($token, $this->theirSale(['outlet' => 'C-OUT-5531', 'sr' => 'SR-0142', 'lines' => [['product' => $this->product->code, 'qty' => 1]]]), 'r-000001')->assertStatus(202);

        $row = CodeMap::query()->where('kind', 'outlet')->where('their_code', 'C-OUT-5531')->firstOrFail();
        $this->post(route('sales_intel.connect.codes.map', $row), ['our_id' => $other->id])->assertSessionHasErrors('our_id');
        $this->assertNull($row->fresh()->our_id, '⛔ রহমানের চাবির দোকান মদিনার দোকানে মেলানো গেল');

        $waiting = WaitingEntry::query()->firstOrFail();
        $this->post(route('sales_intel.connect.codes.drop', $waiting), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('sales_intel.connect.codes.drop', $waiting), ['reason' => 'তাদের ভুল পাঠানো'])->assertRedirect();
        $this->assertSame('dropped', $waiting->fresh()->status);
        $this->assertSame('তাদের ভুল পাঠানো', $waiting->fresh()->drop_reason);
        $this->post(route('sales_intel.connect.codes.drop', $waiting), ['reason' => 'আবার'])->assertStatus(409);
        $this->assertSame(0, Entry::query()->count());
    }

    public function test_the_matching_page_opens_for_the_settings_person_only(): void
    {
        [$key, $token] = $this->key();
        $this->send($token, $this->theirSale(), 'p-000001')->assertStatus(202);

        $this->get(route('sales_intel.connect.codes', ['key' => $key->id, 'tab' => 'sr']))->assertOk()
            ->assertSee('C-SR-12')->assertSee(__('sales_intel::connect.codes.by.phone'));
        $this->get(route('sales_intel.connect.codes', ['key' => $key->id, 'tab' => 'waiting']))->assertOk()
            ->assertSee('CITY-P-9');

        $stranger = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger)->get(route('sales_intel.connect.codes'))->assertForbidden();
    }
}
