<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ProductGallery;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Services\ProductVariants;
use App\Modules\Inventory\Support\Imei;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\DeliveryOrderService;
use App\Modules\Sales\Services\DirectSaleService;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ একটা মডেল, তার রং, রং ধরে ছবি — 12 Dec 2026, মালিকের "ওকে" দেওয়া ক্রয় কাউন্টার (নমুনা পর্দা 2, 2খ, 2গ)।
 *
 * দাবি:
 * - "+ রং" একটা আলাদা পণ্য বানায়: মডেলের শ্রেণি, একক, সিরিয়াল ধরা আর দাম নিয়ে, নিজের কোড (মডেল-1) আর নামে ("… · নীল")।
 *   একই নাম দুইবার নয় (ছোট-বড় হাতের তফাত হলেও), রঙের রং নয়, ফিতার রং কেবল #rrggbb।
 * - ⛔ IMEI সেই রং-পণ্যের সাথেই বাঁধা: বিলে রং-প্রতি লাইন, পিসটা যে লাইনে, খাতায় তার পণ্য সেই রং।
 * - ছবি: প্রথমটা নিজে প্রধান, প্রতিটা ≤300 KB-তে নামে, একটা রঙে সর্বোচ্চ 8টা; প্রধানটা সরালে পরেরটা প্রধান; অন্য পণ্যের ছবি
 *   এই পণ্যের দরজায় চলে না।
 * - ⛔ রঙ-আছে মূল মডেল বিক্রির কাউন্টারে নয়: তালিকা আর স্ক্যানে আসে না, সার্ভার মডেলের লাইন ফিরিয়ে রং বাছতে বলে।
 * - কাউন্টার পাতা মডেল আর রং, ছবির সংখ্যা আর কার্টনের বারকোড (কয় পিস) পায়; রং যোগের দরজা পণ্য বানানোর চাবি চায়।
 */
final class AModelKeepsItsColoursTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $phone;

    private Product $base;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();

        // ⓘ নতুন মডেল, মজুদ ছাড়া — ডেমোর পণ্যগুলোর খোলা মজুদ আছে, আর মজুদ-থাকা পণ্যে রং বসে না (নিচের পরীক্ষা)
        $this->base = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('qc_required', false)->orderBy('id')->firstOrFail();
        $this->phone = app(ProductService::class)->create([
            'code' => 'PHN-A15', 'name_en' => 'Phone A15', 'name_bn' => 'ফোন A15',
            'brand_id' => $this->base->brand_id, 'category_id' => $this->base->category_id,
            'brand' => $this->base->getAttribute('brand'), 'category' => $this->base->getAttribute('category'),
            'unit_id' => $this->base->unit_id, 'tax_id' => null, 'track_batch' => false, 'qc_required' => false,
            'track_serial' => true, 'purchase_price' => '19800', 'sale_price' => '21900',
        ]);
    }

    public function test_a_colour_is_its_own_product_made_from_the_model(): void
    {
        $blue = app(ProductVariants::class)->addColour($this->phone, '  নীল ', '#2f5bd3');

        $this->assertNotSame($this->phone->id, $blue->id);
        $this->assertSame($this->phone->id, $blue->variant_of_id);
        $this->assertSame('নীল', $blue->variant_label, '⛔ রঙের নামের ফাঁকা জায়গা থেকে গেল।');
        $this->assertSame('#2f5bd3', $blue->variant_swatch);
        $this->assertSame($this->phone->code.'-1', $blue->code);
        $this->assertSame($this->phone->name_en.' · নীল', $blue->name_en);
        $this->assertTrue((bool) $blue->track_serial, '⛔ মডেলের IMEI ধরা রঙে আসেনি।');
        $this->assertSame($this->phone->unit_id, $blue->unit_id);
        $this->assertSame($this->phone->category_id, $blue->category_id);
        $this->assertSame(0, bccomp('21900', (string) $blue->sale_price, 4));
        $this->assertNull($blue->barcode, '⛔ মডেলের বারকোড রঙে বসল — বাক্সের বারকোড প্রতি রঙে আলাদা।');

        $black = app(ProductVariants::class)->addColour($this->phone, 'কালো');
        $this->assertSame($this->phone->code.'-2', $black->code);
        $this->assertSame(['কালো', 'নীল'], $this->phone->variants()->pluck('variant_label')->all());

        foreach ([
            fn () => app(ProductVariants::class)->addColour($this->phone, 'নীল'),
            fn () => app(ProductVariants::class)->addColour($this->phone, ''),
            fn () => app(ProductVariants::class)->addColour($this->phone, 'সবুজ', 'red;background:url(x)'),
            fn () => app(ProductVariants::class)->addColour($blue, 'গাঢ় নীল'),
        ] as $i => $bad) {
            try {
                $bad();
                $this->fail("⛔ ভুল রং #{$i} ঢুকে গেল।");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        // ⓘ ছোট-বড় হাতের তফাত হলেও একই রং
        $this->expectException(ValidationException::class);
        app(ProductVariants::class)->addColour($this->phone, 'Blue');
        app(ProductVariants::class)->addColour($this->phone, 'BLUE');
    }

    public function test_every_imei_stays_bound_to_its_own_colour(): void
    {
        $blue = app(ProductVariants::class)->addColour($this->phone, 'নীল', '#2f5bd3');
        $black = app(ProductVariants::class)->addColour($this->phone, 'কালো', '#1f2430');
        [$b1, $b2, $k1] = [$this->imei(), $this->imei(), $this->imei()];

        $bill = app(DirectPurchaseService::class)->complete([
            'supplier_id' => Supplier::query()->orderBy('id')->firstOrFail()->id,
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'COL-1',
            'unload_mode' => 'supplier',
        ], [
            ['product_id' => $blue->id, 'qty' => '2', 'rate' => '19800', 'sales_price' => '21900', 'serials' => [$b1, $b2], 'serial_kind' => 'imei'],
            ['product_id' => $black->id, 'qty' => '1', 'rate' => '19800', 'sales_price' => '21900', 'serials' => [$k1], 'serial_kind' => 'imei'],
        ])['bill'];

        $this->assertSame(2, $bill->lines()->count(), '⛔ রং-প্রতি একটা লাইন হয়নি।');
        $this->assertSame($blue->id, (int) SerialNumber::query()->where('serial_no', $b1)->value('product_id'));
        $this->assertSame($blue->id, (int) SerialNumber::query()->where('serial_no', $b2)->value('product_id'));
        $this->assertSame($black->id, (int) SerialNumber::query()->where('serial_no', $k1)->value('product_id'), '⛔ কালো ফোনের IMEI কালো রঙে বাঁধা নয়।');
        $this->assertSame(0, SerialNumber::query()->where('product_id', $this->phone->id)->count(), '⛔ IMEI রঙের বদলে মডেলে বসল।');
    }

    public function test_photos_shrink_count_up_to_eight_and_keep_a_main_one(): void
    {
        Storage::fake('local');
        $gallery = app(ProductGallery::class);
        $blue = app(ProductVariants::class)->addColour($this->phone, 'নীল', '#2f5bd3');

        $first = $gallery->add($blue, $this->bigPhoto('front.png'), $this->owner->id);
        $this->assertSame($first->id, $blue->fresh()->primary_image_id, '⛔ প্রথম ছবি প্রধান হয়নি।');
        $this->assertLessThanOrEqual(ProductGallery::BUDGET, (int) $first->size_bytes, '⛔ ছবি 300 KB-তে নামেনি।');
        $this->assertLessThanOrEqual(ProductGallery::BUDGET, strlen((string) Storage::disk('local')->get($first->stored_path)));

        for ($i = 2; $i <= ProductGallery::MAX_PER_PRODUCT; $i++) {
            $gallery->add($blue, UploadedFile::fake()->image("p{$i}.jpg", 400, 400), $this->owner->id);
        }
        $this->assertSame(ProductGallery::MAX_PER_PRODUCT, $gallery->count($blue));

        try {
            $gallery->add($blue, UploadedFile::fake()->image('p9.jpg', 400, 400), $this->owner->id);
            $this->fail('⛔ নবম ছবি ঢুকে গেল।');
        } catch (ValidationException) {
            $this->assertSame(ProductGallery::MAX_PER_PRODUCT, $gallery->count($blue));
        }

        $gallery->remove($blue->fresh(), $first);
        $next = $gallery->of($blue->fresh())->first();
        $this->assertSame($next?->id, $blue->fresh()->primary_image_id, '⛔ প্রধান ছবি সরানোর পর পরেরটা প্রধান হয়নি।');
        $this->assertSoftDeleted($first);

        // ⛔ অন্য পণ্যের ছবি এই পণ্যের দরজায় নয়
        $other = app(ProductVariants::class)->addColour($this->phone, 'কালো');
        $foreign = $gallery->add($other, UploadedFile::fake()->image('o.jpg', 300, 300), $this->owner->id);
        $this->postJson(route('inventory.product.photos.main', [$blue, $foreign]))->assertNotFound();
        $this->deleteJson(route('inventory.product.photos.destroy', [$blue, $foreign]))->assertNotFound();
        $this->assertNotSoftDeleted($foreign);
    }

    public function test_the_doors_answer_in_json_and_ask_for_the_products_own_rights(): void
    {
        Storage::fake('local');
        $this->postJson(route('inventory.product.colours.store', $this->phone), ['label' => 'সবুজ', 'swatch' => '#2f9e6b'])
            ->assertCreated()->assertJsonPath('colour.label', 'সবুজ');
        $this->getJson(route('inventory.product.colours', $this->phone))
            ->assertOk()->assertJsonPath('model.id', $this->phone->id)->assertJsonCount(1, 'colours')->assertJsonPath('colours.0.photos', 0);

        $green = $this->phone->variants()->firstOrFail();
        $this->post(route('inventory.product.photos.store', $green), ['image' => UploadedFile::fake()->image('g.jpg', 500, 500)], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->getJson(route('inventory.product.photos', $green))->assertOk()->assertJsonCount(1, 'photos');

        // ⛔ ছবি নয় এমন ফাইল
        $this->post(route('inventory.product.photos.store', $green), ['image' => UploadedFile::fake()->create('x.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        // ⛔ পণ্য বানানোর চাবি ছাড়া রং যোগ নয়, বদলের চাবি ছাড়া ছবি নয়
        $clerk = User::factory()->create(['current_company_id' => CompanyContext::id(), 'is_active' => true]);
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($clerk);
        $this->postJson(route('inventory.product.colours.store', $this->phone), ['label' => 'লাল'])->assertForbidden();
        $this->post(route('inventory.product.photos.store', $green), ['image' => UploadedFile::fake()->image('g2.jpg', 50, 50)], ['Accept' => 'application/json'])
            ->assertForbidden();
        $this->assertSame(1, $this->phone->variants()->count());
    }

    public function test_the_counter_page_knows_models_colours_photos_and_cartons(): void
    {
        $blue = app(ProductVariants::class)->addColour($this->phone, 'নীল', '#2f5bd3');
        ProductUnit::query()->create([
            'company_id' => CompanyContext::id(), 'product_id' => $blue->id, 'unit_id' => $blue->unit_id,
            'factor' => '50', 'barcode' => '10194644031107', 'is_active' => true,
        ]);

        $page = $this->get(route('pos.purchase'))->assertOk();
        $extras = $page->viewData('extras');
        $this->assertSame($this->phone->id, $extras[(string) $blue->id]['of'], '⛔ কাউন্টার জানে না রংটা কোন মডেলের।');
        $this->assertSame('নীল', $extras[(string) $blue->id]['label']);
        $this->assertSame('#2f5bd3', $extras[(string) $blue->id]['swatch']);
        $this->assertSame(0, $extras[(string) $blue->id]['photos']);
        $this->assertNull($extras[(string) $this->phone->id]['of']);

        $packs = $page->viewData('packs');
        $this->assertSame($blue->id, $packs['10194644031107']['product_id'], '⛔ কার্টনের বারকোড কাউন্টারে পৌঁছায়নি।');
        $this->assertSame(0, bccomp('50', (string) $packs['10194644031107']['factor'], 4), '⛔ কার্টনে কয় পিস, কাউন্টার জানে না।');
    }

    public function test_the_model_with_colours_is_not_sold_at_the_counter_its_colours_are(): void
    {
        // ⓘ কাউন্টারের পর্দা চালু — বন্ধ থাকলে `sales.pos.*` দরজা ৪০৪ দেয় (সুইচের নিয়ম), আর ৪০৯ পর্যন্ত পৌঁছায়ই না (Mac, ১৩ ডিসেম্বর ২০২৬)
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);

        $blue = app(ProductVariants::class)->addColour($this->phone, 'নীল', '#2f5bd3');
        app(ProductVariants::class)->addColour($this->phone, 'কালো', '#1f2430');

        // ⛔ কাউন্টারের তালিকা আর স্ক্যান: মডেল নয়, রং
        $sellable = Product::query()->notAColourModel()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertNotContains($this->phone->id, $sellable, '⛔ রঙ-আছে মডেল বিক্রয়যোগ্য তালিকায়।');
        $this->assertContains($blue->id, $sellable);
        // ⭐ মডেলের কোডে "নেই" নয় — "কোন রং?": ৪০৯, রঙের নাম, ফিতা আর বিক্রয়যোগ্য মজুদ
        $this->getJson(route('sales.pos.lookup', ['code' => $this->phone->code]))->assertStatus(409)
            ->assertJsonPath('model.id', $this->phone->id)
            ->assertJsonPath('message', ProductVariants::pickAColour($this->phone->fresh()))
            ->assertJsonCount(2, 'colours')->assertJsonPath('colours.1.label', 'নীল')->assertJsonPath('colours.1.swatch', '#2f5bd3')
            ->assertJsonPath('colours.1.code', $blue->code)->assertJsonPath('colours.1.available', '0');
        $this->getJson(route('sales.pos.lookup', ['code' => $blue->code]))->assertOk()->assertJsonPath('id', $blue->id);

        // ⛔ সার্ভারও মডেলের লাইন ফেরায় — রঙ বাছতে বলে, কোনো বিল বা খসড়া না রেখে
        $bills = SalesInvoice::query()->count();
        try {
            app(PosService::class)->checkout(
                ['warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id, 'paid' => '100000'],
                [['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '21900']],
            );
            $this->fail('⛔ রঙ-আছে মডেল কাউন্টারের বিলে ঢুকে গেল।');
        } catch (ValidationException $e) {
            $this->assertContains(__('inventory::variant.pick_a_colour', ['product' => $this->phone->name(), 'colours' => 'কালো, নীল']), $e->validator->errors()->all());
        }
        $this->assertSame($bills, SalesInvoice::query()->count(), '⛔ আটকানো বিলের খসড়া খাতায় রয়ে গেল।');

        // ⓘ রংগুলো মুছলে মডেল আবার নিজেই বিক্রয়যোগ্য
        $this->phone->variants()->get()->each->delete();
        $this->getJson(route('sales.pos.lookup', ['code' => $this->phone->code]))->assertOk()->assertJsonPath('id', $this->phone->id);
    }

    public function test_a_model_still_holding_stock_takes_no_colour(): void
    {
        // ⛔ ডেমোর পণ্যের খোলা মজুদ আছে — রং বসলে ওই মাল আর বেচা যেত না
        try {
            app(ProductVariants::class)->addColour($this->base, 'নীল');
            $this->fail('⛔ মজুদ-থাকা পণ্যে রং বসে গেল — তার মাল আটকে গেল।');
        } catch (ValidationException $e) {
            $this->assertContains(__('inventory::variant.model_has_stock', ['product' => $this->base->name()]), $e->validator->errors()->all());
        }
        $this->assertSame(0, $this->base->variants()->count());
    }

    public function test_a_direct_sale_turns_a_model_line_back(): void
    {
        $this->refusedEverywhere(fn (array $lines) => app(DirectSaleService::class)->complete($this->saleData(), $lines));
    }

    public function test_a_sales_invoice_turns_a_model_line_back(): void
    {
        $this->refusedEverywhere(fn (array $lines) => app(SalesInvoiceService::class)->create($this->saleData(), $lines));
    }

    public function test_a_sales_order_turns_a_model_line_back(): void
    {
        $this->refusedEverywhere(fn (array $lines) => app(SalesOrderService::class)->create($this->saleData(), $lines));
    }

    public function test_a_delivery_challan_turns_a_model_line_back(): void
    {
        $this->refusedEverywhere(fn (array $lines) => app(DeliveryChallanService::class)->create($this->saleData(), $lines));
    }

    public function test_a_delivery_order_turns_a_model_line_back(): void
    {
        $this->refusedEverywhere(fn (array $lines) => app(DeliveryOrderService::class)->create($this->saleData(), $lines, $this->owner));
    }

    /** ⓘ দ্বিতীয় লাইনে মডেল — পাহারা ঠিক লাইনটা দেখায়, আর কোনো কাগজ খাতায় থাকে না */
    private function refusedEverywhere(callable $write): void
    {
        $blue = app(ProductVariants::class)->addColour($this->phone, 'নীল', '#2f5bd3');
        $before = $this->paperCount();

        try {
            $write([
                ['product_id' => $this->base->id, 'qty' => '1', 'rate' => '100'],
                ['product_id' => $this->phone->id, 'qty' => '1', 'rate' => '21900'],
            ]);
            $this->fail('⛔ রঙ-আছে মডেলের লাইন কাগজে ঢুকে গেল।');
        } catch (ValidationException $e) {
            $this->assertSame([ProductVariants::pickAColour($this->phone->fresh())], $e->validator->errors()->get('lines.1.product_id'),
                '⛔ পাহারা মডেলের লাইনটা দেখায়নি বা অন্য কারণে ফিরল: '.implode(' | ', $e->validator->errors()->all()));
        }

        $this->assertSame($before, $this->paperCount(), '⛔ ফেরানো কাগজের খসড়া খাতায় রয়ে গেল।');
        $this->assertSame($this->phone->code.'-1', $blue->code);
    }

    /** @return array<string, mixed> */
    private function saleData(): array
    {
        return [
            'customer_id' => Customer::query()->orderBy('id')->firstOrFail()->id,
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'trx_date' => now()->toDateString(),
        ];
    }

    private function paperCount(): int
    {
        return DB::table('sal_invoices')->count() + DB::table('sal_orders')->count()
            + DB::table('sal_challans')->count() + DB::table('sal_delivery_orders')->count();
    }

    private function bigPhoto(string $name): UploadedFile
    {
        /*
         * ⓘ ফোনের ছবির মতো 2000×2000 PNG — রঙের ঢাল আর তার উপর হালকা দানা; চাপ ছাড়া কয়েক MB, তাই 300 KB-তে নামাতে ইঞ্জিনকে
         *   সত্যিই কাজ করতে হয়। ⚠️ আগে ছিল পুরো এলোমেলো রঙের দানা (০–২৫৫) — কোনো ক্যামেরা এমন ছবি তোলে না, আর ইঞ্জিন ইচ্ছা করেই
         *   বাহু ১১০০px-এর নিচে নামায় না ([[ImageEngine::READABLE_EDGE]]: পড়া-যায় এমন ছবি আগে); ঐ দানা ১১০০px-এও ৪২৮ KB থাকত (Mac, ১৩ ডিসেম্বর ২০২৬)।
         */
        $img = imagecreatetruecolor(2000, 2000);
        mt_srand(7);
        for ($y = 0; $y < 2000; $y += 4) {
            for ($x = 0; $x < 2000; $x += 4) {
                $r = max(0, min(255, intdiv($x * 255, 2000) + mt_rand(-12, 12)));
                $g = max(0, min(255, intdiv($y * 255, 2000) + mt_rand(-12, 12)));
                $b = max(0, min(255, 128 + mt_rand(-12, 12)));
                imagefilledrectangle($img, $x, $y, $x + 3, $y + 3, imagecolorallocate($img, $r, $g, $b));
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'pg').'.png';
        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function imei(): string
    {
        $body = '35'.str_pad((string) (++$this->n * 7919 + 9000), 12, '0', STR_PAD_LEFT);

        return $body.Imei::checkDigit($body);
    }
}
