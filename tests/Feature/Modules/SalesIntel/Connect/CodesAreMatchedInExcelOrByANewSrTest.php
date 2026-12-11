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
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\CodeSheet;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ কোড Excel-এ মেলানো আর "নতুন SR বানান" — নমুনা v6-এর পর্দা ২৫ (১০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - নামানো শিটে প্রতিটা কোড, প্রস্তাব থাকলে our_code আগেই বসানো।
 * - ভরা শিট তুললে মেলায়, আর অপেক্ষার এন্ট্রি নিজে ঢোকে; ফাঁকা সারি ছোঁয় না।
 * - একটা ভুল সারি (অচেনা তাদের কোড, আমাদের অচেনা কোড, মেলানো বদলানো) — কিছুই বসে না।
 * - মাথার সারিতে their_code/our_code না থাকলে ফেরে।
 * - "নতুন SR বানান": তাদের নাম-ফোন বসানো ফর্ম; রাখলে নতুন SR, কোড মেলানো, অপেক্ষার এন্ট্রি ঢোকে; SR ছাড়া অন্য পদে মেলানো হয় না।
 */
final class CodesAreMatchedInExcelOrByANewSrTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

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
        Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $this->rafiq = TeamMember::query()->create(['code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'phone' => '01711-450921', 'position' => 'sr']);
        TeamMember::query()->create(['code' => 'SR-0187', 'name' => 'সুজন মিয়া', 'position' => 'sr']);

        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
    }

    /** @return array{0: ApiKey, 1: string} */
    private function key(): array
    {
        return ApiKey::issue(['name' => 'City Distribution', 'kind' => 'api', 'scopes' => ['read', 'secondary']], $this->owner->id);
    }

    private function sale(string $token, string $sr, string $idem, array $hints = []): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $idem])->postJson('/api/v1/sales-intel/ext/entries', $hints + [
            'kind' => 'secondary', 'entry_date' => now()->toDateString(), 'distributor' => 'D-0217', 'sr' => $sr,
            'lines' => [['product' => $this->product->code, 'qty' => 4]],
        ]);
    }

    private function upload(ApiKey $key, string $csv): TestResponse
    {
        return $this->post(route('sales_intel.connect.codes.sheet.upload', $key), [
            'kind' => 'sr', 'file' => UploadedFile::fake()->createWithContent('codes.csv', $csv),
        ]);
    }

    /**
     * ⛔ পণ্যের ট্যাব খোলে, আর বাছার তালিকায় "কোড · নাম" — পণ্যের নাম কলামে নয়, `name()` মেথডে, আর আগে পাতাটা ৫০০ দিত
     *   (ডেমো gate, ১০ ডিসেম্বর ২০২৬: "Product::name must return a relationship instance")।
     */
    public function test_the_product_tab_opens_and_names_each_product(): void
    {
        [$key] = $this->key();

        $this->get(route('sales_intel.connect.codes', ['key' => $key->id, 'tab' => 'product']))->assertOk();

        // ⓘ তালিকা আঁকা হয় কেবল অচেনা কোডের সারিতে — নামের নিয়মটা তাই সরাসরি: কলাম নেই, তাই মডেলের নিজের name()
        $nameOf = new \ReflectionMethod(\App\Modules\SalesIntel\Http\Controllers\Connect\CodeMapController::class, 'nameOf');
        $this->assertSame($this->product->name(), $nameOf->invoke(null, $this->product), '⛔ পণ্যের নাম "কোড · নাম"-এ আসে না');
        $this->assertNotSame('', $this->product->name(), 'দাবি অন্ধ — পণ্যের নাম খালি');
    }

    public function test_the_sheet_lists_every_code_with_the_suggestion_filled_in(): void
    {
        [$key, $token] = $this->key();
        $this->sale($token, 'C-SR-12', 'a-000001', ['sr_name' => 'Md. Rafiqul', 'sr_phone' => '+880 1711 450921'])->assertStatus(202);
        $this->sale($token, 'C-SR-31', 'a-000002', ['sr_name' => 'Sujon'])->assertStatus(202);

        $csv = app(CodeSheet::class)->export($key, 'sr');
        $this->assertStringStartsWith("\xEF\xBB\xBF".implode(',', CodeSheet::HEADER), $csv);
        $this->assertStringContainsString('C-SR-12,"Md. Rafiqul","+880 1711 450921",SR-0142', $csv, '⛔ ফোনের প্রস্তাব শিটে বসেনি');
        $this->assertStringContainsString('C-SR-31,Sujon,,', $csv);

        $this->get(route('sales_intel.connect.codes.sheet', ['key' => $key->id, 'kind' => 'sr']))->assertOk()->assertDownload();
    }

    public function test_a_filled_sheet_matches_and_the_waiting_entries_land(): void
    {
        [$key, $token] = $this->key();
        $this->sale($token, 'C-SR-12', 'b-000001')->assertStatus(202);
        $this->sale($token, 'C-SR-31', 'b-000002')->assertStatus(202);
        $this->sale($token, 'C-SR-77', 'b-000003')->assertStatus(202);

        $this->upload($key, "their_code,their_name,their_phone,our_code\nC-SR-12,,,SR-0142\nC-SR-31,,,SR-0187\nC-SR-77,,,\n")
            ->assertRedirect()->assertSessionHas('saved');

        $this->assertSame($this->rafiq->id, (int) CodeMap::query()->where('their_code', 'C-SR-12')->value('our_id'));
        $this->assertNull(CodeMap::query()->where('their_code', 'C-SR-77')->value('our_id'), '⛔ ফাঁকা সারিতে হাত দেওয়া হলো');
        $this->assertSame(2, Entry::query()->count(), '⛔ মেলানোর পরে অপেক্ষার এন্ট্রি ঢোকেনি');
    }

    public function test_one_wrong_row_and_nothing_is_saved(): void
    {
        [$key, $token] = $this->key();
        $this->sale($token, 'C-SR-12', 'c-000001')->assertStatus(202);
        $this->sale($token, 'C-SR-31', 'c-000002')->assertStatus(202);

        $this->upload($key, "their_code,our_code\nC-SR-12,SR-0142\nC-SR-31,SR-9999\n")->assertSessionHasErrors('file');
        $this->upload($key, "their_code,our_code\nC-SR-12,SR-0142\nNOT-THEIRS,SR-0187\n")->assertSessionHasErrors('file');
        $this->upload($key, "code,ours\nC-SR-12,SR-0142\n")->assertSessionHasErrors('file');
        $this->assertSame(0, CodeMap::query()->whereNotNull('our_id')->count(), '⛔ ভুল সারি থাকতেও কিছু মেলানো হলো');
        $this->assertSame(0, Entry::query()->count());

        // ⛔ মেলানো বদলায় না
        $this->upload($key, "their_code,our_code\nC-SR-12,SR-0142\n")->assertSessionHasNoErrors();
        $this->upload($key, "their_code,our_code\nC-SR-12,SR-0187\n")->assertSessionHasErrors('file');
        $this->upload($key, "their_code,our_code\nC-SR-12,SR-0142\n")->assertSessionHasNoErrors();
        $this->assertSame($this->rafiq->id, (int) CodeMap::query()->where('their_code', 'C-SR-12')->value('our_id'));
    }

    public function test_a_new_sr_from_the_code_page_is_saved_matched_and_the_entry_lands(): void
    {
        [$key, $token] = $this->key();
        $this->sale($token, 'C-SR-64', 'd-000001', ['sr_name' => 'Abdul Karim', 'sr_phone' => '01912-334455'])->assertStatus(202);
        $row = CodeMap::query()->where('their_code', 'C-SR-64')->firstOrFail();

        $this->get(route('sales_intel.team.create', ['code_map' => $row->id]))->assertOk()
            ->assertSee('Abdul Karim')->assertSee('01912-334455')->assertSee('C-SR-64');

        $this->post(route('sales_intel.team.store'), ['code_map' => $row->id, 'code' => 'SR-0203', 'name' => 'আব্দুল করিম', 'phone' => '01912-334455',
            'position' => 'sr', 'is_active' => '1'])->assertRedirect(route('sales_intel.connect.codes', ['key' => $key->id, 'tab' => 'sr']));

        $karim = TeamMember::query()->where('code', 'SR-0203')->firstOrFail();
        $this->assertSame($karim->id, (int) $row->fresh()->our_id, '⛔ নতুন SR রাখা হলো কিন্তু কোডে মেলানো হলো না');
        $this->assertSame(1, Entry::query()->count(), '⛔ মেলানোর পরে অপেক্ষার এন্ট্রি ঢোকেনি');
    }

    public function test_a_new_person_of_another_position_is_not_matched_to_an_sr_code(): void
    {
        [, $token] = $this->key();
        $this->sale($token, 'C-SR-65', 'e-000001')->assertStatus(202);
        $row = CodeMap::query()->where('their_code', 'C-SR-65')->firstOrFail();

        $this->post(route('sales_intel.team.store'), ['code_map' => $row->id, 'code' => 'AM-0009', 'name' => 'করিম', 'position' => 'am', 'is_active' => '1'])
            ->assertSessionHasErrors('position');
        $this->assertNull($row->fresh()->our_id);
        $this->assertFalse(TeamMember::query()->where('code', 'AM-0009')->exists(), '⛔ মেলানো ফিরল, কিন্তু মানুষটা রয়ে গেল');
    }
}
