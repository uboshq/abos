<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Http\Controllers\LabelController;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ পিসের স্টিকার (মালিক, MRG, ২০ ডিসেম্বর ২০২৬): "কী ছাপবেন" — স্টকের IMEI আর স্টকের সিরিয়াল; মজুদের প্রতিটা পিস এক সারি, এক
 * স্টিকার, দাগে (বা QR-এ) পিসের নিজের নম্বর। পিসের বাড়তি নম্বর ([[SerialIdentifier]]) থাকলে একই পিস দুই তালিকাতেই — IMEI নিয়ে
 * আর সিরিয়াল নিয়ে। বিক্রি হওয়া পিস নয়। আর বারকোড না QR — কোম্পানির সেটিং `pos.label.code`, পাতায় বদলানো যায়।
 */
final class EachPieceGetsAStickerWithItsOwnNumberTest extends TestCase
{
    use RefreshDatabase;

    private const IMEI = '356938035643809';

    private const BOX_SERIAL = 'R58N123ABCD';

    private const LAPTOP_SERIAL = 'C02XK1ABJG5H';

    private SerialNumber $phone;

    private SerialNumber $laptop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        [$phoneModel, $laptopModel] = Product::query()->where('is_active', true)->orderBy('id')->limit(2)->get()->all();
        $phoneModel->forceFill(['track_serial' => true, 'serial_kind' => 'imei'])->save();
        $laptopModel->forceFill(['track_serial' => true, 'serial_kind' => 'serial'])->save();
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        $this->phone = $this->piece($phoneModel, $warehouse, self::IMEI);
        SerialIdentifier::query()->create(['company_id' => CompanyContext::id(), 'serial_number_id' => $this->phone->id,
            'kind' => SerialIdentifier::SERIAL, 'value' => self::BOX_SERIAL]);
        $this->laptop = $this->piece($laptopModel, $warehouse, self::LAPTOP_SERIAL);
        $this->piece($phoneModel, $warehouse, '359876543210987', SerialNumber::SOLD);
    }

    private function piece(Product $product, Warehouse $warehouse, string $number, string $status = SerialNumber::IN_STOCK): SerialNumber
    {
        return SerialNumber::query()->create(['company_id' => CompanyContext::id(), 'product_id' => $product->id,
            'warehouse_id' => $warehouse->id, 'serial_no' => $number, 'status' => $status]);
    }

    public function test_the_imei_list_has_each_piece_in_stock_by_its_imei_and_no_copies_box(): void
    {
        $page = (string) $this->get(route('inventory.label.index', ['tab' => 'imei']))->assertOk()->getContent();

        $this->assertStringContainsString(self::IMEI, $page);
        $this->assertStringContainsString('name="pieces[]" value="'.$this->phone->id.'"', $page);
        $this->assertStringContainsString('name="piece_tab" value="imei"', $page);
        $this->assertStringNotContainsString('359876543210987', $page, 'বিক্রি হওয়া পিস তাকে নেই');
        $this->assertStringNotContainsString('value="'.$this->laptop->id.'"', $page, 'ল্যাপটপের IMEI নেই — এই তালিকায় নয়');
        $this->assertStringNotContainsString('data-label-copies', $page, 'প্রতি পিসে একটা — কয় কপি নেই');
        $this->assertStringContainsString('data-mode="piece"', $page);
    }

    public function test_the_serial_list_takes_the_phones_box_serial_and_the_laptops_own(): void
    {
        $page = (string) $this->get(route('inventory.label.index', ['tab' => 'serial']))->assertOk()->getContent();

        $this->assertStringContainsString(self::LAPTOP_SERIAL, $page);
        $this->assertStringContainsString(self::BOX_SERIAL, $page);
        $this->assertSame(self::BOX_SERIAL, LabelController::numberFor($this->phone->fresh(['product', 'identifiers']), 'serial'));
        $this->assertSame(self::IMEI, LabelController::numberFor($this->phone->fresh(['product', 'identifiers']), 'imei'));
        $this->assertNull(LabelController::numberFor($this->laptop->fresh(['product', 'identifiers']), 'imei'));
    }

    public function test_the_filter_bar_starts_with_what_to_print_and_folds_the_select_buttons(): void
    {
        $page = (string) $this->get(route('inventory.label.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-label-kind-menu', $page);
        $this->assertStringContainsString('data-label-select-menu', $page);
        foreach (['kind_stock', 'kind_all', 'kind_imei', 'kind_serial'] as $kind) {
            $this->assertStringContainsString(e(__('inventory::label.'.$kind)), $page);
        }
        // ⓘ পুরনো লিংক `?tab=all` আগের মতোই খোলে
        $this->get(route('inventory.label.index', ['tab' => 'all']))->assertOk();
    }

    public function test_a_piece_prints_one_sticker_by_its_number_and_a_wrong_list_name_is_refused(): void
    {
        $this->post(route('inventory.label.print.post'), ['pieces' => [$this->phone->id], 'piece_tab' => 'imei', 'paper' => 'label-38x25', 'fields' => 1])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->post(route('inventory.label.print.post'), ['pieces' => [$this->phone->id], 'piece_tab' => 'mac', 'paper' => 'label-38x25'])
            ->assertSessionHasErrors('piece_tab');
    }

    public function test_the_code_type_comes_from_the_company_setting_and_the_page_can_print_a_qr(): void
    {
        $this->assertMatchesRegularExpression('/<option value="barcode"\s+selected/', (string) $this->get(route('inventory.label.index'))->getContent());

        app(SettingsService::class)->set('pos.label.code', 'qr');
        $page = (string) $this->get(route('inventory.label.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="qr"\s+selected/', $page);
        // ⓘ ঠিকানার `code` এই পাতার বাছাই — সেটিং বদলায় না
        $this->assertMatchesRegularExpression('/<option value="barcode"\s+selected/', (string) $this->get(route('inventory.label.index', ['code' => 'barcode']))->getContent());
        $this->assertSame('qr', app(SettingsService::class)->get('pos.label.code'));

        $this->post(route('inventory.label.print.post'), ['pieces' => [$this->phone->id], 'piece_tab' => 'imei', 'paper' => 'label-38x25', 'code' => 'qr'])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('barcode', LabelController::codeKind('nonsense', 'nonsense'));
    }
}
