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
use App\Modules\SalesIntel\Services\Connect\SalesFile;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ বিক্রয়ের ফাইল — পরিকল্পনার গ-৬ (মালিক, ৭ ডিসেম্বর ২০২৬): "আমাদের খালি ছাঁচ, অথবা তাদের নিজের Excel একবার কলাম মিলিয়ে"।
 *
 * ⛔ যা পাহারা দেয়:
 * - একই দিন + ডিস্ট্রিবিউটর + SR + দোকানের সারিগুলো একটা এন্ট্রি; টাকা সার্ভারে (পরিমাণ × আমাদের দর)।
 * - "দেখে নিন"-এ কিছু বসে না; "আনুন"-এ সব একসাথে; একই ফাইল দুবার ঢোকে না।
 * - অচেনা পণ্যের কোড = অপেক্ষার এন্ট্রি (API-র মতো), ভুল তারিখ = থামবে, আর তখন কিছুই ঢোকে না।
 * - ডিপোর নিজের কলাম একবার মেলালে সংযোগে মনে থাকে — পরের ফাইলে আর জিজ্ঞেস নয়।
 */
final class ASalesFileLandsLikeTheApiTest extends TestCase
{
    use RefreshDatabase;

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
        [$this->key] = ApiKey::issue(['name' => 'Rahman daily file', 'kind' => 'api', 'scopes' => ['secondary']], $this->owner->id);
    }

    private function upload(string $csv, string $name = 'sales.csv'): TestResponse
    {
        return $this->post(route('sales_intel.connect.sales_file.check'), [
            'key' => $this->key->id, 'kind' => 'secondary', 'file' => UploadedFile::fake()->createWithContent($name, $csv),
        ]);
    }

    private function bring(): TestResponse
    {
        return $this->post(route('sales_intel.connect.sales_file.store'), ['token' => session('si_sales_file')['token']]);
    }

    public function test_rows_of_one_day_make_one_entry_and_the_same_file_never_lands_twice(): void
    {
        $p = $this->product->code;
        $other = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->whereKeyNot($this->product->id)->orderBy('id')->firstOrFail();
        $today = now()->toDateString();
        $yesterday = now()->subDay()->format('d/m/Y');
        $csv = "\u{FEFF}date,distributor,sr,outlet,product,qty,qty_free,qty_returned,rate\n"
            ."{$today},D-0217,,,{$p},10,,,\n"
            ."{$today},D-0217,,,{$other->code},\"1,000\",,,\n"
            ."{$yesterday},D-0217,,,{$p},4,,,\n";

        $this->upload($csv)->assertRedirect(route('sales_intel.connect.sales_file'));
        $state = session('si_sales_file');
        $this->assertSame([], $state['missing'], 'আমাদের ছাঁচের কলাম নিজে চেনা হলো না');
        $this->assertSame(['ready' => 2, 'waiting' => 0, 'stop' => 0], $state['counts'], 'দুই দিন = দুই এন্ট্রি');
        $this->assertSame(3, $state['rows']);
        $this->assertSame(0, Entry::query()->count(), '⛔ "দেখে নিন"-এ এন্ট্রি বসে গেল');

        $this->bring()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, Entry::query()->count());
        $big = Entry::query()->whereDate('entry_date', $today)->firstOrFail();
        $want = bcadd(bcmul('10', (string) $this->product->sale_price, 2), bcmul('1000', (string) $other->sale_price, 2), 2);
        $this->assertSame($want, bcadd((string) $big->net_amount, '0', 2), '⛔ টাকা সার্ভারে হয়নি — পরিমাণ × আমাদের দর (১,০০০-এর কমাসহ)');
        $this->assertStringStartsWith('file:', (string) $big->reference);

        // একই ফাইল আবার
        $this->upload($csv)->assertRedirect();
        $this->bring()->assertSessionHasErrors('file');
        $this->assertSame(2, Entry::query()->count(), '⛔ একই ফাইল দুবার ঢুকল');
    }

    public function test_an_unknown_code_waits_and_a_bad_row_stops_the_whole_file(): void
    {
        $p = $this->product->code;
        $today = now()->toDateString();

        $this->upload("date,distributor,product,qty\n{$today},D-0217,CITY-P-9,3\n{$today},D-0217,{$p},2\n31/02/2026,D-0217,{$p},1\n");
        $state = session('si_sales_file');
        $this->assertSame(['ready' => 0, 'waiting' => 1, 'stop' => 1], $state['counts']);
        $this->assertSame('stop', $state['entries'][0]['will'], 'থামবে আগে দেখানো হয়নি');
        $this->bring()->assertStatus(409);
        $this->assertSame(0, Entry::query()->count() + WaitingEntry::query()->count(), '⛔ ভুল ফাইলের কিছু বসে গেল');

        $this->upload("date,distributor,product,qty\n{$today},D-0217,CITY-P-9,3\n{$today},D-0217,{$p},2\n", 'fixed.csv');
        $this->assertSame(['ready' => 0, 'waiting' => 1, 'stop' => 0], session('si_sales_file')['counts'],
            'একই দিনের দুই সারি এক এন্ট্রি — একটা অচেনা কোডে পুরোটা অপেক্ষায়');
        $this->bring()->assertSessionHasNoErrors();
        $this->assertSame(0, Entry::query()->count(), '⛔ অর্ধেক এন্ট্রি ঢুকল');
        $this->assertSame(1, WaitingEntry::query()->where('api_key_id', $this->key->id)->where('status', 'waiting')->count());
    }

    public function test_the_depots_own_columns_are_matched_once_and_remembered(): void
    {
        $p = $this->product->code;
        $today = now()->toDateString();
        // ⓘ চারটা নামই আমাদের চেনা তালিকার বাইরে ("Item" চেনা — SalesFile::ALIASES-এ পণ্যের নাম; তাই "Maal")
        $csv = "Tarikh,Depot No,Maal,Pcs\n{$today},D-0217,{$p},5\n";

        $this->upload($csv);
        $this->assertEqualsCanonicalizing(['date', 'distributor', 'product', 'qty'], session('si_sales_file')['missing']);

        $this->post(route('sales_intel.connect.sales_file.columns'), ['map' => [
            'date' => 'Tarikh', 'distributor' => 'Depot No', 'product' => 'Maal', 'qty' => 'Pcs',
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['ready' => 1, 'waiting' => 0, 'stop' => 0], session('si_sales_file')['counts']);
        $this->assertSame('Pcs', $this->key->fresh()->file_columns['qty']);

        // পরের দিনের ফাইল — আর জিজ্ঞেস নয়
        $this->post(route('sales_intel.connect.sales_file.reset'));
        $this->upload("Tarikh,Depot No,Maal,Pcs\n{$today},D-0217,{$p},6\n", 'next.csv');
        $this->assertSame([], session('si_sales_file')['missing'], '⛔ মেলানো কলাম মনে থাকল না');
    }

    public function test_dates_and_numbers_are_read_strictly(): void
    {
        $this->assertSame('2026-12-07', SalesFile::date('07/12/2026'));
        $this->assertSame('2026-12-07', SalesFile::date('7/12/2026'));
        $this->assertSame('2026-12-07', SalesFile::date('2026-12-07'));
        $this->assertSame('2026-12-07', SalesFile::date('46363'), 'Excel-এর দিনের সংখ্যা');
        $this->assertNull(SalesFile::date('31/02/2026'), '⛔ ৩১ ফেব্রুয়ারি পরের মাসে গড়িয়ে গেল');
        $this->assertNull(SalesFile::date('12/31/2026'), '⛔ মাস-দিন উল্টো লেখা মেনে নেওয়া হলো');
        $this->assertSame('1000', SalesFile::number('1,000'));
        $this->assertNull(SalesFile::number('-3'));
        $this->assertNull(SalesFile::number('ten'));
        $this->assertSame('2.5', SalesFile::number('2.5'));
        $this->assertNull(SalesFile::number('1e3'), '⛔ 1e3 পড়ে ১০০০ ধরা হল — Excel-এর ভুল লেখা চুপচাপ বড় সংখ্যা হয়');
    }

    public function test_a_person_without_entry_rights_cannot_open_it(): void
    {
        $stranger = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger)->get(route('sales_intel.connect.sales_file'))->assertForbidden();
    }
}
