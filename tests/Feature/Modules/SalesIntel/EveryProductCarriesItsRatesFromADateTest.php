<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\ProductPrice;
use App\Modules\SalesIntel\Services\ProductPrices;
use App\Modules\SalesIntel\Services\ProductRates;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ পণ্য ও SKU — নমুনা v4-এর পর্দা ১৪ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ তিন দর, কবে থেকে; দর বদলালে নতুন সারি, আগেরটা থাকে; Excel আনা সব-বা-কিছুই-না;
 *   এন্ট্রির দর এক নিয়মে ([[ProductRates]]): প্রাইমারি = ডিস্ট্রিবিউটর দর (DP), বাকি = দোকানের দর (TP), না থাকলে ইনভেন্টরির দর।
 */
final class EveryProductCarriesItsRatesFromADateTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Product $biscuit;

    private Product $noodles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-05 11:00:00');

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        [$this->biscuit, $this->noodles] = Product::query()->where('is_active', true)->orderBy('id')->take(2)->get()->all();
        $this->biscuit->forceFill(['sale_price' => '44.0000', 'purchase_price' => '39.0000'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_rate_of_a_day_is_the_newest_one_started_by_then_and_old_rates_stay(): void
    {
        $prices = app(ProductPrices::class);
        $prices->set($this->biscuit, ['company_rate' => '40', 'distributor_rate' => '42', 'outlet_rate' => '45', 'effective_from' => '2026-11-01'], $this->owner);
        $prices->set($this->biscuit, ['company_rate' => '41', 'distributor_rate' => '43.5', 'outlet_rate' => '46', 'effective_from' => '2026-12-10'], $this->owner);

        $today = $prices->current([(int) $this->biscuit->id])[$this->biscuit->id];
        $this->assertSame('42.0000', (string) $today->distributor_rate, '⛔ ভবিষ্যতের দর আজই চালু হলো।');
        $this->assertSame('43.5000', (string) $prices->current([(int) $this->biscuit->id], '2026-12-10')[$this->biscuit->id]->distributor_rate);
        $this->assertSame([], $prices->current([(int) $this->biscuit->id], '2026-10-31'), '⛔ দর শুরুর আগেই দর পাওয়া গেল।');
        $this->assertSame(2, ProductPrice::query()->where('product_id', $this->biscuit->id)->count(), '⛔ নতুন দরে আগের দর মুছে গেল।');

        // ⓘ একই দিনে আবার — সেই দিনের সারিটাই বদলায়, নতুন সারি নয়
        $prices->set($this->biscuit, ['distributor_rate' => '42.25', 'effective_from' => '2026-11-01'], $this->owner);
        $this->assertSame(2, ProductPrice::query()->where('product_id', $this->biscuit->id)->count(), '⛔ একই দিনের দর দুটো সারি হলো।');
        $same = $prices->current([(int) $this->biscuit->id])[$this->biscuit->id];
        $this->assertSame('42.2500', (string) $same->distributor_rate);
        $this->assertNull($same->company_rate, 'খালি রাখা দর খালিই থাকে।');
    }

    public function test_a_bad_rate_or_no_rate_or_a_bad_date_is_refused(): void
    {
        $prices = app(ProductPrices::class);
        foreach ([
            [['distributor_rate' => '-1', 'effective_from' => '2026-12-01'], 'distributor_rate'],
            [['distributor_rate' => '1.12345', 'effective_from' => '2026-12-01'], 'distributor_rate'],
            [['outlet_rate' => 'abc', 'effective_from' => '2026-12-01'], 'outlet_rate'],
            [['company_rate' => '', 'distributor_rate' => null, 'effective_from' => '2026-12-01'], 'company_rate'],
            [['distributor_rate' => '10', 'effective_from' => '2026-02-30'], 'effective_from'],
        ] as [$data, $field]) {
            try {
                $prices->set($this->biscuit, $data, $this->owner);
                $this->fail('⛔ ভুল দর বসে গেল: '.json_encode($data));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            }
        }
        $this->assertSame(0, ProductPrice::query()->count());

        // ⓘ কমা দিয়ে লেখা হাজার চলে
        $prices->set($this->biscuit, ['outlet_rate' => '1,250.5', 'effective_from' => '2026-12-01'], $this->owner);
        $this->assertSame('1250.5000', (string) ProductPrice::query()->sole()->outlet_rate);
    }

    public function test_the_excel_file_saves_all_rows_or_none_and_names_the_bad_row(): void
    {
        $prices = app(ProductPrices::class);
        $bad = [
            ['code', 'company', 'distributor', 'shop', 'from'],
            [$this->biscuit->code, '40', '42', '45', '2026-11-01'],
            ['NO-SUCH-CODE', '1', '2', '3', '2026-11-01'],
            [$this->noodles->code, '142', 'x', '160', '2026-11-01'],
        ];
        try {
            $prices->import($bad, $this->owner);
            $this->fail('⛔ ভুল সারিসহ ফাইল বসে গেল।');
        } catch (ValidationException $e) {
            $errors = implode(' | ', $e->errors()['file']);
            $this->assertStringContainsString('3', $errors);
            $this->assertStringContainsString('NO-SUCH-CODE', $errors);
            $this->assertStringContainsString('4', $errors);
        }
        $this->assertSame(0, ProductPrice::query()->count(), '⛔ ভুল ফাইলের ভালো সারিগুলো বসে গেল — সব-বা-কিছুই-না নয়।');

        try {
            $prices->import([[$this->biscuit->code, '40', '42', '45', '2026-11-01'], [$this->biscuit->code, '41', '43', '46', '2026-11-01']], $this->owner);
            $this->fail('⛔ একই পণ্যের একই দিনের দুই দর বসে গেল।');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($this->biscuit->code, implode(' ', $e->errors()['file']));
        }

        $this->assertSame(2, $prices->import([
            ['code', 'company', 'distributor', 'shop', 'from'],
            [$this->biscuit->code, '40', '42', '45', '2026-11-01'],
            [$this->noodles->code, '142', '150', '160', '2026-11-01'],
        ], $this->owner));
        $this->assertSame('150.0000', (string) $prices->current([(int) $this->noodles->id])[$this->noodles->id]->distributor_rate);
    }

    public function test_every_door_takes_dp_for_primary_and_tp_for_the_rest_and_falls_back_to_inventory(): void
    {
        $rates = app(ProductRates::class);
        // ⓘ দর না থাকলে — ইনভেন্টরির দর (প্রাইমারিতে কেনা, বাকিতে বেচা)
        $this->assertSame('39.0000', $rates->for('primary', $this->biscuit));
        $this->assertSame('44.0000', $rates->for('secondary', $this->biscuit));

        app(ProductPrices::class)->set($this->biscuit, ['company_rate' => '40', 'distributor_rate' => '42', 'outlet_rate' => '45', 'effective_from' => '2026-12-01'], $this->owner);
        $this->assertSame('42.0000', $rates->for('primary', $this->biscuit), '⛔ প্রাইমারি ডিস্ট্রিবিউটর দরে (DP) নয়।');
        foreach (['secondary', 'delivery', 'return'] as $kind) {
            $this->assertSame('45.0000', $rates->for($kind, $this->biscuit), "⛔ {$kind} দোকানের দরে (TP) নয়।");
        }
        // ⓘ এন্ট্রির তারিখের দর — দর শুরুর আগের এন্ট্রিতে ইনভেন্টরির দর
        $this->assertSame('44.0000', $rates->for('secondary', $this->biscuit, '2026-11-30'));

        // ⓘ ওয়েবের এন্ট্রি-ফর্মও একই দর প্রস্তাব করে
        $form = $this->get(route('sales_intel.entries.create', 'secondary'))->assertOk();
        $offered = collect($form->viewData('products'))->firstWhere('id', $this->biscuit->id);
        $this->assertSame('45.0000', $offered['rate'], '⛔ এন্ট্রি-ফর্ম দামের তালিকার দর নেয়নি।');
    }

    public function test_the_list_shows_the_rates_and_the_missing_and_closed_tabs_hold_the_right_products(): void
    {
        app(ProductPrices::class)->set($this->biscuit, ['company_rate' => '40', 'distributor_rate' => '42', 'outlet_rate' => '45', 'effective_from' => '2026-11-01'], $this->owner);
        app(ProductPrices::class)->set($this->noodles, ['company_rate' => '142', 'effective_from' => '2026-11-01'], $this->owner);
        $closed = Product::query()->where('is_active', true)->whereNotIn('id', [$this->biscuit->id, $this->noodles->id])->firstOrFail();
        $closed->forceFill(['is_active' => false])->save();

        $page = $this->get(route('sales_intel.products.index'))->assertOk();
        $ids = collect($page->viewData('rows')->items())->pluck('id');
        $this->assertTrue($ids->contains($this->biscuit->id));
        $this->assertFalse($ids->contains($closed->id), '⛔ বন্ধ পণ্য চালুর তালিকায়।');
        $this->assertSame('45.0000', (string) $page->viewData('prices')[$this->biscuit->id]->outlet_rate);

        $missing = collect($this->get(route('sales_intel.products.index', ['tab' => 'missing']))->assertOk()->viewData('rows')->items())->pluck('id');
        $this->assertTrue($missing->contains($this->noodles->id), '⛔ DP/TP ছাড়া পণ্য "দর বাকি"-তে নেই।');
        $this->assertFalse($missing->contains($this->biscuit->id), '⛔ দর বসানো পণ্য "দর বাকি"-তে।');

        $closedTab = collect($this->get(route('sales_intel.products.index', ['tab' => 'closed']))->assertOk()->viewData('rows')->items())->pluck('id');
        $this->assertTrue($closedTab->contains($closed->id));

        $this->get(route('sales_intel.products.edit', $this->biscuit))->assertOk()->assertSee('data-price-form', false);
    }

    public function test_a_viewer_reads_but_never_sets_a_rate(): void
    {
        $viewer = User::factory()->create(['current_company_id' => $this->company->id]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['sales_intel.view', 'sales_intel.master.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $viewer->givePermissionTo(['sales_intel.view', 'sales_intel.master.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer);

        $this->get(route('sales_intel.products.index'))->assertOk();
        $this->get(route('sales_intel.products.edit', $this->biscuit))->assertOk()->assertDontSee('data-price-form', false);
        $this->put(route('sales_intel.products.update', $this->biscuit), ['outlet_rate' => '1', 'effective_from' => '2026-12-01'])->assertForbidden();
        $this->post(route('sales_intel.products.import'), ['file' => UploadedFile::fake()->createWithContent('r.csv', "X,1,2,3,2026-12-01\n")])->assertForbidden();
        $this->assertSame(0, ProductPrice::query()->count());
    }

    public function test_the_import_screen_saves_a_file_through_the_page(): void
    {
        $csv = "code,company,distributor,shop,from\n{$this->biscuit->code},40,42,45,2026-11-01\n";
        $this->post(route('sales_intel.products.import'), ['file' => UploadedFile::fake()->createWithContent('rates.csv', $csv)])
            ->assertRedirect(route('sales_intel.products.index'))->assertSessionHasNoErrors();
        $this->assertSame(1, ProductPrice::query()->count());

        $this->put(route('sales_intel.products.update', $this->biscuit), ['outlet_rate' => '46', 'effective_from' => '2026-12-05'])
            ->assertRedirect(route('sales_intel.products.edit', $this->biscuit))->assertSessionHasNoErrors();
        $this->assertSame(2, ProductPrice::query()->count());
    }
}
