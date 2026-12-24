<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Modules\Sales\Models\TradeIn;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ এক কাউন্টার ইঞ্জিন, দরজা ব্যবসার নিজের মেনুতে (মালিক, ২৪ ডিসেম্বর ২০২৬: "রিটেইল ম্যানেজমেন্ট আলাদা মডিউল, সেলস আলাদা,
 *   ব্যাকএন্ডে ইঞ্জিন একটা")। আদির সেলস মেনুর "কাউন্টার (POS)" অফিসের পুরনো সাদা পর্দা খুলত — মালিক সেটাই ধরেছিলেন।
 *
 * ⓘ যা ধরে, দুই সংস্করণেই (managio, abos):
 *   - সেলসের মেনুতে কাউন্টার (`sales.pos.index`) বা শিফটের (`sales.shift.index`) কোনো সারি নেই;
 *   - রিটেইল ম্যানেজমেন্ট, Beauty আর Restaurant-এর মেনুতে কাউন্টারের দরজা আছে, আর প্রতিটা `counter=1`-এ যায়;
 *   - "+"-এর POS সারি আর বদল/পুরনো কেনার কাগজের পথও `counter=1`-এ।
 *
 * ভাঙার উপায়: Sales/module.php-তে কাউন্টার বা শিফটের সারি ফিরলে, কোনো ব্যবসার কাউন্টার-সারি থেকে `counter=1` সরলে, বা
 *   config/create_menu.php-র 'pos' সারির params সরলে — এখানে লাল।
 */
final class TheCounterHasOneDoorPerBusinessTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function editions(): array
    {
        return ['managio' => ['managio'], 'abos' => ['abos']];
    }

    #[DataProvider('editions')]
    public function test_the_sales_menu_has_no_counter_or_shift_row(string $edition): void
    {
        foreach ($this->rows('sales', $edition) as $row) {
            $this->assertNotContains($row['route'] ?? null, ['sales.pos.index', 'sales.shift.index'],
                "⛔ {$edition}: সেলসের মেনুতে কাউন্টার/শিফটের সারি ফিরেছে ({$row['label']}) — দরজা কেবল রিটেইল, Beauty আর Restaurant-এ।");
        }
    }

    #[DataProvider('editions')]
    public function test_every_business_counter_door_opens_the_counter_itself(string $edition): void
    {
        foreach (['pos', 'beauty', 'restaurant'] as $code) {
            $doors = array_values(array_filter($this->rows($code, $edition), fn (array $row): bool => ($row['route'] ?? null) === 'sales.pos.index'));

            $this->assertNotEmpty($doors, "⛔ {$edition}: {$code}-এর মেনুতে কাউন্টারের দরজা নেই।");
            foreach ($doors as $row) {
                $this->assertSame(1, $row['route_params']['counter'] ?? null,
                    "⛔ {$edition}: {$code}-এর কাউন্টার-সারি ({$row['label']}) `counter=1` ছাড়া — অফিসের পর্দা নেই, মাঝে redirect হত।");
            }
        }
    }

    public function test_the_plus_row_and_the_trade_in_drill_open_the_counter_itself(): void
    {
        $this->assertSame(['counter' => 1], config('create_menu.rows')['pos']['params'] ?? null, '⛔ "+"-এর POS সারি `counter=1` ছাড়া।');

        $trade = new TradeIn;
        $trade->sales_invoice_id = null;
        $this->assertSame(['sales.pos.index', ['counter' => 1]], $trade->drillRoute(), '⛔ বিল-ছাড়া বদলের কাগজ কাউন্টারে নয়।');
    }

    /** @return list<array<string, mixed>> মডিউলের মেনুর সব সারি, এই সংস্করণে */
    private function rows(string $code, string $edition): array
    {
        config(['abos.edition' => $edition]);
        $module = (new ModuleRegistry(app_path('Modules'), 'App\\Modules'))->get($code);
        $this->assertInstanceOf(ModuleDefinition::class, $module, "ⓘ {$code} মডিউল নেই");

        $rows = [];
        foreach ($module->menu as $group) {
            foreach ($group as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
