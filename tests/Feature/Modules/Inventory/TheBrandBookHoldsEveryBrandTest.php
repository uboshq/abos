<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Dashboard\BrandBook;
use App\Modules\Inventory\Dashboard\InventoryBoard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Stock by brand, the whole book (owner, 20 Dec 2026): the treemap left the top cards for its own full-width section at
 * the bottom, holding hundreds of brands; its card slot shows stock value by category.
 *
 * Claims:
 *  - the squarified treemap fills its area exactly, no box overlaps another or leaves the area, every box keeps its share;
 *  - Top-N draws N brands and one "Others" box holding all the rest (its money is theirs, to the paisa);
 *  - with 500 brands the boxes stay boxes (no hairlines among the top 20);
 *  - the dashboard draws the category donut in the top rows and the brand book last, with every brand in the list;
 *  - without the cost key there is no brand book at all (every figure in it is at cost).
 */
final class TheBrandBookHoldsEveryBrandTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{id: int, name: string, value: string, share: string, paint: int}> */
    private function brands(int $n): array
    {
        $rows = [];
        $total = '0';
        for ($i = 0; $i < $n; $i++) {
            // a long tail, the way real stock spreads: a few big brands, many small ones
            $value = bcadd((string) intdiv(5_000_000, $i + 1), (string) (($i * 37) % 900), 4);
            $rows[] = ['id' => $i + 1, 'name' => 'Brand '.($i + 1), 'value' => $value, 'share' => '0', 'paint' => $i];
            $total = bcadd($total, $value, 4);
        }

        foreach ($rows as $i => $r) {
            $rows[$i]['share'] = bcdiv(bcmul($r['value'], '100', 8), $total, 2);
        }

        return [$rows, $total];
    }

    public function test_the_treemap_fills_its_area_without_overlap_and_keeps_every_share(): void
    {
        [$rows, $total] = $this->brands(120);

        foreach (BrandBook::TOPS as $n) {
            $boxes = BrandBook::treemap($rows, $n, $total);
            $this->assertCount($n + 1, $boxes, "Top {$n}: {$n} brands and one Others box");

            $area = 0.0;
            foreach ($boxes as $i => $b) {
                $this->assertGreaterThanOrEqual(-0.01, $b['x']);
                $this->assertGreaterThanOrEqual(-0.01, $b['y']);
                $this->assertLessThanOrEqual(BrandBook::W + 0.01, $b['x'] + $b['w'], "box {$i} leaves the area");
                $this->assertLessThanOrEqual(BrandBook::H + 0.01, $b['y'] + $b['h'], "box {$i} leaves the area");
                $area += $b['w'] * $b['h'];

                $expected = (float) $b['value'] / (float) $total * BrandBook::W * BrandBook::H;
                $this->assertEqualsWithDelta($expected, $b['w'] * $b['h'], max(1.0, $expected * 0.001), "box {$i} is not its share of the area");

                foreach (array_slice($boxes, $i + 1) as $j => $o) {
                    $overlapW = min($b['x'] + $b['w'], $o['x'] + $o['w']) - max($b['x'], $o['x']);
                    $overlapH = min($b['y'] + $b['h'], $o['y'] + $o['h']) - max($b['y'], $o['y']);
                    $this->assertFalse($overlapW > 0.01 && $overlapH > 0.01, "boxes {$i} and ".($i + 1 + $j).' overlap');
                }
            }

            $this->assertEqualsWithDelta(BrandBook::W * BrandBook::H, $area, 1.0, "Top {$n}: the boxes do not fill the area");

            // ⓘ বাক্স বড় থেকে ছোট সাজানো (squarify, ২১ ডিসেম্বর ২০২৬) — "অন্যান্য" শেষে নাও থাকতে পারে, তাই id-হীনটাকে খোঁজা
            $others = collect($boxes)->firstWhere('id', null);
            $this->assertNotNull($others, 'the Others box is missing');
            $this->assertSame(120 - $n, $others['count']);
            $rest = array_reduce(array_slice($rows, $n), fn (string $c, array $r) => bcadd($c, $r['value'], 4), '0');
            $this->assertSame(0, bccomp($rest, $others['value'], 4), 'Others must hold exactly the money of the brands outside the top');
        }
    }

    public function test_five_hundred_brands_still_draw_readable_boxes(): void
    {
        [$rows, $total] = $this->brands(500);
        $boxes = BrandBook::treemap($rows, 20, $total);

        foreach (array_slice($boxes, 0, 20) as $b) {
            $this->assertLessThan(12.0, max($b['w'] / max($b['h'], 0.001), $b['h'] / max($b['w'], 0.001)), "{$b['name']} is a hairline, not a box");
        }

        $this->assertSame([], BrandBook::treemap($rows, 20, '0'), 'no stock, no treemap');
    }

    public function test_the_dashboard_draws_the_category_donut_and_the_brand_book_last(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Modules\Accounts\Services\StandardChart::class)->install();
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        $html = (string) $this->get(route('module.dashboard', ['module' => 'inventory']))->assertOk()->getContent();

        $this->assertStringContainsString('data-inv-category', $html, 'the category donut is not in the top rows');
        $this->assertStringNotContainsString('data-inv-brand ', $html, 'the old six-brand treemap card is still there');
        $this->assertStringContainsString('data-inv-brand-book', $html);
        // ⓘ the owner's rule (1 Dec 2026, 5816da69c): the problem centre sits at the very bottom of every board — the brand book is the
        //   last section above it, below the charts
        $this->assertGreaterThan(strpos($html, 'data-inv-category'), strpos($html, 'data-inv-brand-book'), 'the brand book is not below the charts');
        $this->assertLessThan(strpos($html, 'data-inv-problems'), strpos($html, 'data-inv-brand-book'), 'the problem centre is no longer at the very bottom');

        $book = BrandBook::rows(app(InventoryBoard::class)->snapshot());
        $this->assertNotEmpty($book['rows'], 'the setup is wrong: the demo has no stock');
        $this->assertSame(count($book['rows']), substr_count($html, '<tr data-brand '), 'every brand with stock is a row of the list');
        $this->assertSame(0, bccomp($book['total'], array_reduce($book['rows'], fn (string $c, array $r) => bcadd($c, $r['value'], 4), '0'), 4));
        $this->assertStringContainsString('x-data="brandBook"', $html);
        foreach (BrandBook::TOPS as $n) {
            $this->assertStringContainsString('data-tree-top="'.$n.'"', $html);
        }

        // An SVG <a> has an object for href; Cloudflare's email-decode script throws on it on every demo and live page
        $book = substr($html, (int) strpos($html, 'data-inv-brand-book'));
        foreach (explode('<svg', $book) as $k => $svg) {
            if ($k > 0) {
                $this->assertStringNotContainsString('<a ', strstr($svg, '</svg>', true) ?: $svg, 'a link inside the treemap SVG');
            }
        }
    }

    public function test_a_brand_opens_its_stock_and_no_brand_opens_nothing(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Modules\Accounts\Services\StandardChart::class)->install();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->assertSame('', BrandBook::href(0));
        $href = BrandBook::href(7);
        $this->assertTrue(str_contains($href, 'brand_id=7') || str_contains($href, 'brand=7'), "a brand opens its own stock: {$href}");
    }

    public function test_without_the_cost_key_there_is_no_brand_book(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Modules\Accounts\Services\StandardChart::class)->install();
        $clerk = User::factory()->create(['current_company_id' => $company->id]);
        $clerk->companies()->attach($company->id);
        $clerk->givePermissionTo('inventory.stock.view');

        $html = (string) $this->actingAs($clerk->fresh())->get(route('module.dashboard', ['module' => 'inventory']))->assertOk()->getContent();
        $this->assertStringContainsString('data-inv-problems', $html, 'the setup is wrong: the board did not open');
        $this->assertStringNotContainsString('data-inv-brand-book', $html, 'the brand book shows cost value without the cost key');
    }
}
