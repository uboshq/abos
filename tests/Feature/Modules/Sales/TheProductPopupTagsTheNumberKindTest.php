<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের পণ্যের পপআপের ধরন-ট্যাগ (নমুনা s1b): IMEI ×2 · IMEI ×1 · সিরিয়াল, আর পুরনো-জোড়া পণ্যে "পুরনো"
 *   ([[PosController::serialKinds()]], catalogue-এর `snkind` / `used`)।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - IMEI2 আর IMEI1-এর ক্রম উল্টালে, বা কেবল প্রথম পিস দেখলে — ধরনের পরীক্ষা লাল।
 * - নম্বর-না-রাখা পণ্যে ধরন দিলে — null-এর পরীক্ষা লাল।
 * - `s.company_id`-এর শর্ত সরালে — অন্য কোম্পানির পিস এই কোম্পানির ট্যাগ বদলায়।
 * - `used`-কে `used_twin_of`-এর বদলে অন্য কিছুতে বাঁধলে — পুরনো-জোড়ার পরীক্ষা লাল।
 */
final class TheProductPopupTagsTheNumberKindTest extends TestCase
{
    use RefreshDatabase;
    use OpensTheCounter;

    private Company $company;

    private User $owner;

    private Warehouse $here;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('sales.screen_pos', true);
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
    }

    /** @return Collection<int, object> পর্দার পণ্যের তালিকা, id ধরে */
    private function catalogue(): Collection
    {
        return collect($this->counterPage()->assertOk()->viewData('products'))->keyBy('id');
    }

    /** @return list<Product> মজুদ-আছে (তালিকায় আসে) এমন তিনটা পণ্য */
    private function threeOnTheList(): array
    {
        $ids = $this->catalogue()->keys()->take(3)->all();
        $this->assertCount(3, $ids, 'ⓘ ডেমোর বীজে মজুদ-আছে পণ্য তিনটা লাগে।');

        return Product::query()->whereKey($ids)->orderBy('id')->get()->all();
    }

    /** @param list<array{no: string, no2?: string|null}> $pieces */
    private function receive(Product $product, array $pieces, string $kind = 'imei'): void
    {
        $product->forceFill(['track_serial' => true])->save();
        app(SerialNumberService::class)->receive($product, $pieces, ['kind' => $kind, 'warehouse_id' => $this->here->id]);
    }

    public function test_a_product_without_numbers_has_no_kind_and_is_not_used(): void
    {
        [$plain] = $this->threeOnTheList();
        $plain->forceFill(['track_serial' => false])->save();

        $row = $this->catalogue()->get($plain->id);

        $this->assertNull($row->snkind, '⛔ নম্বর-না-রাখা পণ্যে ধরন-ট্যাগ বসল।');
        $this->assertFalse($row->used);
    }

    public function test_the_kind_comes_from_the_pieces_numbers(): void
    {
        [$two, $one, $serial] = $this->threeOnTheList();

        // ⓘ একটা পিসে দুই IMEI থাকলেই imei2 — বাকি পিসে একটা থাকলেও
        $this->receive($two, [['no' => '356938035643809'], ['no' => '356938035643817', 'no2' => '356938035643825']]);
        $this->receive($one, [['no' => '490154203237518']]);
        $this->receive($serial, [['no' => 'SN-AB-0001']], 'serial');

        $list = $this->catalogue();

        $this->assertSame('imei2', $list->get($two->id)->snkind, '⛔ দুই IMEI-র পিস থাকলেও "IMEI ×2" নয়।');
        $this->assertSame('imei1', $list->get($one->id)->snkind, '⛔ কেবল IMEI-১-এর পিসে "IMEI ×1" নয়।');
        $this->assertSame('serial', $list->get($serial->id)->snkind, '⛔ সিরিয়ালের পিসে "সিরিয়াল" নয়।');
    }

    public function test_a_product_set_to_serial_asks_only_a_serial_even_with_imei_like_pieces(): void
    {
        [$product] = $this->threeOnTheList();
        $this->receive($product, [['no' => '356938035643809', 'no2' => '356938035643817']]);
        $product->forceFill(['serial_kind' => 'serial'])->save();

        $this->assertSame('serial', $this->catalogue()->get($product->id)->snkind, '⛔ সিরিয়াল বাছা পণ্যে কাউন্টার এখনো IMEI চাইছে।');
    }

    public function test_a_numbered_product_with_no_piece_yet_is_a_serial(): void
    {
        [$product] = $this->threeOnTheList();
        $product->forceFill(['track_serial' => true])->save();

        $this->assertSame('serial', $this->catalogue()->get($product->id)->snkind);
    }

    public function test_a_used_twin_is_marked_used(): void
    {
        [$model, $twin] = $this->threeOnTheList();
        $twin->forceFill(['used_twin_of' => $model->id])->save();

        $list = $this->catalogue();

        $this->assertTrue($list->get($twin->id)->used, '⛔ পুরনো-জোড়া পণ্যে "পুরনো" ট্যাগ নেই।');
        $this->assertFalse($list->get($model->id)->used, '⛔ নতুন মডেলকে পুরনো বলল।');
    }

    public function test_another_companys_pieces_do_not_change_the_tag(): void
    {
        [$product] = $this->threeOnTheList();
        $this->receive($product, [['no' => '490154203237518']]);

        // ⓘ অন্য কোম্পানির খাতায় একই পণ্যের id-তে দুই-IMEI পিস — এই কোম্পানির ট্যাগ বদলাবে না
        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        CompanyContext::set($other->id, $other->defaultBranch()?->id);
        app(SerialNumberService::class)->receive($product, [['no' => '356938035643817', 'no2' => '356938035643825']], ['kind' => 'imei']);
        $this->assertSame(1, DB::table('inv_serial_numbers')->where('company_id', $other->id)->where('product_id', $product->id)->count(),
            'ⓘ অন্য কোম্পানির পিস বসেনি — পরীক্ষাটা কিছু প্রমাণ করত না।');
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->assertSame('imei1', $this->catalogue()->get($product->id)->snkind, '⛔ অন্য কোম্পানির পিস এই কোম্পানির ধরন বদলাল।');
    }
}
