<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\PageRedirect;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১০ — দোকানে পণ্য আর পণ্যের পাতা এক CSV-তে।
 * ⛔ সব-না-কিছুই-না: একটা ভুল সারিতে কিছুই বদলায় না; অচেনা দোকান/পণ্য, একই জোড়া দুবার, অন্যের ঠিকানা — ফেরানো;
 *    চাবি ছাড়া ঢোকা নয়; নামানো ফাইলে সূত্র-শুরুর ঘরে `'`।
 */
final class ShopListingsComeInFromOneCsvAllOrNothingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_csv_lists_products_and_writes_pages_or_changes_nothing(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $biscuit = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $shop = Storefront::query()->create(['code' => 'WEBCSV', 'name_en' => 'Web CSV', 'branch_id' => $branch->id,
            'status' => StorefrontStatus::DRAFT, 'default_locale' => 'en', 'currency' => 'BDT']);
        // ⓘ বিস্কুট আগেই আছে, প্রকাশিত, পুরনো পাতাসহ
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $biscuit->id, 'published' => true]);
        ProductPage::query()->create(['company_id' => $company->id, 'product_id' => $biscuit->id, 'slug' => 'old-biscuit', 'title_en' => 'Old Biscuit']);

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $this->get(route('commerce.listing.import'))->assertOk();

        $csv = fn (string $body) => UploadedFile::fake()->createWithContent('list.csv', "\u{FEFF}".$body);
        $head = "shop_code,product_code,published,slug,title_en\n";

        // ⛔ একটা ভুল সারি — কিছুই বদলায় না
        $bad = $head."WEBCSV,{$tea->code},1,premium-tea,Premium Tea\nWEBCSV,NO-SUCH-CODE,1,,\nNOSHOP,{$tea->code},,,\n";
        $this->from(route('commerce.listing.import'))->post(route('commerce.listing.import.run'), ['file' => $csv($bad)])->assertSessionHasErrors('file');
        $this->assertSame(1, StorefrontProduct::query()->where('storefront_id', $shop->id)->count(), 'ভুল ফাইলে কিছুই বদলাল');
        $this->assertNull(ProductPage::query()->where('product_id', $tea->id)->first());

        // ⛔ একই জোড়া দুবার, আর অন্য পণ্যের ঠিকানা
        $this->post(route('commerce.listing.import.run'), ['file' => $csv($head."WEBCSV,{$tea->code},1,,\nwebcsv,{$tea->code},0,,\n")])->assertSessionHasErrors('file');
        $this->post(route('commerce.listing.import.run'), ['file' => $csv($head."WEBCSV,{$tea->code},1,old-biscuit,Tea\n")])->assertSessionHasErrors('file');

        // ⓘ ঠিক ফাইল: চা নতুন (প্রকাশিত, পাতাসহ), বিস্কুট লুকানো আর পাতার নতুন ঠিকানা (পুরনোটা 301)
        $good = $head."WEBCSV,{$tea->code},,premium-tea,Premium Tea\nWEBCSV,{$biscuit->code},0,cosmos-biscuit,\n";
        $this->post(route('commerce.listing.import.run'), ['file' => $csv($good)])->assertSessionHasNoErrors()
            ->assertRedirect(route('commerce.listing.import'));

        $this->assertTrue((bool) StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $tea->id)->value('published'));
        $this->assertFalse((bool) StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $biscuit->id)->value('published'));
        $this->assertSame('premium-tea', ProductPage::query()->where('product_id', $tea->id)->value('slug'));
        $biscuitPage = ProductPage::query()->where('product_id', $biscuit->id)->sole();
        $this->assertSame('cosmos-biscuit', $biscuitPage->slug);
        $this->assertSame('Old Biscuit', $biscuitPage->title_en, 'খালি ঘরে আগের লেখা থাকে');
        $this->assertSame((int) $biscuit->id, (int) PageRedirect::query()->where('from_slug', 'old-biscuit')->value('product_id'));

        // ⓘ নামানো তালিকা একই কলামে; সূত্র-শুরুর ঘরে '
        $biscuitPage->forceFill(['title_en' => '=HYPERLINK("x")'])->save();
        $file = $this->get(route('commerce.listing.import.template'))->assertOk()->streamedContent();
        $this->assertStringContainsString('shop_code,product_code,published,slug', $file);
        $this->assertStringContainsString('WEBCSV,'.$tea->code.',1,premium-tea', $file);
        $this->assertStringContainsString("'=HYPERLINK", $file);
    }

    public function test_without_the_listing_key_nothing_is_uploaded(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $stranger = User::factory()->create();
        $stranger->companies()->attach($company->id, ['is_active' => true]);
        $this->actingAs($stranger)->get(route('commerce.listing.import'))->assertForbidden();
        $this->post(route('commerce.listing.import.run'), ['file' => UploadedFile::fake()->createWithContent('a.csv', "shop_code,product_code\nX,Y\n")])
            ->assertForbidden();
    }
}
