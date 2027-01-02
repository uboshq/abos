<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Posting\PostingEngine;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\SourceName;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Reports\PostingMapReport;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** কোন কাগজ কোন খাতে বসে — খাতায় যা বসেছে ঠিক তাই, কাগজের নাম পড়ার মতো (২ জানুয়ারি ২০২৭)। */
final class WhichPaperPostsToWhichAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_kind_of_paper_lists_its_accounts_with_what_was_really_posted(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        CompanyContext::set($company->id, null);
        $cash = app(CashTillService::class)->ensurePrimaryTill()->account_id;

        foreach ([[1, '300'], [2, '200']] as [$id, $amount]) {
            app(PostingEngine::class)->post(sourceType: 'sales_invoice:map-test', sourceId: $id, trxDate: now(), branchId: $company->defaultBranch()?->id, lines: [
                ['account_id' => $cash, 'debit' => $amount],
                ['account_id' => StandardChart::find(StandardChart::SALES)->id, 'credit' => $amount],
            ]);
        }

        $today = now()->toDateString();
        $rows = collect(app(ReportEngine::class)->run(PostingMapReport::KEY, ['from' => $today, 'to' => $today])->rows)
            ->map(fn ($row) => (array) $row)->where('paper', SourceName::of('sales_invoice:map-test'));

        $this->assertCount(2, $rows, 'দুই খাত, দুই সারি');
        $sales = $rows->firstWhere('account_code', StandardChart::SALES);
        $this->assertSame(2, (int) $sales['papers']);
        $this->assertSame(0, bccomp('500', (string) $sales['credit'], 4));
        $this->assertSame(0, bccomp('500', (string) $rows->sum('debit'), 4));

        $this->get(route('accounts.report.show', ['slug' => 'posting-map']))->assertOk()
            ->assertSee(__('accounts::posting_map.title'))->assertSee(SourceName::of('sales_invoice:map-test'))
            ->assertSee('account_id='.StandardChart::find(StandardChart::SALES)->id, false);
    }
}
