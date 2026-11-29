<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Services\SalePriceBook;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * দামের খাতার পাঁচটা সাজানো — প্রতিটা নিজের কলাম ধরে, নিজের দিকে।
 *
 * ⓘ Infection (২৯ নভেম্বর ২০২৬, release 1.3.31): [[SalePriceBook::list()]]-এর সাজানোর তালিকা থেকে যেকোনো কলাম বা
 * পুরো একটা সাজানো মুছে দিলেও কোনো পরীক্ষা লাল হয়নি — ৫টা মিউট্যান্ট বেঁচে গিয়েছিল। এই পরীক্ষা প্রতিটাকে ধরে।
 */
final class ThePriceBookSortsEveryWayItSaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        // ⓘ তিনটা পণ্য, তিন কলামে তিন আলাদা ক্রম — নাম, কোড আর দাম একে অন্যের সাথে মেলে না
        $base = Product::query()->active()->orderBy('id')->firstOrFail();
        foreach ([
            ['ZSORT-B', 'Zsort Mango', '300'],
            ['ZSORT-C', 'Zsort Apple', '100'],
            ['ZSORT-A', 'Zsort Cherry', '200'],
        ] as [$code, $name, $price]) {
            $copy = $base->replicate(['public_id']);
            $copy->forceFill(['code' => $code, 'name_en' => $name, 'name_bn' => $name, 'barcode' => null, 'sale_price' => $price, 'is_active' => true])->save();
        }
    }

    /** @return list<string> */
    private function codes(string $sort): array
    {
        $codes = [];
        foreach (app(SalePriceBook::class)->list('Zsort', null, $sort)->items() as $product) {
            /** @var Product $product */
            $codes[] = (string) $product->code;
        }

        return $codes;
    }

    public function test_each_sort_orders_by_its_own_column_and_direction(): void
    {
        $this->assertSame(['ZSORT-C', 'ZSORT-A', 'ZSORT-B'], $this->codes('name_az'), 'নাম ক→হ: Apple, Cherry, Mango');
        $this->assertSame(['ZSORT-B', 'ZSORT-A', 'ZSORT-C'], $this->codes('name_za'), 'নাম হ→ক: Mango, Cherry, Apple');
        $this->assertSame(['ZSORT-A', 'ZSORT-B', 'ZSORT-C'], $this->codes('code'), 'কোড ধরে');
        $this->assertSame(['ZSORT-B', 'ZSORT-A', 'ZSORT-C'], $this->codes('amount_high'), 'দাম বেশি থেকে: 300, 200, 100');
        $this->assertSame(['ZSORT-C', 'ZSORT-A', 'ZSORT-B'], $this->codes('amount_low'), 'দাম কম থেকে: 100, 200, 300');
    }
}
