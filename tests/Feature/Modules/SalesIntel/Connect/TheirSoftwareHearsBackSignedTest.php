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
use App\Modules\SalesIntel\Services\Connect\WaitingEntries;
use App\Modules\SalesIntel\Services\Connect\Webhooks;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ উল্টো দিকে খবর — ওয়েবহুক (নমুনা v6-এর পর্দা ২৭; মালিক, ৭ ডিসেম্বর ২০২৬: "প্রতিটা খবরে আমাদের সই, যাতে নকল ধরা যায়")।
 *
 * ⛔ যা পাহারা দেয়:
 * - চার খবর: ঢুকল, অপেক্ষায় (কোন কোড), কোড মেলানোয় পরে ঢুকল, বাদ (কারণ), যাচাইয়ের সিদ্ধান্ত।
 * - প্রতিটা খবরের সই `t=<সময়>,v1=HMAC-SHA256(<সময়>.<লেখা>, গোপন)` — গোপন জানলে মেলে, লেখা এক অক্ষর বদলালে মেলে না।
 * - ঠিকানা না থাকলে কোনো খবর নয়।
 * - ভেতরের নেটওয়ার্কের ঠিকানা ফর্মে ফেরে; পরে নাম বদলে ভেতরে গেলেও পাঠানো হয় না (SSRF)।
 * - তাদের সার্ভার না পেলে খাতায় থাকে, পৌঁছানো বলে ধরা হয় না।
 * - সইয়ের চাবি encrypted, আর বানানোর মুহূর্তে একবারই দেখায়।
 */
final class TheirSoftwareHearsBackSignedTest extends TestCase
{
    use RefreshDatabase;

    private const HOOK = 'https://erp.city.example/hooks/abos';

    private User $owner;

    private User $clerk;

    private TeamMember $rafiq;

    private Product $product;

    /** তাদের সার্ভারের উত্তর — 200, নাহলে সেই কোড। ⓘ `Http::fake` দুবার ডাকলে প্রথম stub-টাই আগে মেলে, তাই পরে বদলানো যেত না */
    private int $hookStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        // ⓘ চাবি অন্য একজনের বানানো — মালিক তখন নিজে যাচাই করতে পারেন (নিজের এন্ট্রিতে নিজে নয়)
        $this->clerk = User::query()->whereHas('companies', fn ($q) => $q->whereKey($company->id))->whereKeyNot($this->owner->id)->orderBy('id')->firstOrFail();
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $this->rafiq = TeamMember::query()->create(['code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr']);
        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();

        PublicAddress::$resolver = fn (string $host): array => ['93.184.216.34'];
        Http::fake(['erp.city.example/*' => fn () => $this->hookStatus === 200
            ? Http::response(['ok' => true], 200) : Http::response('down', $this->hookStatus)]);
    }

    protected function tearDown(): void
    {
        PublicAddress::$resolver = null;
        parent::tearDown();
    }

    /** @return array{0: ApiKey, 1: string, 2: string|null} */
    private function key(?string $hook = self::HOOK): array
    {
        [$key, $token] = ApiKey::issue(['name' => 'City ERP', 'kind' => 'api', 'scopes' => ['read', 'secondary'], 'webhook_url' => $hook], $this->clerk->id);
        $secret = $hook !== null ? $key->newWebhookSecret() : null;

        return [$key, $token, $secret];
    }

    private function sale(array $extra = []): array
    {
        return $extra + ['kind' => 'secondary', 'entry_date' => now()->toDateString(), 'distributor' => 'D-0217', 'sr' => 'SR-0142',
            'lines' => [['product' => $this->product->code, 'qty' => 2]]];
    }

    private function send(string $token, array $body, string $idem): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $idem])->postJson('/api/v1/sales-intel/ext/entries', $body);
    }

    /** @return list<array{event: string, data: array<string, mixed>, sent: Sent}> */
    private function heard(): array
    {
        return Http::recorded()->map(fn (array $pair) => ['event' => $pair[0]->header('X-SI-Event')[0] ?? '',
            'data' => (array) ($pair[0]->data()['data'] ?? []), 'sent' => $pair[0]])->values()->all();
    }

    public function test_a_landed_entry_is_told_once_and_the_signature_holds_only_for_the_exact_body(): void
    {
        [, $token, $secret] = $this->key();
        $made = $this->send($token, $this->sale(), 'city-0001')->assertCreated();

        $heard = $this->heard();
        $this->assertCount(1, $heard);
        $this->assertSame('entry.landed', $heard[0]['event']);
        $this->assertSame($made->json('data.id'), $heard[0]['data']['entry']['id']);
        $this->assertSame('city-0001', $heard[0]['data']['idempotency_key']);

        /** @var Sent $sent */
        $sent = $heard[0]['sent'];
        preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $sent->header('X-SI-Signature')[0], $m);
        $this->assertNotEmpty($m, '⛔ সইয়ের আকার t=…,v1=… নয়');
        $this->assertSame(Webhooks::signature((string) $secret, (int) $m[1], $sent->body()), $sent->header('X-SI-Signature')[0]);
        $this->assertNotSame($m[2], hash_hmac('sha256', $m[1].'.'.$sent->body().' ', (string) $secret), '⛔ লেখা বদলালেও সই মিলে গেল');
        $this->assertSame(WebhookSend::query()->firstOrFail()->public_id, $sent->header('X-SI-Delivery')[0]);
        $this->assertSame('sent', WebhookSend::query()->firstOrFail()->status);
    }

    public function test_waiting_then_matched_then_dropped_each_is_told(): void
    {
        [$key, $token] = $this->key();
        $this->send($token, $this->sale(['sr' => 'C-SR-12']), 'city-0002')->assertStatus(202);
        $this->send($token, $this->sale(['sr' => 'C-SR-99']), 'city-0003')->assertStatus(202);

        $map = CodeMap::query()->where('kind', 'sr')->where('their_code', 'C-SR-12')->firstOrFail();
        $this->post(route('sales_intel.connect.codes.map', $map), ['our_id' => $this->rafiq->id])->assertRedirect();
        app(WaitingEntries::class)->drop(WaitingEntry::query()->where('idempotency_key', 'city-0003')->firstOrFail(), 'ভুল SR', $this->owner->id);

        $events = array_map(fn (array $h) => $h['event'].':'.($h['data']['idempotency_key'] ?? ''), $this->heard());
        $this->assertSame(['entry.waiting:city-0002', 'entry.waiting:city-0003', 'entry.landed:city-0002', 'entry.dropped:city-0003'], $events);
        // ⓘ assertEquals, assertSame নয়: খবরটা আগে খাতায় (MySQL JSON) বসে, আর MySQL JSON চাবির ক্রম নিজে সাজায় — JSON-এ ক্রমের
        //    অর্থ নেই, আর সই পাঠানো লেখার ওপরেই। চাবি আর মান দুটোই মেলানো হচ্ছে, কেবল ক্রম নয়।
        $this->assertEquals([['kind' => 'sr', 'code' => 'C-SR-12']], $this->heard()[0]['data']['waiting']);
        $this->assertSame('ভুল SR', $this->heard()[3]['data']['reason']);
        $this->assertSame($key->id, (int) WebhookSend::query()->value('api_key_id'));
    }

    public function test_the_decision_is_told_to_the_software_that_sent_the_entry(): void
    {
        [, $token] = $this->key();
        $this->send($token, $this->sale(), 'city-0004')->assertCreated();
        $entry = Entry::query()->firstOrFail();

        app(EntryService::class)->decide($entry, $this->owner, 'returned', 'দর ভুল');

        $last = collect($this->heard())->last();
        $this->assertSame('entry.decided', $last['event']);
        $this->assertSame('returned', $last['data']['entry']['status']);
        $this->assertSame('দর ভুল', $last['data']['note']);
    }

    public function test_no_address_no_news(): void
    {
        [, $token] = $this->key(null);
        $this->send($token, $this->sale(), 'city-0005')->assertCreated();

        Http::assertNothingSent();
        $this->assertSame(0, WebhookSend::query()->count());
    }

    public function test_an_inner_address_is_refused_on_the_form_and_never_called_later(): void
    {
        PublicAddress::$resolver = fn (string $host): array => ['10.0.0.5'];
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'X', 'kind' => 'api', 'scopes' => ['read'], 'webhook_url' => 'https://inside.example/hook'])
            ->assertSessionHasErrors('webhook_url');
        $this->assertFalse(PublicAddress::ok('https://127.0.0.1/hook'));
        $this->assertFalse(PublicAddress::ok('https://169.254.169.254/latest'));
        $this->assertFalse(PublicAddress::ok('http://erp.city.example/hook'), '⛔ https ছাড়া ঠিকানা চলল');
        $this->assertFalse(PublicAddress::ok('https://user:pass@erp.city.example/hook'));

        // ⓘ সংরক্ষণের সময় সাধারণ ঠিকানা, পাঠানোর আগে নাম বদলে ভেতরে (DNS rebinding)
        PublicAddress::$resolver = fn (string $host): array => ['93.184.216.34'];
        [, $token] = $this->key();
        PublicAddress::$resolver = fn (string $host): array => ['192.168.1.10'];
        $this->send($token, $this->sale(), 'city-0006')->assertCreated();

        Http::assertNothingSent();
        $this->assertSame('failed', WebhookSend::query()->firstOrFail()->status);
    }

    public function test_an_unreachable_server_is_kept_in_the_book_not_counted_as_sent(): void
    {
        $this->hookStatus = 503;
        [, $token] = $this->key();
        $this->send($token, $this->sale(), 'city-0007')->assertCreated();

        $send = WebhookSend::query()->firstOrFail();
        $this->assertNotSame('sent', $send->status, '⛔ 503 পেয়েও "পৌঁছেছে"');
        $this->assertSame(503, $send->last_status);
        $this->assertSame(1, $send->attempts);
    }

    public function test_the_secret_is_kept_encrypted_and_shown_once(): void
    {
        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'City ERP', 'kind' => 'api', 'scopes' => ['read'], 'webhook_url' => self::HOOK])
            ->assertRedirect()->assertSessionHas('si_new_token', fn (array $t) => str_starts_with((string) $t['webhook_secret'], 'whsec_'));

        $key = ApiKey::query()->latest('id')->firstOrFail();
        $raw = (string) \Illuminate\Support\Facades\DB::table('si_api_keys')->where('id', $key->id)->value('webhook_secret');
        $this->assertStringNotContainsString('whsec_', $raw, '⛔ সইয়ের চাবি খোলা লেখায় রাখা');
        $this->assertArrayNotHasKey('webhook_secret', $key->toArray(), '⛔ সইয়ের চাবি JSON-এ বেরোয়');
    }
}
