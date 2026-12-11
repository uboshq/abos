<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\CodeMap;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ নমুনা v6-এর পর্দা ২৭ — "GET SR" আর "GET আমার পাঠানোর ফল" (মালিক, ৭ ডিসেম্বর ২০২৬: আলাদা সফটওয়্যার, যেকোনো ডিপোর সংযোগ)।
 *
 * ⛔ যা পাহারা দেয়:
 * - প্রতিটা পাঠানোর ফল: ঢুকেছে (এন্ট্রির id, যাচাইয়ের অবস্থা, সার্ভারের হিসাবের টাকা), অপেক্ষায় (কোন কোড), ফেরানো (কারণ)।
 * - অপেক্ষার এন্ট্রি কোড মেলানোর পরে ঢুকলে ফলটাও "ঢুকেছে" হয়ে যায়।
 * - একই Idempotency-Key আবার পাঠালে ফল একটাই, আর সেটা আসল ডাকের (পুনরাবৃত্তিতে এন্ট্রির id থাকে না, তবু হারায় না)।
 * - অন্য চাবির পাঠানো দেখা যায় না।
 * - SR-এর তালিকায় ফোন নম্বর যায় না; ডিপোর চাবিতে কেবল সেই ডিপোর রুটের SR; read ছাড়া চাবিতে 403।
 * - সময়ের ঘর ৩১ দিনের বেশি বা উল্টো হলে 422।
 */
final class TheirSoftwareReadsItsOwnResultsAndTheSrListTest extends TestCase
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
        $tanvir = TeamMember::query()->create(['code' => 'SR-0211', 'name' => 'তানভীর আহমেদ', 'phone' => '01811-000211', 'position' => 'sr']);
        TeamMember::query()->create(['code' => 'AM-0007', 'name' => 'এরিয়া ম্যানেজার', 'position' => 'am']);
        SalesRoute::query()->create(['distributor_id' => $this->rahman->id, 'sr_member_id' => $this->rafiq->id, 'code' => 'R-217-A', 'name' => 'মিরপুর ১০']);
        SalesRoute::query()->create(['distributor_id' => $this->madina->id, 'sr_member_id' => $tanvir->id, 'code' => 'R-301-A', 'name' => 'পল্লবী']);

        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
    }

    /** @return array{0: ApiKey, 1: string} */
    private function key(?Distributor $only = null, array $scopes = ['read', 'secondary'], string $name = 'City Distribution'): array
    {
        return ApiKey::issue(['name' => $name, 'kind' => 'api', 'distributor_id' => $only?->id, 'scopes' => $scopes], $this->owner->id);
    }

    private function sale(array $extra = []): array
    {
        return $extra + ['kind' => 'secondary', 'entry_date' => now()->toDateString(), 'distributor' => 'D-0217', 'sr' => 'SR-0142',
            'lines' => [['product' => $this->product->code, 'qty' => 3]]];
    }

    private function send(string $token, array $body, string $idem): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $idem])->postJson('/api/v1/sales-intel/ext/entries', $body);
    }

    private function read(string $token, string $path): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/v1/sales-intel/ext/'.$path);
    }

    /** @return array<string, array<string, mixed>> */
    private function byKey(TestResponse $r): array
    {
        return collect($r->json('data'))->keyBy('idempotency_key')->all();
    }

    public function test_every_send_says_where_it_is_now_landed_waiting_or_refused(): void
    {
        [, $token] = $this->key();

        $landed = $this->send($token, $this->sale(), 'city-0001')->assertCreated();
        $this->send($token, $this->sale(['sr' => 'C-SR-99']), 'city-0002')->assertStatus(202);
        $this->send($token, $this->sale(['entry_date' => now()->addDays(3)->toDateString()]), 'city-0003')->assertStatus(422);

        $rows = $this->byKey($this->read($token, 'results')->assertOk());
        $this->assertCount(3, $rows);

        $this->assertSame('landed', $rows['city-0001']['result']);
        $this->assertSame($landed->json('data.id'), $rows['city-0001']['entry']['id']);
        $this->assertSame('submitted', $rows['city-0001']['entry']['status'], 'এসেই জমা — যাচাইয়ের অবস্থা ফলেও');
        $this->assertSame((string) Entry::query()->firstOrFail()->net_amount, $rows['city-0001']['entry']['net_amount'], '⛔ টাকা সার্ভারের হিসাবের নয়');

        $this->assertSame('waiting', $rows['city-0002']['result']);
        $this->assertSame([['kind' => 'sr', 'code' => 'C-SR-99']], $rows['city-0002']['waiting'], '⛔ কোন কোড বাকি তা ফলে নেই');

        $this->assertSame('refused', $rows['city-0003']['result']);
        $this->assertNotEmpty($rows['city-0003']['reason'], '⛔ ফেরানোর কারণ ফলে নেই');
        $this->assertSame(422, $rows['city-0003']['http_status']);
    }

    public function test_a_waiting_send_turns_landed_once_its_code_is_matched(): void
    {
        [, $token] = $this->key();
        $this->send($token, $this->sale(['sr' => 'C-SR-12']), 'city-0004')->assertStatus(202);

        $map = CodeMap::query()->where('kind', 'sr')->where('their_code', 'C-SR-12')->firstOrFail();
        $this->post(route('sales_intel.connect.codes.map', $map), ['our_id' => $this->rafiq->id])->assertRedirect();

        $row = $this->byKey($this->read($token, 'results')->assertOk())['city-0004'];
        $this->assertSame('landed', $row['result'], '⛔ কোড মেলানোর পরেও ফলে "অপেক্ষায়"');
        $this->assertSame(Entry::query()->firstOrFail()->public_id, $row['entry']['id']);
    }

    public function test_the_same_send_twice_is_one_result_from_the_call_that_did_the_work(): void
    {
        [, $token] = $this->key();
        $first = $this->send($token, $this->sale(), 'city-0005')->assertCreated();
        $this->send($token, $this->sale(), 'city-0005')->assertCreated();

        $r = $this->read($token, 'results?idempotency_key=city-0005')->assertOk();
        $this->assertCount(1, $r->json('data'), '⛔ একই পাঠানো দুটো ফল');
        $this->assertSame('landed', $r->json('data.0.result'));
        $this->assertSame($first->json('data.id'), $r->json('data.0.entry.id'), '⛔ পুনরাবৃত্তির ডাক এন্ট্রি হারাল');
        $this->assertSame(1, Entry::query()->count());
    }

    public function test_one_key_never_sees_another_keys_sends(): void
    {
        [, $city] = $this->key();
        [, $other] = $this->key(name: 'Other ERP');
        $this->send($city, $this->sale(), 'city-0006')->assertCreated();

        $this->assertSame([], $this->read($other, 'results')->assertOk()->json('data'), '⛔ অন্য চাবির পাঠানো দেখা গেল');
    }

    public function test_the_range_is_at_most_31_days_and_in_order(): void
    {
        [, $token] = $this->key();

        $this->read($token, 'results?from=2026-10-01&to=2026-12-01')->assertStatus(422);
        $this->read($token, 'results?from=2026-12-05&to=2026-12-01')->assertStatus(422);
        $ok = $this->read($token, 'results?from=2026-11-01&to=2026-11-30')->assertOk();
        $this->assertSame(['2026-11-01', '2026-11-30'], [$ok->json('from'), $ok->json('to')]);
    }

    public function test_the_sr_list_carries_codes_and_routes_never_phones(): void
    {
        [, $token] = $this->key();

        $all = collect($this->read($token, 'team')->assertOk()->json('data'))->keyBy('code');
        $this->assertSame(['SR-0142', 'SR-0211'], $all->keys()->all(), 'কেবল SR — AM তালিকায় এল');
        $this->assertSame(['R-217-A'], $all['SR-0142']['routes']);
        $this->assertArrayNotHasKey('phone', $all['SR-0142'], '⛔ SR-এর ফোন নম্বর বাইরের সফটওয়্যারে গেল');
    }

    public function test_a_depot_key_sees_only_the_srs_on_its_own_routes(): void
    {
        [, $token] = $this->key($this->madina);

        $codes = collect($this->read($token, 'team')->assertOk()->json('data'))->pluck('code')->all();
        $this->assertSame(['SR-0211'], $codes, '⛔ মদিনার চাবিতে রহমানের SR দেখা গেল');
    }

    public function test_the_sr_list_needs_the_read_scope(): void
    {
        [, $token] = $this->key(scopes: ['secondary']);

        $this->read($token, 'team')->assertForbidden();
    }
}
