<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Module\ModuleRegistry;
use App\Core\Navigation\ReportFold;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use Tests\TestCase;

/**
 * ⭐ প্রতিটা মডিউলের মেনুতে এক ভাঁজ করা "রিপোর্ট", ভিতরে ঐ মডিউলের সব রিপোর্ট — মালিক, ৩০ ডিসেম্বর ২০২৬:
 *   "প্রত্যেকটা মডিউলে ওই মেনু বারেই সবগুলো রিপোর্ট থাকবে … শুধুমাত্র রিপোর্ট লিখে … ফোল্ড করা থাকবে … রিপোর্ট সেন্টারে সকল ধরনের রিপোর্টই থাকবে"।
 */
final class EveryReportSitsInTheReportsFoldTest extends TestCase
{
    use RefreshDatabase;

    /**
     * যেগুলো নিজে রিপোর্ট নয়, আরেকটার ভিতরের ট্যাব বা উৎসের তালিকা — প্রধানটা ভাঁজে আছে (ডানে), সেটা খুললেই পাওয়া যায়।
     *
     * ⛔ নতুন রিপোর্ট এখানে নয় — মডিউলের মেনুর `reports` দলে বা `report_lists`-এ।
     *
     * @var array<string, array<string, string>>
     */
    private const TAB_OF = [
        'accounts.report.show' => ['inflow-day' => 'inflow', 'inflow-branch' => 'inflow', 'inflow-channel' => 'inflow'],
        'sales.report.show' => [
            'money-in-branch' => 'money-in', 'money-in-area' => 'money-in', 'money-in-territory' => 'money-in', 'money-in-point' => 'money-in',
            'money-in-customer' => 'money-in', 'money-in-salesperson' => 'money-in', 'money-in-channel' => 'money-in',
            'money-in-receipts' => 'money-in', 'money-in-excluded' => 'money-in', 'money-in-excluded-papers' => 'money-in',
            'area-sales-territory' => 'area-sales', 'area-sales-point' => 'area-sales', 'area-sales-customer' => 'area-sales',
            'target-sales-territory' => 'target-sales', 'target-sales-point' => 'target-sales', 'target-sales-customer' => 'target-sales',
            'sales-trend-quarterly' => 'sales-trend', 'sales-trend-manager' => 'sales-trend-dealer',
            'collection-efficiency-territory' => 'collection-efficiency', 'collection-efficiency-point' => 'collection-efficiency',
            'collection-efficiency-customer' => 'collection-efficiency', 'collection-efficiency-branch' => 'collection-efficiency',
            'scheme-cost-bills' => 'scheme-cost',
            'return-rate-area' => 'return-rate', 'return-rate-territory' => 'return-rate', 'return-rate-point' => 'return-rate', 'return-rate-customer' => 'return-rate',
            'due-ageing-territory' => 'due-ageing', 'due-ageing-point' => 'due-ageing', 'due-ageing-customer' => 'due-ageing',
        ],
        'supplier.report.show' => ['principal-collections' => 'principal-commission', 'principal-payments' => 'principal-commission'],
    ];

    /** এক রিপোর্টের দ্বিতীয় ঠিকানা — নিজের পাতা মেনুতে আছে (রুট:slug => মেনুর রুট) */
    private const OWN_PAGE = [
        'accounts.report.show:day-book' => 'accounts.daybook',
        'accounts.report.show:profit-loss' => 'accounts.report.final.profit_loss',
        'accounts.report.show:balance-sheet' => 'accounts.balance_sheet',
        'accounts.report.show:cash-flow' => 'accounts.report.final.cash_flow',
    ];

    /** ⛔ কোডে থাকা প্রতিটা রিপোর্টের ঠিকানা কোনো না কোনো মডিউলের ভাঁজে ঘোষিত — নতুন রিপোর্ট নীরবে হারায় না */
    public function test_every_report_address_in_the_code_is_declared_for_the_fold(): void
    {
        [$slugs, $routes] = $this->declared();
        $missing = [];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_ends_with($name, 'report.show') || $route->parameterNames() !== ['slug'] || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            foreach ($this->slugsOf((string) $route->getControllerClass()) as $slug) {
                $checked++;
                $home = self::TAB_OF[$name][$slug] ?? $slug;
                $page = self::OWN_PAGE[$name.':'.$slug] ?? null;

                if (! isset($slugs[$name][$home]) && ! ($page !== null && isset($routes[$page]))) {
                    $missing[] = $name.':'.$slug;
                }
            }
        }

        $this->assertGreaterThan(180, $checked, 'রিপোর্টের ঠিকানা পড়াই হয়নি — পরীক্ষাটা কিছু মাপছে না।');
        $this->assertSame([], $missing, "⛔ এই রিপোর্টগুলো কোনো মডিউলের \"রিপোর্ট\" ভাঁজে নেই (`reports` দল বা `report_lists`):\n".implode("\n", $missing));
    }

    /** ⛔ `report_lists`-এর প্রতিটা সারি সত্যিই খোলে, আর নাম দুই ভাষাতেই লেখা */
    public function test_every_listed_report_opens_and_has_a_name_in_both_languages(): void
    {
        $this->signIn();
        $seen = 0;

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->reportLists as $list) {
                foreach ($list['slugs'] as $slug => $label) {
                    foreach (['bn', 'en'] as $locale) {
                        $this->assertNotSame($label, __($label, [], $locale), "⛔ {$module->code} {$slug}: {$locale} নাম নেই");
                    }
                    $this->assertNotSame(404, $this->get(route($list['route'], ['slug' => $slug]))->getStatusCode(), "⛔ {$list['route']}:{$slug} খোলে না");
                    $seen++;
                }
            }
        }

        $this->assertGreaterThan(50, $seen);
    }

    /** ⭐ তিন ABOS রূপে মেনুর শেষে একটাই "রিপোর্ট" ভাঁজ; রিপোর্ট তার বাইরে নেই, কাজের পাতা তার ভিতরে নেই */
    public function test_the_menu_has_one_reports_fold_holding_every_report_of_the_module(): void
    {
        $this->signIn();
        $sales = collect(app(MenuBuilder::class)->forUser(auth()->user()))->firstWhere('code', 'sales');
        $this->assertNotNull($sales);
        $fold = ReportFold::of($sales);
        $this->assertNotNull($fold);
        $urls = collect($fold['sections'])->pluck('rows')->flatten(1)->pluck('url')->all();
        $this->assertGreaterThan(30, count($urls));

        foreach (['rose', 'navy', 'blue'] as $look) {
            $xpath = $this->pageIn($look);
            $boxes = $xpath->query('//nav[@data-menu-fold-nav]/div[@data-report-fold]');
            $this->assertSame(1, $boxes->length, "⛔ {$look}: ভাঁজ করা \"রিপোর্ট\" একটাই হওয়ার কথা");

            $box = $boxes->item(0);
            $this->assertInstanceOf(DOMElement::class, $box);
            $this->assertSame('রিপোর্ট', trim((string) $xpath->query('.//span[@class="menu-fold-name"]', $box)->item(0)?->textContent));
            $this->assertSame('false', $xpath->query('./button', $box)->item(0)?->attributes?->getNamedItem('aria-expanded')?->nodeValue, "⛔ {$look}: অন্য পাতায় ভাঁজ বন্ধ থাকে");

            $inside = $this->hrefs($xpath, './/a', $box);
            $this->assertSame([], array_values(array_diff($urls, $inside)), "⛔ {$look}: এই রিপোর্টগুলো ভাঁজে নেই");
            $this->assertContains(route('reports.center', ['module' => 'sales']), $inside, "⛔ {$look}: সব রিপোর্টের পাতার লিংক নেই");
            $this->assertNotContains(route('sales.target.index'), $inside, "⛔ {$look}: লক্ষ্য বসানো কাজের পাতা, রিপোর্ট নয়");

            $outside = $this->hrefs($xpath, '//nav[@data-menu-fold-nav]/div[not(@data-report-fold)]//a');
            $this->assertSame([], array_values(array_intersect($urls, $outside)), "⛔ {$look}: রিপোর্ট ভাঁজের বাইরেও আছে");
            $this->assertContains(route('sales.order.index'), $outside);
        }
    }

    /** ⓘ বাকি রূপে (SAP, Dynamic …) কিছু বদলায়নি */
    public function test_the_other_looks_do_not_draw_the_fold(): void
    {
        $this->signIn();

        foreach (['tiles', 'dynamic'] as $look) {
            $this->assertSame(0, $this->pageIn($look)->query('//*[@data-report-fold]')->length, "⛔ {$look}");
        }
    }

    /** ⭐ রিটেইল — বেচাকেনার যত রিপোর্ট অন্য মডিউলে, সাজানো ভাগে তার নিজের ভাঁজে; তালিকার ক্লাস মডিউলই বলে */
    public function test_retail_shows_the_shops_reports_in_its_own_fold(): void
    {
        $this->signIn();
        $menu = app(MenuBuilder::class)->forUser(auth()->user());
        $pos = collect($menu)->firstWhere('code', 'pos');

        if ($pos === null) {
            $this->markTestSkipped('এই সংস্করণে রিটেইল মডিউল নেই।');
        }

        $urls = collect(ReportFold::of($pos, $menu)['sections'] ?? [])->pluck('rows')->flatten(1)->pluck('url')->all();
        $this->assertContains(route('sales.report.show', ['slug' => 'by-product']), $urls);
        $this->assertContains(route('inventory.report.show', ['slug' => 'stock-value']), $urls);
    }

    /** @return array{0: array<string, array<string, true>>, 1: array<string, true>} রুট → slug, আর slug ছাড়া রুট */
    private function declared(): array
    {
        $slugs = [];
        $routes = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $group => $rows) {
                foreach ($rows as $row) {
                    if (! ($row['report_fold'] ?? ReportFold::inReportsGroup((string) $group))) {
                        continue;
                    }
                    isset($row['route_params']['slug'])
                        ? $slugs[$row['route']][(string) $row['route_params']['slug']] = true
                        : $routes[(string) ($row['route'] ?? '')] = true;
                }
            }

            foreach ($module->reportLists as $list) {
                foreach (array_keys($list['slugs']) as $slug) {
                    $slugs[$list['route']][(string) $slug] = true;
                }
            }
        }

        return [$slugs, $routes];
    }

    /** @return list<string> কন্ট্রোলারের `SLUGS` ধ্রুবক */
    private function slugsOf(string $controller): array
    {
        if ($controller === '' || ! class_exists($controller)) {
            return [];
        }

        $said = (new ReflectionClass($controller))->getConstant('SLUGS');
        if (! is_array($said)) {
            return [];
        }

        return array_map(strval(...), array_is_list($said) ? $said : array_keys($said));
    }

    private function signIn(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function pageIn(string $look): DOMXPath
    {
        auth()->user()?->forceFill(['ui' => $look])->save();
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get(route('sales.order.index'))->assertOk()->getContent());
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** @return list<string> */
    private function hrefs(DOMXPath $xpath, string $query, ?DOMElement $in = null): array
    {
        $out = [];
        foreach ($xpath->query($query, $in) as $a) {
            if ($a instanceof DOMElement) {
                $out[] = $a->getAttribute('href');
            }
        }

        return $out;
    }
}
