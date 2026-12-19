<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৪০ — মান রক্ষা (NEXUS ৯ক-ছ): CRM-এর প্রতিটা রিপোর্টের প্রতিটা সময়কাল আর বিকল্প একবার করে খোলে।
 *
 * ⛔ দুই প্রশ্ন:
 *   ১. নিচের তালিকার প্রতিটা রূপ মালিকের চোখে খোলে (২০০) — ভুল বা ফাঁকা বিকল্পেও ৫০০ নয়, ডিফল্টে ফেরে।
 *   ২. তালিকা ফুরোয় না: CRM-এর যে GET পাতার নিয়ন্ত্রক সময়কাল বা বিকল্প পড়ে (query('month'), validate 'from' …), সেটা হয় তালিকায়
 *      আছে, নয় NOT_REPORTS-এ কারণসহ। নতুন রিপোর্ট এলে এখানে না লিখলে লাল।
 */
final class EveryCrmReportOpensForEveryPeriodAndOptionTest extends TestCase
{
    use RefreshDatabase;

    /** যে query-চাবি পড়লে পাতাটা "সময়কাল বা বিকল্প" নেয় */
    private const OPTION_KEYS = ['month', 'months', 'from', 'to', 'day', 'view', 'band', 'kind', 'object', 'owner', 'person', 'category', 'who'];

    /** রিপোর্ট নয় — কারণসহ (তালিকা বা কাজের পাতা; খোঁজ বা ফিল্টার তাদের নিজের টেস্টে) */
    private const NOT_REPORTS = [
        'crm.activity.index' => 'my day — a work list; `who` is covered by the today page and its own test',
        'crm.handover.index' => 'a handover form; `from` names a person, not a period',
        'crm.inbox.index' => 'a work list (inbox) with filters, its own tests',
        'crm.ticket.index' => 'a work list (tickets) with filters, its own tests',
    ];

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    /** @return array<string, list<array<string, string|int>>> রিপোর্ট => প্রতিটা রূপ */
    private function reports(): array
    {
        $now = CarbonImmutable::now();
        $months = [[], ['month' => $now->format('Y-m')], ['month' => $now->subMonths(13)->format('Y-m')], ['month' => 'nonsense']];
        $owner = (int) User::query()->where('email', 'owner@abos.test')->value('id');

        return [
            'crm.today.index' => [[], ['who' => $owner], ['who' => 999999]],
            'crm.morning.index' => [[], ['day' => $now->subDays(7)->toDateString()], ['day' => $now->addDay()->toDateString()], ['day' => 'x']],
            'crm.cohort.index' => [[], ['months' => 6], ['months' => 12], ['months' => 7]],
            'crm.outlet.index' => [[], ['view' => 'quiet'], ['view' => 'dues'], ['view' => 'gaps'], ['view' => 'other']],
            'crm.health.index' => [[], ['band' => 'healthy'], ['band' => 'watch'], ['band' => 'at_risk'], ['band' => 'other']],
            'crm.quality.index' => [[], ['object' => 'leads'], ['object' => 'customers'], ['object' => 'contacts'], ['object' => 'leads', 'owner' => $owner]],
            'crm.duplicates.index' => [[], ['kind' => 'customers'], ['kind' => 'contacts'], ['kind' => 'leads']],
            'crm.credit.index' => $months,
            'crm.forecast.index' => $months,
            'crm.forecast.products' => $months,
            'crm.goal.index' => $months,
            'crm.survey.index' => $months,
            'crm.revenue.index' => [[], ['from' => $now->format('Y-m')], ['from' => $now->subYear()->format('Y-m')], ['from' => 'x']],
            'crm.crosssell.index' => [[], ['category' => 0], ['category' => 999999]],
            'crm.speed.index' => [[], ['from' => $now->subDays(30)->toDateString(), 'to' => $now->toDateString()], ['owner' => $owner]],
            'crm.pipeline.inspect' => [[], ['from' => $now->subDays(30)->toDateString(), 'to' => $now->toDateString()],
                ['from' => $now->toDateString(), 'to' => $now->subDays(7)->toDateString()], ['owner' => $owner]],
            'crm.deal_stage.win_loss' => [[], ['from' => $now->subDays(90)->toDateString(), 'to' => $now->toDateString()],
                ['from' => $now->startOfYear()->toDateString(), 'to' => $now->toDateString()]],
        ];
    }

    public function test_every_report_opens_for_every_period_and_option(): void
    {
        foreach ($this->reports() as $name => $variants) {
            $this->assertTrue(Route::has($name), "⛔ {$name} — no such route");
            foreach ($variants as $query) {
                $response = $this->get(route($name, $query));
                $this->assertSame(200, $response->getStatusCode(), "⛔ {$name} ".json_encode($query).' → '.$response->getStatusCode());
            }
        }
    }

    public function test_no_crm_page_that_takes_a_period_or_option_is_left_off_the_list(): void
    {
        $listed = array_keys($this->reports());
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'crm.') || ! in_array('GET', $route->methods(), true) || $route->parameterNames() !== []) {
                continue;
            }
            $action = $route->getAction('controller');
            if (! is_string($action) || ! str_contains($action, '\\Modules\\Crm\\')) {
                continue;
            }
            [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
            $source = $this->body($class, $method);
            $reads = false;
            foreach (self::OPTION_KEYS as $key) {
                if (str_contains($source, "query('{$key}'") || str_contains($source, "integer('{$key}'") || str_contains($source, "'{$key}' => ['nullable'")) {
                    $reads = true;
                    break;
                }
            }
            if ($reads && ! in_array($name, $listed, true) && ! array_key_exists($name, self::NOT_REPORTS)) {
                $missing[] = $name.' ('.class_basename($class).'::'.$method.')';
            }
        }

        $this->assertSame([], $missing, "⛔ these CRM pages take a period or option but are not in the report guard — add their variants:\n".implode("\n", $missing));
    }

    /** পাতার নিজের মেথডের লেখা, আর সে যে `$this->x(` সাহায্যকারী ডাকে তাদের লেখা (এক ধাপ) */
    private function body(string $class, string $method): string
    {
        $reflection = new \ReflectionClass($class);
        $lines = file((string) $reflection->getFileName()) ?: [];
        $of = function (string $name) use ($reflection, $lines): string {
            if (! $reflection->hasMethod($name)) {
                return '';
            }
            $m = $reflection->getMethod($name);

            return implode('', array_slice($lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
        };
        $text = $of($method);
        preg_match_all('/\$this->(\w+)\(/', $text, $calls);
        foreach (array_unique($calls[1]) as $helper) {
            $text .= $of($helper);
        }

        return $text;
    }
}
