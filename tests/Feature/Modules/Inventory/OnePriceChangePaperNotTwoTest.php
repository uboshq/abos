<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Module\ModuleRegistry;
use App\Modules\Inventory\Services\SalesPriceSetter;
use App\Modules\Sales\Services\PriceChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ⭐ দাম বদলের কাগজ একটাই — Sales-এর (PCH, পাতাসহ), কোঅর্ডিনেটর 13 Dec 2026।
 *
 * 12 Dec একই কাজের দুই কাঠামো উঠেছিল: Inventory-র `inv_price_changes` (পাতা ছাড়া, কেউ ডাকত না) আর Sales-এরটা। দাবি:
 * - সব migration চলার পরে Inventory-র দুই টেবিল আর নেই; Sales-এর দুটো আছে।
 * - Inventory-র কাগজ, সারি, সেবা আর শ্রোতা আর নেই — দাম বসানোর একমাত্র দরজা SalesPriceSetter থাকে।
 * - অনুমোদনের তালিকায় দাম বদল একবারই — `sales/price_change`; `inventory/price_change` নেই।
 * ⓘ migration-এর up()/down() এখানে চালানো হয় না — MySQL-এ DDL লেনদেন commit করে দেয়, পরীক্ষার DB নোংরা হয়।
 */
final class OnePriceChangePaperNotTwoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_inventory_tables_are_gone_and_the_sales_ones_stay(): void
    {
        $this->assertFalse(Schema::hasTable('inv_price_change_lines'), '⛔ Inventory-র দাম বদলের সারির টেবিল এখনো আছে।');
        $this->assertFalse(Schema::hasTable('inv_price_changes'), '⛔ Inventory-র দাম বদলের টেবিল এখনো আছে।');
        $this->assertTrue(Schema::hasTable('sal_price_changes'), 'Sales-এর দাম বদলের টেবিল নেই।');
        $this->assertTrue(Schema::hasTable('sal_price_change_lines'), 'Sales-এর দাম বদলের সারির টেবিল নেই।');
    }

    public function test_only_the_one_price_setter_stays_in_inventory(): void
    {
        // ⓘ ফাইল ধরে — ক্লাসের নাম ধরে জিজ্ঞেস করলে PHPStan আগেই জানে উত্তর "না" (মুছে ফেলা ক্লাস), তাই প্রশ্নটা ফাঁকা হত
        foreach (['Models/PriceChange.php', 'Models/PriceChangeLine.php', 'Services/PriceChanges.php', 'Listeners/ApplyTheSignedPriceChange.php'] as $gone) {
            $this->assertFileDoesNotExist(app_path('Modules/Inventory/'.$gone), "⛔ Inventory/{$gone} এখনো আছে।");
        }

        $this->assertTrue(class_exists(SalesPriceSetter::class), 'দাম বসানোর একমাত্র দরজা হারিয়েছে।');
        $this->assertTrue(class_exists(PriceChanges::class));
    }

    public function test_the_approval_list_names_the_price_change_once(): void
    {
        $where = [];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            if (array_key_exists('price_change', $module->approvals)) {
                $where[] = $module->code;
            }
        }

        $this->assertSame(['sales'], $where, '⛔ দাম বদলের অনুমোদন একাধিক মডিউলে ঘোষিত।');
    }
}
