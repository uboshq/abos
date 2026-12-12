<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\OwnBarcode;
use App\Modules\Sales\Services\ScaleBarcode;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ দোকানের নিজের EAN-13 ([[OwnBarcode]]) — 12 Dec 2026, রিটেইল পরিকল্পনা অংশ ৬ (কোঅর্ডিনেটর, বিকল্প ক)।
 *
 * ⓘ GS1 General Specifications §1.4.4 (GS1 Prefix 040–049 = restricted circulation within a company)
 * আর §7.9.1 (standard check digit, mod-10)।
 */
class AShopGivesItsOwnProductsABarcodeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    /** §7.9.1 — GS1-এর নিজের উদাহরণ আর ওজনের পাঠকের সাথে মিল */
    public function test_the_check_digit_is_the_gs1_mod_10(): void
    {
        $this->assertSame(1, OwnBarcode::checkDigit('400638133393'), '⛔ GS1-এর উদাহরণ 4006381333931 মেলেনি।');
        $this->assertSame(0, OwnBarcode::checkDigit('000000000000'));
        $this->assertTrue(OwnBarcode::isValid('4006381333931'));
        $this->assertFalse(OwnBarcode::isValid('4006381333932'), '⛔ ভুল শেষ অঙ্ক পাস করল।');
        $this->assertFalse(OwnBarcode::isValid('400638133393'), '⛔ ১২ অঙ্ক পাস করল।');

        mt_srand(1212);
        for ($i = 0; $i < 200; $i++) {
            $twelve = str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT).str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
            $this->assertSame(ScaleBarcode::checkDigit($twelve), OwnBarcode::checkDigit($twelve), "⛔ {$twelve}: দুই পাঠক দুই রকম যাচাই অঙ্ক দিল।");
        }

        $this->expectException(\InvalidArgumentException::class);
        OwnBarcode::checkDigit('4006381333931');
    }

    public function test_products_without_a_barcode_get_consecutive_company_internal_numbers(): void
    {
        [$a, $b] = $this->twoBlank();
        $own = app(OwnBarcode::class);

        $first = $own->assign($a);
        $second = $own->assign($b);

        $this->assertSame('04'.'0000000001', substr($first, 0, 12), '⛔ প্রথম নম্বরটা 04-এর ঘরে ক্রমিক ১ নয়।');
        $this->assertSame('04'.'0000000002', substr($second, 0, 12), '⛔ দ্বিতীয়টা পরপর নয়।');
        $this->assertTrue(OwnBarcode::isValid($first) && OwnBarcode::isValid($second), '⛔ যাচাই অঙ্ক ভুল।');
        $this->assertSame($first, $a->fresh()->barcode, '⛔ নম্বরটা পণ্যে বসেনি।');
        $this->assertSame($second, $b->fresh()->barcode);
        $this->assertSame(2, (int) DB::table('inv_own_barcode_counters')->where('company_id', $this->company->id)->where('prefix', '04')->value('last_seq'));
    }

    public function test_a_barcode_already_on_a_product_is_never_changed(): void
    {
        $product = Product::query()->orderBy('id')->firstOrFail();
        $product->forceFill(['barcode' => '4006381333931'])->save(); // কারখানার (GS1-এর উদাহরণ) বারকোড
        $before = $product->fresh()->barcode;

        $this->assertSame($before, app(OwnBarcode::class)->assign($product), '⛔ থাকা বারকোডের জায়গায় নতুন নম্বর এল।');
        $this->assertSame($before, $product->fresh()->barcode, '⛔ পণ্যের বারকোড বদলে গেল।');
        $this->assertSame(0, (int) DB::table('inv_own_barcode_counters')->where('company_id', $this->company->id)->value('last_seq'), '⛔ কিছু না দিয়েও ক্রমিক খরচ হলো।');
    }

    public function test_a_number_already_used_by_another_product_or_carton_is_skipped(): void
    {
        [$a, $b] = $this->twoBlank();
        $one = '040000000001'.OwnBarcode::checkDigit('040000000001');
        $b->forceFill(['barcode' => $one])->save();

        $got = app(OwnBarcode::class)->assign($a);

        $this->assertNotSame($one, $got, '⛔ অন্যের নম্বর আবার দেওয়া হলো।');
        $this->assertSame('040000000002', substr($got, 0, 12));
    }

    public function test_assign_missing_fills_every_blank_and_nothing_else(): void
    {
        $this->twoBlank();
        $blank = Product::query()->where(fn ($q) => $q->whereNull('barcode')->orWhere('barcode', ''))->count();
        $kept = Product::query()->whereNotNull('barcode')->where('barcode', '<>', '')->pluck('barcode', 'id');

        $this->assertSame($blank, app(OwnBarcode::class)->assignMissing());
        $this->assertSame(0, Product::query()->where(fn ($q) => $q->whereNull('barcode')->orWhere('barcode', ''))->count(), '⛔ খালি রয়ে গেল।');
        foreach ($kept as $id => $code) {
            $this->assertSame($code, Product::query()->find($id)?->barcode, "⛔ পণ্য {$id}-এর আগের বারকোড বদলাল।");
        }
        $codes = Product::query()->pluck('barcode')->all();
        $this->assertSame(count($codes), count(array_unique($codes)), '⛔ একই নম্বর দুই পণ্যে।');
    }

    /** ⛔ ওজনের লেবেলের ঘরে কখনো নয় — দুই দিকের পাহারা */
    public function test_never_in_the_scale_labels_range(): void
    {
        $settings = app(SettingsService::class);
        [$a] = $this->twoBlank();
        $code = app(OwnBarcode::class)->assign($a);

        // ডিফল্ট ওজনের গড়ন (2 · 6 · weight · 3) নিজের নম্বরকে ওজন হিসেবে পড়ে না
        $this->assertNull(ScaleBarcode::parse($code, '2', 6, 'weight', 3), '⛔ নিজের বারকোড ওজনের লেবেল হিসেবে পড়া গেল।');
        $this->assertFalse(OwnBarcode::overlaps('04', '2'));
        $this->assertTrue(OwnBarcode::overlaps('04', '0'));
        $this->assertTrue(OwnBarcode::overlaps('041', '04'));
        $this->assertTrue(OwnBarcode::overlaps('04', '041'));
        $this->assertFalse(OwnBarcode::overlaps('04', ''), 'খালি ওজনের সংকেত = ওজন পড়া বন্ধ');

        $settings->set(OwnBarcode::SCALE_PREFIX, '0');
        try {
            app(OwnBarcode::class)->prefix();
            $this->fail('⛔ ওজনের "0" আর নিজের "04" একই ঘরে, তবু নম্বর দেওয়া চলল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('barcode', $e->errors());
        }
        $settings->set(OwnBarcode::SCALE_PREFIX, '2');

        foreach (['20', '29', '2', '05', '0', '4', '0400', 'ab'] as $bad) {
            $settings->set(OwnBarcode::PREFIX, $bad);
            try {
                app(OwnBarcode::class)->prefix();
                $this->fail("⛔ শুরু \"{$bad}\" নেওয়া হলো — কেবল 04 বা 040–049 চলে।");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $settings->set(OwnBarcode::PREFIX, '047');
        [, $b] = $this->twoBlank();
        $this->assertSame('047000000001', substr(app(OwnBarcode::class)->assign($b), 0, 12), '⛔ তিন অঙ্কের শুরুতে ক্রমিক ৯ অঙ্কের নয়।');
    }

    /** ⛔ অন্য কোম্পানির দেয়াল — গোনা আলাদা, পণ্য ছোঁয়া হয় না */
    public function test_another_companys_numbers_and_products_are_untouched(): void
    {
        [$a] = $this->twoBlank();
        app(OwnBarcode::class)->assign($a);

        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        $theirsBefore = CompanyContext::forCompany((int) $other->id,
            fn () => Product::query()->pluck('barcode', 'id')->all());

        app(OwnBarcode::class)->assignMissing();

        $theirsAfter = CompanyContext::forCompany((int) $other->id,
            fn () => Product::query()->pluck('barcode', 'id')->all());
        $this->assertSame($theirsBefore, $theirsAfter, '⛔ এই কোম্পানির নম্বর দেওয়ায় অন্য কোম্পানির পণ্য বদলাল।');
        $this->assertSame(0, DB::table('inv_own_barcode_counters')->where('company_id', $other->id)->count(), '⛔ অন্য কোম্পানির গোনার খাতায় সারি বসল।');

        // ওদের নিজের গোনা ১ থেকে — আমাদের ক্রমিক ওদের কাছে খরচ হয়নি (ওদের একটা খালি-বারকোডের পণ্য বানিয়ে)
        $theirs = CompanyContext::forCompany((int) $other->id, function () use ($a, $other): Product {
            $copy = $a->replicate();
            $copy->forceFill(['company_id' => $other->id, 'code' => 'FM-OWN-EAN-1', 'barcode' => null, 'public_id' => (string) Str::uuid()])->save();

            return $copy->fresh();
        });
        $this->assertSame((int) $other->id, (int) $theirs->company_id, 'প্রস্তুতিটাই ভুল — পণ্যটা অন্য কোম্পানির হয়নি।');
        $code = CompanyContext::forCompany((int) $other->id, fn () => app(OwnBarcode::class)->assign($theirs));
        $this->assertSame('040000000001', substr($code, 0, 12), '⛔ অন্য কোম্পানির ক্রমিক আমাদের গোনা থেকে চলল।');
        $this->assertSame((int) $other->id, (int) DB::table('inv_own_barcode_counters')->where('company_id', $other->id)->value('company_id'));
    }

    /** @return array{0: Product, 1: Product} দুইটা পণ্য, বারকোড খালি করে */
    private function twoBlank(): array
    {
        $products = Product::query()->whereNotNull('id')->orderBy('id')->take(2)->get();
        $this->assertCount(2, $products, 'প্রস্তুতিটাই ভুল — দুইটা পণ্য নেই।');
        $products->each(fn (Product $p) => $p->forceFill(['barcode' => null])->save());

        return [$products[0]->fresh(), $products[1]->fresh()];
    }
}
