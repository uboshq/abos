<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\Connect\GoogleSheet;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ⭐ Google Sheet থেকে বিক্রয় — মালিক, ৭ ডিসেম্বর ২০২৬: "অনেকেই সফটওয়্যারে করতে পারবে না … তখন তারা গুগল শিটে দিয়ে দিবে …
 *   গুগল শিট থেকে তুমি ডাটা কানেক্ট করে নিতে পারে যাতে … এই ব্যবস্থাও রাখবা।"
 *
 * ⛔ যা পাহারা দেয়:
 * - কেবল docs.google.com-এর শিট; লিংক থেকে CSV-র ঠিকানা (gid-সহ); অন্য ঠিকানা ডাকা হয় না।
 * - টানলে এন্ট্রি ঢোকে (টাকা সার্ভারে); আবার টানলে একই এন্ট্রি দুবার নয়; নতুন সারি এলে কেবল সেটা।
 * - একটা ভুল সারি বাকিদের থামায় না (শিট দিনদিন বাড়ে); ঢোকার পরে শিটে বদলালে নিজে বদলায় না — "পরে বদলেছে"।
 * - শিট খোলা না থাকলে (Google-এর লগইন পাতা) কারণ লেখা থাকে, কিছু ঢোকে না।
 * - সম্মতি না থাকলে টানা হয় না।
 */
final class AGoogleSheetFeedsTheSalesTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit#gid=42';

    private User $owner;

    private Product $product;

    private ApiKey $key;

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
        Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);

        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
        [$this->key] = ApiKey::issue(['name' => 'Madina sheet', 'kind' => 'api', 'scopes' => ['secondary'], 'sheet_url' => self::LINK], $this->owner->id);
    }

    /** শিটে এখন যা লেখা — `null` মানে এখনো কোনো উত্তর বসানো হয়নি */
    private ?string $csv = null;

    /**
     * শিটের লেখা বসানো বা বদলানো। ⓘ `Http::fake` একবারই, উত্তরটা property থেকে — `Http::fake` দুবার ডাকলে প্রথম stub-টাই
     * আগে মেলে, তাই পরে বদলানো শিট কখনো পৌঁছাত না (Mac sidbg ১১ ডিসেম্বর ২০২৬: "নতুন দিনটা ঢোকেনি" 2 বনাম 3)।
     */
    private function sheet(string $csv): void
    {
        $first = $this->csv === null;
        $this->csv = $csv;
        if ($first) {
            Http::fake(['docs.google.com/*' => fn () => Http::response($this->csv, 200, ['Content-Type' => 'text/csv; charset=utf-8'])]);
        }
    }

    public function test_only_a_google_sheet_link_becomes_a_csv_address(): void
    {
        $this->assertSame('https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/export?format=csv&gid=42', GoogleSheet::csvUrl(self::LINK));
        $this->assertSame('https://docs.google.com/spreadsheets/d/e/2PACX-1vAbCdEfGhIjKlMnOpQrStUv/pub?output=csv',
            GoogleSheet::csvUrl('https://docs.google.com/spreadsheets/d/e/2PACX-1vAbCdEfGhIjKlMnOpQrStUv/pubhtml'));
        $this->assertNull(GoogleSheet::csvUrl('https://evil.example.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit'));
        $this->assertNull(GoogleSheet::csvUrl('http://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit'), '⛔ https ছাড়া');
        $this->assertNull(GoogleSheet::csvUrl('https://docs.google.com.evil.io/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit'));

        $this->post(route('sales_intel.connect.keys.store'), ['name' => 'x', 'kind' => 'api', 'scopes' => ['secondary'], 'sheet_url' => 'https://example.com/a.csv'])
            ->assertSessionHasErrors('sheet_url');
    }

    public function test_pulling_twice_lands_each_entry_once_and_a_new_row_lands_alone(): void
    {
        $p = $this->product->code;
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $this->sheet("date,distributor,product,qty\n{$yesterday},D-0217,{$p},4\n{$today},D-0217,{$p},6\n");

        $this->artisan('abos:sales-sheets')->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/export?format=csv'));
        $this->assertSame(2, Entry::query()->count());
        $this->assertSame(bcmul('6', (string) $this->product->sale_price, 2),
            bcadd((string) Entry::query()->whereDate('entry_date', $today)->value('net_amount'), '0', 2), '⛔ টাকা সার্ভারে হয়নি');

        $this->artisan('abos:sales-sheets')->assertSuccessful();
        $this->assertSame(2, Entry::query()->count(), '⛔ একই শিট আবার টানায় এন্ট্রি দুবার ঢুকল');

        // আজকের সারিতে পরে বদল, আর একটা নতুন দিন
        $older = now()->subDays(2)->toDateString();
        $this->sheet("date,distributor,product,qty\n{$yesterday},D-0217,{$p},4\n{$today},D-0217,{$p},9\n{$older},D-0217,{$p},1\n");
        $this->artisan('abos:sales-sheets')->assertSuccessful();
        $this->assertSame(3, Entry::query()->count(), 'নতুন দিনটা ঢোকেনি, বা বদলানোটা নতুন করে ঢুকল');
        $status = $this->key->fresh()->sheet_status;
        $this->assertSame(1, $status['landed']);
        $this->assertCount(1, $status['changed'], '⛔ ঢোকার পরে বদল চুপচাপ হারাল');
    }

    public function test_one_bad_row_does_not_stop_the_rest_and_an_unknown_code_waits(): void
    {
        $p = $this->product->code;
        $today = now()->toDateString();
        $this->sheet("date,distributor,product,qty\n31/02/2026,D-0217,{$p},1\n{$today},D-0217,{$p},2\n{$today},D-0300,CITY-P-9,3\n");

        $this->artisan('abos:sales-sheets')->assertSuccessful();
        $status = $this->key->fresh()->sheet_status;
        $this->assertSame(1, $status['landed']);
        $this->assertSame(1, $status['waiting']);
        $this->assertCount(1, $status['stopped']);
        $this->assertSame(2, $status['stopped'][0]['line']);
        $this->assertSame(1, WaitingEntry::query()->where('api_key_id', $this->key->id)->count());
    }

    public function test_a_closed_sheet_or_a_key_without_consent_pulls_nothing(): void
    {
        Http::fake(['docs.google.com/*' => Http::response('<html>Sign in</html>', 200, ['Content-Type' => 'text/html'])]);
        $this->artisan('abos:sales-sheets')->assertSuccessful();
        $this->assertSame(__('sales_intel::connect.sheet.not_open'), $this->key->fresh()->sheet_status['error']);
        $this->assertSame(0, Entry::query()->count());

        $this->key->forceFill(['consent' => 'pending'])->save();
        Http::fake();
        $this->artisan('abos:sales-sheets')->assertSuccessful();
        Http::assertNothingSent();
    }
}
