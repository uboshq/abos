<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ এক কাউন্টার — বিক্রি, বদল, পুরনো কেনা (মালিক, ১৮ ডিসেম্বর ২০২৬; fe/platform-a 3606343cf: মেনুর আলাদা "বদল ও পুরাতন কেনা" সারি সরল)।
 *
 * ⓘ যা ধরে: Managio আর ABOS দুই মেনুতেই `mode=…`-এর কোনো সারি নেই, আর কাউন্টারের (`sales.pos.index`) সারি ঠিক একটা;
 *   কাউন্টারের ভিতরে ধরনের তালিকায় sale, swap, buy তিনটেই, এই ক্রমে।
 *
 * ভাঙার উপায়: Pos/module.php-তে `'route_params' => [… 'mode' => 'swap']`-এর সারি ফিরলে — মেনুর পরীক্ষা লাল;
 *   top-bar.blade.php-র `data-pos-sale-kind` থেকে কোনো ধরন সরলে — কাউন্টারের পরীক্ষা লাল।
 */
final class OneCounterSellsSwapsAndBuysTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function editions(): array
    {
        return ['managio' => ['managio'], 'abos' => ['abos']];
    }

    #[DataProvider('editions')]
    public function test_the_menu_has_no_mode_row_and_one_counter_row(string $edition): void
    {
        config(['abos.edition' => $edition]);
        $module = (new ModuleRegistry(app_path('Modules'), 'App\\Modules'))->get('pos');
        $this->assertInstanceOf(ModuleDefinition::class, $module);

        $counters = 0;
        foreach ($module->menu as $rows) {
            foreach ($rows as $row) {
                $params = (array) ($row['route_params'] ?? []);
                $this->assertArrayNotHasKey('mode', $params, "⛔ {$edition}: মেনুতে ধরনের আলাদা সারি ফিরেছে ({$row['label']})।");
                if (($row['route'] ?? null) === 'sales.pos.index') {
                    $counters++;
                }
            }
        }

        $this->assertSame(1, $counters, "⛔ {$edition}: কাউন্টার খোলার সারি একটা নয়, {$counters}টা।");
    }

    public function test_inside_the_counter_the_kind_list_has_sale_swap_and_buy(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);
        UsedGrade::ensureFor();
        app(ShiftService::class)->open(app(CashTillService::class)->create(['name_en' => 'Counter K', 'name_bn' => 'কাউন্টার K', 'holder_id' => $owner->id]), '0');

        $html = (string) $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<select[^>]*data-pos-sale-kind[^>]*>(.*?)<\/select>/s', $html, $m), 'কাউন্টারে ধরনের তালিকা নেই।');
        preg_match_all('/<option value="([a-z]+)"/', $m[1], $values);
        // ⭐ পাইকারি বিক্রি — সাধারণ বিক্রির পরেই (মালিক, MRG ২০ ডিসেম্বর ২০২৬)
        $this->assertSame(['sale', 'wholesale', 'swap', 'buy'], $values[1], '⛔ কাউন্টারের ধরনের তালিকা বদলেছে।');
    }
}
