<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\LedgerBalances;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ মজুদের মূল্য বনাম খাতার মজুদ হিসাব (১১২০) — বাকি রিপোর্টের তালিকা ১.৪ (মালিক, ২ ডিসেম্বর ২০২৬;
 * [[\App\Modules\Inventory\Reports\InventoryControlReports::stockVsLedger()]])।
 *
 * হাতে মেলানো উদাহরণ:
 *   খাতায় না বসা মাল  10 × 10 = 100  → মজুদের দিকে 100, খাতায় 0, ফারাক +100
 *   মাল ছাড়া জার্নাল   Dr মজুদ 50     → মজুদের দিকে 0, খাতায় 50, ফারাক −50
 *   দুই দিকেই বসা       5 × 10 = 50 আর Dr মজুদ 50 একই কাগজে → ফারাক 0, "মিলে যাওয়া" সারিতে
 * ⭐ কলামের সর্বমোট = দুই দিকের পুরো জের: খরচের স্তরের মূল্য আর ১১২০-এর ডেবিট − ক্রেডিট।
 */
final class TheStockValueAgreesWithTheInventoryAccountTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    public function test_each_side_is_counted_and_the_gap_is_named_by_its_document(): void
    {
        $product = $this->product();
        $costs = app(CostLayerService::class);

        // ⓘ খাতায় না বসা মাল — 10 × 10
        $costs->receive(product: $product, qty: '10', unitCost: '10.00', sourceType: 'test.unposted', sourceId: 7001, documentNo: 'UNPOSTED-1');

        // ⓘ মাল ছাড়া জার্নাল — Dr মজুদ 50
        $journal = $this->journalIntoInventory('50');

        // ⓘ দুই দিকেই একই কাগজে — 5 × 10 আর Dr মজুদ 50
        $both = $this->journalIntoInventory('50');
        $costs->receive(product: $product, qty: '5', unitCost: '10.00', sourceType: $both->source_type, sourceId: (int) $both->source_id);

        $rows = collect($this->rows());

        $unposted = $rows->firstWhere('document_no', 'UNPOSTED-1');
        $this->assertNotNull($unposted, '⛔ খাতায় না বসা মালের কাগজ রিপোর্টে নেই।');
        $this->assertSame(['100', '0', '100'], $this->plain($unposted), '⛔ খাতায় না বসা মাল: মজুদ/খাতা/ফারাক ভুল।');

        $lonely = $rows->first(fn ($r) => $r['src_type'] === $journal->source_type && (int) $r['src_id'] === (int) $journal->source_id);
        $this->assertNotNull($lonely, '⛔ মাল ছাড়া জার্নালটা রিপোর্টে নেই।');
        $this->assertSame(['0', '50', '-50'], $this->plain($lonely), '⛔ মাল ছাড়া জার্নাল: মজুদ/খাতা/ফারাক ভুল।');

        $this->assertNull(
            $rows->first(fn ($r) => $r['src_type'] === $both->source_type && (int) $r['src_id'] === (int) $both->source_id),
            '⛔ দুই দিকে মেলা কাগজটাও ফারাকের সারিতে এসেছে।',
        );

        // ⭐ সর্বমোট = দুই দিকের পুরো জের
        $this->assertSame(0, bccomp($this->sum($rows, 'stock_value'), $this->stockValue(), 4), '⛔ মজুদের দিকের মোট মজুদের মূল্যের সমান নয়।');
        $this->assertSame(0, bccomp($this->sum($rows, 'ledger_value'), $this->inventoryBalance(), 4), '⛔ খাতার দিকের মোট ১১২০-এর জেরের সমান নয়।');
        $this->assertSame(
            0,
            bccomp($this->sum($rows, 'difference'), bcsub($this->stockValue(), $this->inventoryBalance(), 4), 4),
            '⛔ ফারাকের মোট (মজুদ − খাতা) নয়।',
        );

        // ⓘ মিলে যাওয়ার সারি শেষে, উৎস ছাড়া
        $last = $rows->last();
        $this->assertNull($last['src_type'], '⛔ শেষ সারিটা মিলে যাওয়া কাগজের যোগ নয়।');
        $this->assertSame(0, bccomp((string) $last['difference'], '0', 4), '⛔ মিলে যাওয়ার সারিতে ফারাক।');

        $html = (string) $this->get(route('inventory.report.show', ['slug' => 'stock-vs-ledger']))->assertOk()->getContent();
        $this->assertStringContainsString(__('inventory::control.stock_vs_ledger'), $html, '⛔ পর্দায় রিপোর্টের নাম নেই।');
        $this->assertStringContainsString('UNPOSTED-1', $html, '⛔ পর্দায় ফারাকের কাগজ নেই।');
    }

    public function test_a_cancelled_line_is_counted_with_its_own_document(): void
    {
        $product = $this->product();

        // ⓘ ঢুকল 10 × 10, তারপর একই কাগজের ":cancel" 4 × 10 টানা — জাল 60, খাতায় কিছু নেই → এক সারি, 60
        $costs = app(CostLayerService::class);
        $costs->receive(product: $product, qty: '10', unitCost: '10.00', sourceType: 'test.unposted', sourceId: 7002, documentNo: 'UNPOSTED-2');
        $costs->issue($product, '4', 'test.unposted:cancel', 7002, 'UNPOSTED-2');

        $rows = collect($this->rows())->where('document_no', 'UNPOSTED-2');

        $this->assertCount(1, $rows, '⛔ ":cancel" সারি আলাদা কাগজ হয়ে এসেছে।');
        $this->assertSame(['60', '0', '60'], $this->plain($rows->first()), '⛔ ঢোকা − টানা ভুল।');
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return array_map(fn ($r) => (array) $r, app(ReportEngine::class)->run('inventory.stock_vs_ledger', [
            'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString(),
        ], perPage: 5000)->rows);
    }

    /** @return list<string> মজুদ/খাতা/ফারাক, শেষের শূন্য ছাড়া */
    private function plain(array $row): array
    {
        return array_map(
            fn ($k) => rtrim(rtrim(bcadd((string) $row[$k], '0', 4), '0'), '.'),
            ['stock_value', 'ledger_value', 'difference'],
        );
    }

    private function sum($rows, string $key): string
    {
        return $rows->reduce(fn (string $c, $r) => bcadd($c, (string) $r[$key], 4), '0');
    }

    private function stockValue(): string
    {
        $in = (string) DB::table('inv_cost_layers')->where('company_id', $this->companyId)->sum(DB::raw('qty_in * unit_cost'));
        $out = (string) DB::table('inv_cost_layer_uses')->where('company_id', $this->companyId)->sum('amount');

        return bcsub(bcadd($in, '0', 4), bcadd($out, '0', 4), 4);
    }

    private function inventoryBalance(): string
    {
        $ids = Account::query()->where('code', StandardChart::INVENTORY)->get()
            ->flatMap(fn (Account $a) => $a->selfAndDescendants()->pluck('id'))->all();

        return bcadd((string) DB::table('ledger_entries')->where('company_id', $this->companyId)
            ->whereIn('account_id', $ids)->sum(DB::raw('debit - credit')), '0', 4);
    }

    private function product(): Product
    {
        return Product::query()->create([
            'code' => 'SVL-'.mb_substr(md5(microtime()), 0, 8),
            'name_en' => 'Stock vs ledger probe',
            'name_bn' => 'মজুদ বনাম খাতার নমুনা',
            'unit_id' => Unit::query()->orderBy('id')->firstOrFail()->id,
            'is_active' => true,
            'track_batch' => false,
        ]);
    }

    /** Dr মজুদ / Cr ভাড়া — জার্নাল, আর তার মজুদের খাতের সারিটা */
    private function journalIntoInventory(string $amount): LedgerEntry
    {
        $inventory = (int) StandardChart::find(StandardChart::INVENTORY)->id;
        $other = (int) StandardChart::find(StandardChart::RENT)->id;

        $voucher = app(VoucherService::class)->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'মজুদ বনাম খাতার দাবি'],
            [['account_id' => $inventory, 'debit' => $amount], ['account_id' => $other, 'credit' => $amount]],
        );
        app(VoucherService::class)->post($voucher);
        app(LedgerBalances::class)->forget();

        return LedgerEntry::query()->where('account_id', $inventory)->orderByDesc('id')->firstOrFail();
    }
}
