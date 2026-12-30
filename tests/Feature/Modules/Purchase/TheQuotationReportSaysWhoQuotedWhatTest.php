<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Purchase\Models\Rfq;
use App\Modules\Purchase\Reports\QuotationCompareReport;
use App\Modules\Purchase\Services\RfqService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The quotation report: one row for each supplier an RFQ was sent to.
 *
 * Claims:
 *  - totals and the "lowest" mark are the RFQ page's own ([[RfqService::compare()]]): a cheaper part-quote or an expired one is not it;
 *  - a supplier who never answered is on the list, without figures;
 *  - filtering by one supplier does not make them the lowest;
 *  - a draft nobody was sent, and another company's RFQ, are not on it;
 *  - the page opens, and a figure opens its RFQ.
 */
final class TheQuotationReportSaysWhoQuotedWhatTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    /** @var array<string, Supplier> */
    private array $who = [];

    private Rfq $rfq;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('purchase.screen_requisitions', true);
        app(SettingsService::class)->set('purchase.full_process', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        foreach (['whole', 'dear', 'part', 'old', 'silent'] as $key) {
            $this->who[$key] = Supplier::query()->create(['code' => 'QC-'.$key, 'name_en' => 'QC '.$key, 'name_bn' => 'QC '.$key, 'is_active' => true]);
        }

        [$a, $b] = Product::query()->orderBy('id')->take(2)->get()->all();
        $service = app(RfqService::class);
        $asked = [['product_id' => $a->id, 'qty' => '5'], ['product_id' => $b->id, 'qty' => '5']];
        $this->rfq = $service->send($service->create(['trx_date' => now()->toDateString()], $asked, array_map(fn (Supplier $s) => $s->id, array_values($this->who))));

        // 5×20 − 10 + 5 + 5×20 + 30 = 225; the dear one 5×30 ×2 = 300; the part-quote 5; the expired one 10
        $this->quote('whole', [[$a, '20', '10', '5'], [$b, '20', '0', '0']], ['freight' => '20', 'other_charges' => '10', 'delivery_days' => 7]);
        $this->quote('dear', [[$a, '30', '0', '0'], [$b, '30', '0', '0']]);
        $this->quote('part', [[$a, '1', '0', '0']]);
        $this->quote('old', [[$a, '1', '0', '0'], [$b, '1', '0', '0']], ['quoted_on' => now()->subDays(9)->toDateString(), 'valid_until' => now()->subDay()->toDateString()]);

        $service->create(['trx_date' => now()->toDateString()], $asked, [$this->who['silent']->id]);
    }

    public function test_each_asked_supplier_has_a_row_and_the_marks_are_the_rfq_pages(): void
    {
        $rows = $this->rows();
        $this->assertCount(5, $rows, 'one row for each supplier asked, and none for the draft');

        foreach (['whole' => 'lowest', 'dear' => 'quoted', 'part' => 'partial', 'old' => 'expired', 'silent' => 'silent'] as $key => $result) {
            $this->assertSame(__('purchase::quotes.'.$result), $rows['QC '.$key]['result'], $key);
        }

        $this->assertSame(0, bccomp('225', (string) $rows['QC whole']['total'], 4));
        $this->assertSame(0, bccomp('75', (string) $rows['QC dear']['above_lowest'], 4));
        $this->assertNull($rows['QC silent']['total']);

        foreach (app(RfqService::class)->compare(Rfq::query()->findOrFail($this->rfq->id)) as $page) {
            $row = $rows[$page['supplier']->name_en];
            $this->assertSame(0, bccomp($page['goods'], (string) $row['goods'], 4));
            $this->assertSame(0, bccomp($page['total'], (string) $row['total'], 4));
            $this->assertSame($page['lowest'], $row['result'] === __('purchase::quotes.lowest'));
        }
    }

    public function test_picking_one_supplier_does_not_make_them_the_lowest(): void
    {
        $rows = $this->rows(['supplier_id' => $this->who['dear']->id]);

        $this->assertSame(['QC dear'], array_keys($rows));
        $this->assertSame(__('purchase::quotes.quoted'), $rows['QC dear']['result']);
        $this->assertSame(0, bccomp('75', (string) $rows['QC dear']['above_lowest'], 4));
    }

    public function test_another_company_sees_none_of_it(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();

        $this->assertSame([], CompanyContext::forCompany($other->id, fn (): array => $this->rows()));
    }

    public function test_the_page_opens_and_a_figure_opens_its_rfq(): void
    {
        $this->get(route('purchase.report.show', ['slug' => 'quotation-compare']))->assertOk()
            ->assertSee(__('purchase::quotes.title'))
            ->assertDontSee('purchase::quotes.')
            ->assertSee('QC silent')
            ->assertSee(route('purchase.rfq.show', $this->rfq->id), false);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array<string, mixed>>
     */
    private function rows(array $filters = []): array
    {
        $rows = app(ReportEngine::class)->run(QuotationCompareReport::KEY,
            ['from' => now()->toDateString(), 'to' => now()->toDateString(), ...$filters], perPage: 100)->rows;

        return collect($rows)->map(fn ($row): array => (array) $row)->keyBy('supplier_name')->all();
    }

    /**
     * @param  list<array{0: Product, 1: string, 2: string, 3: string}>  $lines
     * @param  array<string, mixed>  $more
     */
    private function quote(string $who, array $lines, array $more = []): void
    {
        app(RfqService::class)->quote(
            ['rfq_id' => $this->rfq->id, 'supplier_id' => $this->who[$who]->id, 'quoted_on' => now()->toDateString(), ...$more],
            array_map(fn (array $l): array => ['product_id' => $l[0]->id, 'qty' => '5', 'rate' => $l[1], 'discount' => $l[2], 'tax' => $l[3]], $lines),
        );
    }
}
