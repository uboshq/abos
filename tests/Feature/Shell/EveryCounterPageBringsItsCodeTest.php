<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Core\Support\PageJs;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The counter's code comes only with the counter's pages (D-01, 30 Dec 2026) — and always with them.
 *
 * The danger of the split is silent: a page whose component is not registered answers 200 and does nothing at all. Claims:
 *  - every view that names a counter component asks for the counter script, and no such component is left in app.js;
 *  - the counter script stands before app.js on the page (Alpine starts there), and a page without a counter does not load it;
 *  - each page script is an entry of the build and was built, without a second Alpine inside, and app.js got lighter by it.
 */
final class EveryCounterPageBringsItsCodeTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> the component names the counter script registers */
    private function parts(): array
    {
        $source = (string) file_get_contents(resource_path('js/counter-app.js'));
        $this->assertSame(1, preg_match('/COUNTER_PARTS = \{([^}]+)\}/', $source, $m), 'the list of counter components was not found');
        $names = array_values(array_filter(array_map('trim', explode(',', $m[1]))));
        $this->assertContains('pos', $names);
        $this->assertContains('directSale', $names);

        return $names;
    }

    public function test_every_view_with_a_counter_component_asks_for_the_script(): void
    {
        $names = implode('|', array_map(fn (string $n) => preg_quote($n, '/'), $this->parts()));
        $seen = [];
        $without = [];

        foreach ([base_path('app/Modules'), resource_path('views')] as $folder) {
            foreach (File::allFiles($folder) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $source = $file->getContents();
                if (preg_match('/x-data="\s*('.$names.')\s*[("]/', $source, $m) !== 1) {
                    continue;
                }
                $seen[$m[1]] = true;
                if (! str_contains($source, '<x-page-js name="counter" />')) {
                    $without[] = $file->getRelativePathname();
                }
            }
        }

        $this->assertSame([], $without, 'these pages would open dead: they name a counter component and never load its code');
        $this->assertEqualsCanonicalizing($this->parts(), array_keys($seen), 'a counter component no page uses, or the search went blind');
    }

    public function test_no_counter_component_is_left_in_the_shared_script(): void
    {
        $shared = (string) file_get_contents(resource_path('js/app.js')).(string) file_get_contents(resource_path('js/components/index.js'));

        foreach (['./counter/direct-sale.js', './counter/direct-purchase.js', './counter/purchase-counter.js', './counter/price-change.js', '/pos.js', './sales-intel/entry.js'] as $file) {
            $this->assertStringNotContainsString($file."'", $shared, "{$file} is back in the script every page downloads");
        }
    }

    public function test_the_script_comes_before_the_shared_one_and_only_where_it_is_needed(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $manifest = $this->manifest();
        $counter = $manifest[PageJs::page('counter')]['file'];
        $app = $manifest['resources/js/app.js']['file'];
        $script = fn (string $html, string $file): int|false => preg_match('#<script[^>]+type="module"[^>]+src="[^"]*'.preg_quote($file, '#').'"#', $html, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : false;

        foreach (['sales.direct.create', 'purchase.direct.create', 'inventory.stock.opening'] as $route) {
            $html = (string) $this->get(route($route))->assertOk()->getContent();
            $first = $script($html, $counter);
            $this->assertIsInt($first, "{$route} opens without its code");
            $this->assertIsInt($script($html, $app));
            $this->assertLessThan($script($html, $app), $first, "{$route}: Alpine would start before the counter is known");
        }

        $html = (string) $this->get(route('customer.index'))->assertOk()->getContent();
        $this->assertFalse($script($html, $counter), 'a plain list still downloads the counter');
        $this->assertIsInt($script($html, $app));
    }

    public function test_each_page_script_is_built_and_holds_no_second_alpine(): void
    {
        $config = (string) file_get_contents(base_path('vite.config.js'));
        $manifest = $this->manifest();

        foreach (PageJs::PAGES as $entry) {
            $this->assertStringContainsString("'{$entry}'", $config, "{$entry} is not an entry of the build");
            $built = (string) file_get_contents(public_path('build/'.$manifest[$entry]['file']));
            $this->assertGreaterThan(100_000, strlen($built), "{$entry} was built empty");
            $this->assertStringNotContainsString('CSP Parser Error', $built, 'a second Alpine came with the page script');
            $this->assertStringNotContainsString('Function(', $built, 'the browser would have to evaluate text');
        }

        $this->assertLessThan(480_000, filesize(public_path('build/'.$manifest['resources/js/app.js']['file'])), 'the shared script grew back');
    }

    /** @return array<string, array<string, mixed>> */
    private function manifest(): array
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $this->assertIsArray($manifest[PageJs::page('counter')] ?? null, 'the counter script was not built');

        return $manifest;
    }
}
