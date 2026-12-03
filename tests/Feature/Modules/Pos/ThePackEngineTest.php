<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\Pos\Catalogue\KindCatalogue;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\CategoryKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Pos\Services\PackEngine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ POS-এর প্যাক ইঞ্জিন (মালিক, ৪ ডিসেম্বর ২০২৬; পরিকল্পনা ধাপ ১) — ধরন সারিতে, চালু কোম্পানি › শাখা › কাউন্টার স্তরে,
 * ঘর আসে পণ্যের ধরন দেখে, বন্ধ প্যাকের কিছুই আসে না, আর দরকারি ঘর খালি হলে সার্ভার বাংলায় ফিরিয়ে দেয়।
 */
final class ThePackEngineTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private int $tillId;

    private Product $product;

    private BusinessKind $door;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->tillId = (int) app(CashTillService::class)->ensurePrimaryTill()->id;
        $this->door = BusinessKind::query()->whereNull('company_id')->where('key', 'door')->firstOrFail();

        $category = ProductCategory::query()->create([
            'company_id' => $this->company->id, 'code' => 'DOORS', 'name_en' => 'Doors', 'name_bn' => 'দরজা', 'is_active' => true,
        ]);
        $this->product = Product::query()->firstOrFail();
        $this->product->forceFill(['category_id' => $category->id])->save();
        CategoryKind::query()->create(['company_id' => $this->company->id, 'product_category_id' => $category->id, 'business_kind_id' => $this->door->id]);
    }

    private function engine(): PackEngine
    {
        return app(PackEngine::class);
    }

    private function set(?int $branch, ?int $till, bool $on): void
    {
        KindSetting::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $branch, 'cash_till_id' => $till,
            'business_kind_id' => $this->door->id, 'enabled' => $on,
        ]);
    }

    public function test_the_hundred_and_four_kinds_arrive_in_ten_groups_with_stable_keys(): void
    {
        $seeded = BusinessKind::query()->whereNull('company_id')->get();

        $this->assertCount(104, $seeded, '⛔ বীজে ১০৪টা ধরন নেই।');
        $this->assertSame(104, $seeded->pluck('key')->unique()->count(), '⛔ একই চাবি দুবার।');
        $this->assertSame(array_keys(KindCatalogue::GROUPS), $seeded->sortBy('sort')->pluck('group_key')->unique()->values()->all(), '⛔ ভাগের ক্রম বদলেছে।');
        // ⓘ NEXUS-এর সাথে একই চাবি — দুই ERP একই ভাষায়
        foreach (['door', 'tin_sheet', 'mobile_phone', 'pharmacy', 'vehicle_service_car', 'restaurant'] as $key) {
            $this->assertTrue($seeded->contains('key', $key), "⛔ চাবি {$key} নেই।");
        }
        $this->assertTrue($seeded->firstWhere('key', 'restaurant')->separate_screen, '⛔ রেস্টুরেন্ট আলাদা পর্দায় চিহ্নিত নয়।');

        // ⭐ ১০৪টারই ঘরের সিদ্ধান্ত (মালিক: "১০৪টি তালিকা সব করো") — বীজের সারি = তালিকার সারি, দরকারি ঘরও সমান
        $expected = KindCatalogue::fields();
        $this->assertSame(104, count($expected), '⛔ কোনো ধরনের ঘরের সিদ্ধান্ত বাদ পড়েছে।');
        $rows = \App\Modules\Pos\Models\KindField::query()->whereNull('company_id')->get();
        $this->assertSame(array_sum(array_map('count', $expected)), $rows->count(), '⛔ বীজে ঘরের সংখ্যা তালিকার সমান নয়।');
        $this->assertSame(
            array_sum(array_map(fn (array $k): int => count(array_filter($k, fn (array $f): bool => $f['required'])), $expected)),
            $rows->where('required', true)->count(),
            '⛔ বাধ্যতামূলক ঘরের সংখ্যা মেলেনি।',
        );
        $this->assertSame(['imei'], $rows->where('business_kind_id', $seeded->firstWhere('key', 'mobile_phone')->id)->where('required', true)->pluck('key')->values()->all(), '⛔ মোবাইলে IMEI বাধ্যতামূলক নয়।');
        $this->assertFalse($seeded->firstWhere('key', 'supershop')->separate_screen);
    }

    public function test_a_kind_stays_off_until_switched_on_and_the_nearest_level_decides(): void
    {
        $this->assertFalse($this->engine()->enabledKinds($this->company->id, $this->branchId, $this->tillId)->has($this->door->id), '⛔ কেউ চালু না করলেও প্যাক চালু।');

        $this->set(null, null, true);   // কোম্পানি: চালু
        $this->assertTrue($this->engine()->enabledKinds($this->company->id, $this->branchId, $this->tillId)->has($this->door->id), '⛔ কোম্পানির চালু শাখা-কাউন্টারে নামেনি।');

        $this->set($this->branchId, null, false);   // শাখা: বন্ধ
        $this->assertFalse($this->engine()->enabledKinds($this->company->id, $this->branchId, $this->tillId)->has($this->door->id), '⛔ শাখার বন্ধ কোম্পানির চালুকে হারায়নি।');
        $this->assertTrue($this->engine()->enabledKinds($this->company->id)->has($this->door->id), '⛔ শাখার সিদ্ধান্ত কোম্পানির স্তরে ছড়াল।');

        $this->set(null, $this->tillId, true);   // কাউন্টার: আবার চালু
        $this->assertTrue($this->engine()->enabledKinds($this->company->id, $this->branchId, $this->tillId)->has($this->door->id), '⛔ কাউন্টারের চালু শাখার বন্ধকে হারায়নি।');
        $this->assertFalse($this->engine()->enabledKinds($this->company->id, $this->branchId, null)->has($this->door->id), '⛔ এক কাউন্টারের সিদ্ধান্ত পুরো শাখায় ছড়াল।');
    }

    public function test_a_line_asks_only_its_own_kinds_fields_and_nothing_while_the_pack_is_off(): void
    {
        $this->assertSame([], $this->engine()->fieldsFor($this->product, $this->branchId, $this->tillId)->pluck('key')->all(), '⛔ বন্ধ প্যাকের ঘর বিলে এল।');
        $this->assertSame([], $this->engine()->refusals($this->product, [], $this->branchId, $this->tillId), '⛔ বন্ধ প্যাকের ঘর বিল আটকাল।');

        $this->set(null, null, true);
        $this->assertSame(['height', 'width', 'thickness', 'hinge_side', 'finish'],
            $this->engine()->fieldsFor($this->product, $this->branchId, $this->tillId)->pluck('key')->all(), '⛔ দরজার ঘর ঠিক নেই।');

        // শ্রেণি কোনো ধরনে বাঁধা নয় → সাধারণ পণ্য, বাড়তি ঘর নেই
        $plain = Product::query()->whereKeyNot($this->product->id)->firstOrFail();
        $plain->forceFill(['category_id' => null])->save();
        $this->assertSame([], $this->engine()->fieldsFor($plain, $this->branchId, $this->tillId)->all(), '⛔ ধরনহীন পণ্য ঘর চাইল।');
    }

    public function test_the_server_refuses_an_empty_or_wrong_required_field_in_bengali(): void
    {
        $this->set(null, null, true);
        $engine = $this->engine();

        $missing = $engine->refusals($this->product, ['height' => '7', 'width' => '3.25'], $this->branchId, $this->tillId);
        $this->assertCount(1, $missing, '⛔ খোলার দিক খালি থাকলেও বিল নিল।');
        $this->assertStringContainsString('খোলার দিক', $missing[0]);
        $this->assertStringContainsString('বিল নেওয়া যাবে না', $missing[0]);

        $wrong = $engine->refusals($this->product, ['height' => 'সাত ফুট', 'width' => '3.25', 'hinge_side' => 'UP', 'finish' => 'GOLD'], $this->branchId, $this->tillId);
        $this->assertCount(3, $wrong, '⛔ ভুল মাপ, তালিকার বাইরের দিক বা ফিনিশ পার পেল।');
        // ⓘ বাছাই জমা থাকে স্থায়ী কোডে, ভুল হলে কারণে বাংলা নাম দেখায়
        $this->assertStringContainsString('বামে / ডানে', implode(' ', $wrong), '⛔ ভুল বাছাইয়ের কারণে বাংলা নাম নেই।');
        $this->assertNotSame([], $engine->refusals($this->product, ['height' => '7', 'width' => '3.25', 'hinge_side' => 'ডানে'], $this->branchId, $this->tillId), '⛔ কোডের বদলে লেখা পাঠালেও নিল।');

        $this->assertSame([], $engine->refusals($this->product, ['height' => '7', 'width' => '3.25', 'hinge_side' => 'RIGHT', 'finish' => 'VARNISH'], $this->branchId, $this->tillId), '⛔ ঠিক সারিও আটকাল।');
    }
}
