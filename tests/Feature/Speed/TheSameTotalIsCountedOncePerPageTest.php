<?php

declare(strict_types=1);

namespace Tests\Feature\Speed;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Metrics\SalesMetrics;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ একই পাতায় একই যোগফল একবার — হোম আগে দিনের আদায় আর বিক্রি ৯–২৬ বার গুনত (গভীর অডিট, ২১ ডিসেম্বর ২০২৬; [[SalesMetrics::once()]])।
 * দাবি: পড়ার পাতায় দ্বিতীয় ডাক কোয়েরি করে না আর একই উত্তর দেয়; অন্য দিনের পরিসর আলাদা গোনা; লেখার অনুরোধে আগের মতো প্রতিবার।
 */
final class TheSameTotalIsCountedOncePerPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        Route::middleware(['web', 'auth'])->match(['get', 'post'], '/claim-once', function () {
            $asked = 0;
            DB::listen(function ($q) use (&$asked) {
                $asked += str_contains($q->sql, 'from `sal_collections`') || str_contains($q->sql, 'from `sal_invoices`') ? 1 : 0;
            });
            $day = now()->toDateString();
            $a = SalesMetrics::collectionTotal($day, $day);
            $b = SalesMetrics::collectionTotal($day, $day);
            $n1 = SalesMetrics::netParts($day, $day);
            $n2 = SalesMetrics::netParts($day, $day);
            $before = $asked;
            SalesMetrics::collectionTotal(now()->subDays(30)->toDateString(), $day);

            return ['same' => $a === $b && $n1 === $n2, 'asked' => $before, 'other_range_asked' => $asked - $before];
        });
    }

    public function test_a_read_page_counts_each_total_once(): void
    {
        $got = $this->get('/claim-once')->assertOk()->json();

        $this->assertTrue($got['same']);
        $this->assertSame(2, $got['asked'], '⛔ একই যোগফল একই পাতায় আবার গোনা হলো।');
        $this->assertSame(1, $got['other_range_asked'], '⛔ অন্য দিনের পরিসর আগের উত্তর পেল।');
    }

    public function test_a_write_counts_every_time(): void
    {
        $got = $this->post('/claim-once')->assertOk()->json();

        $this->assertSame(4, $got['asked'], '⛔ লেখার অনুরোধে উত্তর মনে রাখা হলো।');
    }
}
