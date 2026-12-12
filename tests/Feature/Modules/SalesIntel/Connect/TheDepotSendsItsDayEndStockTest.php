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
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\StockCount;
use App\Modules\SalesIntel\Services\Connect\CodeBook;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ ডিপোর মজুদ — পরিকল্পনার গ-৫ (নমুনা v6: "ডিপোর মজুদ · দেখবেন: NSM · দিনশেষে পণ্য ধরে কত আছে"; API "POST মজুদ";
 *   মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - দিনের ছবি: ডিপো × দিন × পণ্য একটাই সারি; একই দিনে আবার পাঠালে নতুনটা বসে, না পাঠানো পণ্য উঠে যায়।
 * - অনুমতি: `stock` scope ছাড়া 403; ডিপোর চাবিতে অন্য ডিপো নয়।
 * - অচেনা কোডে কিছুই বসে না (422, কোন কোড), কোড মেলানোর তালিকায় ওঠে; মেলানোর পরে সোজা বসে।
 * - পরীক্ষার চাবিতে সব যাচাই, কিছুই থাকে না।
 * - ভবিষ্যতের দিন আর 1e3-এর মতো পরিমাণ ফেরে।
 */
final class TheDepotSendsItsDayEndStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $rahman;

    private Product $a;

    private Product $b;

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
        // ⓘ একই এলাকার দ্বিতীয় ডিস্ট্রিবিউটর — মজুদ অন্যের খাতায় যেন না যায়
        Distributor::query()->create(['code' => 'D-0218', 'name' => 'করিম এন্টারপ্রাইজ', 'territory_id' => $territory->id]);
        [$this->a, $this->b] = Product::query()->whereNotNull('code')->orderBy('id')->limit(2)->get()->all();
    }

    /** @return array{0: ApiKey, 1: string} */
    private function key(array $extra = []): array
    {
        return ApiKey::issue($extra + ['name' => 'Rahman ERP', 'kind' => 'api', 'scopes' => ['read', 'stock']], $this->owner->id);
    }

    private function send(string $token, array $body): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => (string) Str::uuid()])
            ->postJson('/api/v1/sales-intel/ext/stock', $body);
    }

    private function stock(array $lines, string $distributor = 'D-0217', string $asOf = ''): array
    {
        return ['distributor' => $distributor, 'as_of' => $asOf ?: now()->toDateString(), 'lines' => $lines];
    }

    /** @return array<string, string> পণ্যের কোড → পরিমাণ */
    private function saved(): array
    {
        return StockCount::query()->with('product:id,code')->get()->mapWithKeys(fn (StockCount $s) => [$s->product->code => (string) $s->qty])->all();
    }

    public function test_the_day_end_picture_lands_and_a_later_send_the_same_day_replaces_it(): void
    {
        [, $token] = $this->key();

        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 120], ['product' => $this->b->code, 'qty' => '7.5'],
            ['product' => $this->a->code, 'qty' => 30]]))->assertCreated()->assertJsonPath('data.products', 2);
        $this->assertSame([$this->a->code => '150.000', $this->b->code => '7.500'], $this->saved(), '⛔ একই পণ্য দুই লাইনে এলে যোগ হয়নি');

        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 0]]))->assertCreated()->assertJsonPath('data.removed', 1);
        $this->assertSame([$this->a->code => '0.000'], $this->saved(), '⛔ দিনের নতুন ছবি পুরোনোটার জায়গা নেয়নি — শেষ হয়ে যাওয়া পণ্য রয়ে গেল');
        $this->assertSame(1, StockCount::query()->count());
    }

    public function test_another_day_is_its_own_picture(): void
    {
        [, $token] = $this->key();

        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 10]], asOf: now()->subDay()->toDateString()))->assertCreated();
        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 4]]))->assertCreated();

        $this->assertSame(2, StockCount::query()->count(), '⛔ আজকের মজুদ গতকালেরটা মুছে দিল');
    }

    public function test_no_stock_scope_no_stock(): void
    {
        [, $token] = $this->key(['scopes' => ['read', 'secondary']]);

        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 1]]))->assertForbidden();
        $this->assertSame(0, StockCount::query()->count());
    }

    public function test_a_depots_key_sends_only_its_own_depot(): void
    {
        [, $token] = $this->key(['distributor_id' => $this->rahman->id]);

        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 1]], 'D-0218'))->assertStatus(422);
        $this->assertSame(0, StockCount::query()->count(), '⛔ এক ডিপোর চাবিতে অন্য ডিপোর মজুদ বসল');
    }

    public function test_unknown_codes_save_nothing_go_to_the_matching_list_and_land_after_matching(): void
    {
        [$key, $token] = $this->key();

        $r = $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 5], ['product' => 'THEIR-77', 'qty' => 9, 'product_name' => 'Soap 100g']]))
            ->assertStatus(422);
        $this->assertSame([['kind' => 'product', 'code' => 'THEIR-77']], $r->json('errors.codes'));
        $this->assertSame(0, StockCount::query()->count(), '⛔ অচেনা কোড থাকতেও আধা মজুদ বসল');
        $row = CodeMap::query()->where('api_key_id', $key->id)->where('their_code', 'THEIR-77')->firstOrFail();
        $this->assertSame('Soap 100g', $row->hint_name);

        app(CodeBook::class)->map($row, (int) $this->b->id, (int) $this->owner->id);
        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 5], ['product' => 'THEIR-77', 'qty' => 9]]))->assertCreated();
        $this->assertSame([$this->a->code => '5.000', $this->b->code => '9.000'], $this->saved());
    }

    public function test_a_test_key_checks_everything_and_keeps_nothing(): void
    {
        [, $token] = $this->key(['is_test' => true]);

        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 3]]))->assertOk()->assertJsonPath('test', true)
            ->assertJsonPath('data.status', 'would_land');
        $this->send($token, $this->stock([['product' => 'NOPE-1', 'qty' => 3]]))->assertOk()->assertJsonPath('test', true);

        $this->assertSame(0, StockCount::query()->count());
        $this->assertSame(0, CodeMap::query()->count(), '⛔ পরীক্ষার চাবির অচেনা কোড আসল মেলানোর তালিকায় উঠল');
    }

    public function test_a_future_day_or_a_strange_number_is_refused(): void
    {
        [, $token] = $this->key();

        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => 1]], asOf: now()->addDay()->toDateString()))->assertStatus(422);
        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => '1e3']]))->assertStatus(422);
        $this->send($token, $this->stock([['product' => $this->a->code, 'qty' => -1]]))->assertStatus(422);
        $this->assertSame(0, StockCount::query()->count());
    }
}
