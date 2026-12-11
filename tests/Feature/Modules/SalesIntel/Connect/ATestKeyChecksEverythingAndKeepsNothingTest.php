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
use App\Modules\SalesIntel\Models\Connect\WebhookSend;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\PublicAddress;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ পরীক্ষার চাবি — নমুনা v6-এর পর্দা ২৭ ("পরীক্ষার চাবি নিন"; পরিকল্পনার গ-৯; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - চাবির সামনে `abos_si_test_` — দেখেই চেনা যায়।
 * - আসলের সব যাচাই একই: ভুল তথ্য 422, ভবিষ্যতের তারিখ 422, অচেনা কোড — কোনগুলো তা বলে।
 * - ঠিক হলে সার্ভারের হিসাবের টাকা ফেরে (পরিমাণ × দর) — কিন্তু এন্ট্রি, অপেক্ষার সারি, কোডের তালিকা, খবর — কিছুই থাকে না।
 * - উত্তর 200 আর `test: true` — আসলের 201/202 নয়; "আমার পাঠানোর ফল"-এও "test"।
 * - ডিপোর পরীক্ষার চাবিতে সম্মতির অপেক্ষা নেই (আসল তথ্য যায় না)।
 */
final class ATestKeyChecksEverythingAndKeepsNothingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $rahman;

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
        TeamMember::query()->create(['code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr']);
        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();

        PublicAddress::$resolver = fn (string $host): array => ['93.184.216.34'];
        Http::fake();
    }

    protected function tearDown(): void
    {
        PublicAddress::$resolver = null;
        parent::tearDown();
    }

    /** @return array{0: ApiKey, 1: string} */
    private function testKey(): array
    {
        [$key, $token] = ApiKey::issue(['name' => 'City sandbox', 'kind' => 'api', 'is_test' => true, 'scopes' => ['read', 'secondary'],
            'webhook_url' => 'https://erp.city.example/hooks'], $this->owner->id);
        $key->newWebhookSecret();

        return [$key, $token];
    }

    private function sale(array $extra = []): array
    {
        return $extra + ['kind' => 'secondary', 'entry_date' => now()->toDateString(), 'distributor' => 'D-0217', 'sr' => 'SR-0142',
            'lines' => [['product' => $this->product->code, 'qty' => 5]]];
    }

    private function send(string $token, array $body, string $idem): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $idem])->postJson('/api/v1/sales-intel/ext/entries', $body);
    }

    private function nothingKept(): void
    {
        $this->assertSame(0, Entry::query()->count(), '⛔ পরীক্ষার এন্ট্রি থেকে গেল');
        $this->assertSame(0, WaitingEntry::query()->count(), '⛔ পরীক্ষার অপেক্ষার সারি থেকে গেল');
        $this->assertSame(0, CodeMap::query()->count(), '⛔ পরীক্ষার অচেনা কোড মেলানোর তালিকায় উঠল');
        $this->assertSame(0, WebhookSend::query()->count(), '⛔ পরীক্ষা থেকে খবর গেল');
        Http::assertNothingSent();
    }

    public function test_the_key_says_test_on_its_face(): void
    {
        [, $token] = $this->testKey();

        $this->assertStringStartsWith(ApiKey::TEST_PREFIX, $token);
    }

    public function test_a_good_send_answers_the_servers_amount_and_keeps_nothing(): void
    {
        [, $token] = $this->testKey();

        $r = $this->send($token, $this->sale(), 'sb-00001')->assertOk();
        $this->assertTrue($r->json('test'));
        $this->assertSame('would_land', $r->json('data.status'));
        $this->nothingKept();

        // ⓘ একই বিক্রি আসল চাবিতে — টাকা হুবহু এক (পরীক্ষা আর আসল একই হিসাবের পথ)
        [, $live] = ApiKey::issue(['name' => 'City live', 'kind' => 'api', 'scopes' => ['secondary']], $this->owner->id);
        $real = $this->send($live, $this->sale(), 'live-0001')->assertCreated();
        $this->assertSame($real->json('data.net_amount'), $r->json('data.net_amount'), '⛔ পরীক্ষার টাকা আসলের হিসাবের সাথে মেলে না');
        $this->assertTrue(bccomp((string) $r->json('data.net_amount'), '0', 2) > 0);
    }

    public function test_unknown_codes_are_named_and_nothing_waits(): void
    {
        [, $token] = $this->testKey();

        $r = $this->send($token, $this->sale(['sr' => 'C-SR-12']), 'sb-00002')->assertOk();
        $this->assertTrue($r->json('test'));
        $this->assertSame([['kind' => 'sr', 'code' => 'C-SR-12']], $r->json('data.waiting'));
        $this->nothingKept();
    }

    public function test_wrong_data_is_refused_the_same_as_live(): void
    {
        [, $token] = $this->testKey();

        $this->send($token, $this->sale(['entry_date' => now()->addDays(2)->toDateString()]), 'sb-00003')->assertStatus(422);
        $this->send($token, ['kind' => 'secondary'], 'sb-00004')->assertStatus(422);
        $this->nothingKept();
    }

    public function test_results_mark_a_test_send_as_test(): void
    {
        [, $token] = $this->testKey();
        $this->send($token, $this->sale(), 'sb-00005')->assertOk();

        $row = $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/v1/sales-intel/ext/results')->assertOk()->json('data.0');
        $this->assertSame('test', $row['result']);
    }

    public function test_a_depots_test_key_needs_no_consent(): void
    {
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'Rahman sandbox', 'kind' => 'api', 'is_test' => '1',
            'distributor_id' => $this->rahman->id, 'scopes' => ['read', 'secondary']])->assertRedirect();

        $key = ApiKey::query()->latest('id')->firstOrFail();
        $this->assertTrue($key->is_test);
        $this->assertSame('none', $key->consent, '⛔ পরীক্ষার চাবি ডিপোর সম্মতির অপেক্ষায় আটকাল');
    }
}
