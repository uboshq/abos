<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\ListExport;
use App\Core\Support\CompanyContext;
use App\Http\Middleware\ExportListing;
use App\Models\Company;
use App\Models\ExportLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * ⛔ লম্বা তালিকার ফাইল নীরবে কাটা পড়ত — ৩০ ডিসেম্বর ২০২৬।
 *
 * ফাইল বড়জোর ২০০ পাতা টানে ([[ExportListing::MAX_PAGES]])। তার বেশি হলে বাকিটা বাদ যেত, আর নিচে বসত গোটা তালিকার সর্বমোট —
 * সারিগুলো যোগ করলে মিলত না, কারণটাও কোথাও লেখা ছিল না। মাঝের কোনো পাতা ভাঙলেও একই।
 * ⭐ এখন ফাইলের শেষ সারিতেই লেখা কোথায় থামল, সর্বমোট বাদ, আর নামানোর খাতায়ও কাটার সংখ্যা।
 */
final class ALongExportSaysWhereItStoppedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_a_list_longer_than_the_page_limit_says_so_in_the_file_and_in_the_log(): void
    {
        $csv = $this->export(pages: 203);

        $this->assertStringContainsString('row-200', $csv);
        $this->assertStringNotContainsString('row-201', $csv);
        $this->assertStringContainsString(__('core.listing.cut_by_rule', ['n' => 200]), $csv, '⛔ কাটা ফাইল, অথচ কোথাও লেখা নেই');
        $this->assertStringNotContainsString('WHOLE-TOTAL', $csv, '⛔ কাটা ফাইলের নিচে গোটা তালিকার সর্বমোট');
        $this->assertSame(200, (int) (ExportLog::query()->latest('id')->firstOrFail()->filters['_capped_at'] ?? 0));
    }

    public function test_a_page_that_fails_midway_does_not_pass_for_the_whole_list(): void
    {
        $csv = $this->export(pages: 5, breaksAt: 3);

        $this->assertStringContainsString('row-2', $csv);
        $this->assertStringContainsString(__('core.listing.cut_by_rule', ['n' => 2]), $csv, '⛔ মাঝপথে ভাঙা ফাইল পুরোটা বলে চলল');
    }

    public function test_a_list_that_fits_keeps_its_total_and_no_note(): void
    {
        $csv = $this->export(pages: 4);

        $this->assertStringContainsString('row-4', $csv);
        $this->assertStringContainsString('WHOLE-TOTAL', $csv);
        $this->assertStringNotContainsString(__('core.listing.cut_by_rule', ['n' => 4]), $csv);
        $this->assertArrayNotHasKey('_capped_at', (array) ExportLog::query()->latest('id')->firstOrFail()->filters);
    }

    /** ⓘ প্রতি পাতায় এক সারি — দরজাটা আসল, তালিকাটা বানানো (২০০ পাতার আসল তালিকা বসাতে মিনিট লাগত) */
    private function export(int $pages, ?int $breaksAt = null): string
    {
        $request = Request::create('/long-list', 'GET', ['export' => 'csv']);
        $request->setUserResolver(fn () => auth()->user());
        $this->app->instance('request', $request);
        $export = $this->app->make(ListExport::class);
        $calls = 0;

        $next = function (Request $request) use ($export, $pages, $breaksAt, &$calls): Response {
            $page = max(1, (int) $request->query('page', '1'));

            // ⓘ প্রথম আঁকা পর্দার নিজের; ভাঙাটা জোড়ার সময়
            if (++$calls > 1 && $page === $breaksAt) {
                return new Response('broken', 500);
            }

            $export->capture([['key' => 'no', 'label' => 'No'], ['key' => 'sum', 'label' => 'Sum']],
                new LengthAwarePaginator([['no' => 'row-'.$page, 'sum' => '1']], $pages, 1, $page), fn ($row, $column) => $row[$column['key']]);
            $export->footer(['WHOLE-TOTAL', (string) $pages]);

            return new Response('<html></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        };

        $response = $this->app->make(ExportListing::class)->handle($request, $next);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        return (string) $response->getContent();
    }
}
