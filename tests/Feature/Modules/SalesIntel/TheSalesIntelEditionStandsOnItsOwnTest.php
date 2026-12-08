<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Licence\LicenceReader;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ "শুধু সেলস ইন্টেলিজেন্স" সংস্করণ নিজের পায়ে দাঁড়ায় — পরিকল্পনার কাজ ১১-এর আগে (মালিক, ৭ ডিসেম্বর ২০২৬: "শেষে যেন সফটওয়্যারটা আলাদা করা যায়")।
 *
 * ⛔ যা পাহারা দেয়:
 * - লাইসেন্সে কেবল সেলস ইন্টেলিজেন্স থাকলে তার প্রতিটা পাতা (প্যারামিটার ছাড়া GET) খোলে — বিক্রি/মজুদ বন্ধ থাকায় কোনো পাতা ভাঙে না।
 * - নতুন পণ্য তোলা যায় সেলস ইন্টেলিজেন্সের আমদানি থেকেই (কাজ ১৩) — মজুদের মেনু বন্ধ থাকলেও।
 */
final class TheSalesIntelEditionStandsOnItsOwnTest extends TestCase
{
    use RefreshDatabase;

    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Storage::fake('local');

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        config(['abos.licence.public_key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'abos.licence.enforced' => true]);

        $claims = (string) json_encode(['edition' => 'sales_intel', 'buyer' => 'পরীক্ষার ক্রেতা', 'issued_to' => 'test.abos', 'companies' => 0],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        File::put(storage_path('app/'.LicenceReader::PATH), (string) json_encode([
            'claims' => $claims, 'signature' => base64_encode(sodium_crypto_sign_detached($claims, $this->secretKey)),
        ]));
        app(LicenceReader::class)->forget();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    protected function tearDown(): void
    {
        File::delete(storage_path('app/'.LicenceReader::PATH));

        parent::tearDown();
    }

    public function test_every_sales_intel_page_opens_with_only_its_own_licence(): void
    {
        $this->get(route('inventory.product.index'))->assertNotFound();

        $pages = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $r): bool => str_starts_with((string) $r->getName(), 'sales_intel.') && in_array('GET', $r->methods(), true)
                && ! str_contains($r->uri(), '{') && ! str_contains((string) $r->getName(), 'template') && ! str_contains((string) $r->getName(), 'export'));
        $this->assertGreaterThan(10, $pages->count(), 'সেলস ইন্টেলিজেন্সের পাতা খুঁজে পাওয়া যায়নি');

        $broken = [];
        foreach ($pages as $r) {
            $status = $this->get('/'.ltrim($r->uri(), '/'))->getStatusCode();
            if ($status >= 400 && $status !== 403) {
                $broken[] = $r->getName().' → '.$status;
            }
        }
        $this->assertSame([], $broken, '⛔ শুধু সেলস ইন্টেলিজেন্সের লাইসেন্সে এই পাতাগুলো ভাঙল');
    }

    public function test_new_products_come_in_through_sales_intel_while_inventory_is_closed(): void
    {
        $this->get(route('sales_intel.connect.import', ['kind' => 'products']))->assertOk()
            ->assertSee(__('sales_intel::import.kind.products'));

        $file = UploadedFile::fake()->createWithContent('products.csv', "\u{FEFF}"
            ."code,name_en,name_bn,barcode,brand,category,unit,tax,purchase_price,sale_price,reorder_level\n"
            ."SI-ED-1,Orange Drink 250ml,কমলার পানীয়,,,,PCS,,18,22,\n");
        $this->post(route('sales_intel.connect.import.check'), ['kind' => 'products', 'file' => $file])->assertSessionHasNoErrors();
        $this->post(route('sales_intel.connect.import.store'), ['token' => session('si_import')['token']])->assertSessionHasNoErrors();

        $this->assertTrue(Product::query()->where('code', 'SI-ED-1')->exists(), '⛔ আলাদা সংস্করণে নতুন পণ্য তোলার পথ নেই');

        // ⓘ পণ্যের দরের পাতায় "মজুদে খুলুন" বন্ধ দরজায় নেয় না
        $product = Product::query()->where('code', 'SI-ED-1')->firstOrFail();
        $this->get(route('sales_intel.products.edit', $product))->assertOk()
            ->assertDontSee(route('inventory.product.show', $product), false);
    }
}
