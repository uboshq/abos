<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ পাকা বিল মানে নিশ্চিত **আর** বন্ধ (`DocumentStatus::POSTED` একটা তালিকা) — রসিদ আর মূসক-৬.৩ দুটোই দেখায় (b3497d3a8)।
 * ⛔ আগে `where('status', POSTED)` তালিকার কেবল প্রথমটা (নিশ্চিত) ধরত, বন্ধ বিল চুপচাপ বাদ পড়ত।
 *
 * ভাঙার উপায়: [[RetailBooksController::receipts()]] বা [[MushakController::index()]]-এ `whereIn` আবার `where` হলে — বন্ধ বিলের পরীক্ষা লাল;
 * খসড়াও দেখালে — খসড়ার পরীক্ষা লাল।
 */
final class TheReceiptsAndMushakListClosedBillsTest extends TestCase
{
    use RefreshDatabase;

    private SalesInvoice $confirmed;

    private SalesInvoice $closed;

    private SalesInvoice $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $till = app(CashTillService::class)->create(['name_en' => 'Counter R', 'name_bn' => 'কাউন্টার R', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');

        $bill = fn (string $key): SalesInvoice => app(PosService::class)->checkout(
            ['warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id, 'paid' => '100', 'idempotency_key' => $key],
            [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
        )['invoice'];

        $this->confirmed = $bill('rc-1');
        $this->closed = $bill('rc-2');
        $this->draft = $bill('rc-3');

        // ⓘ পাতার ছাঁকনিই মাপা — বন্ধ/খসড়া হওয়ার পথ নয়
        SalesInvoice::query()->whereKey($this->closed->id)->update(['status' => DocumentStatus::CLOSED]);
        SalesInvoice::query()->whereKey($this->draft->id)->update(['status' => DocumentStatus::DRAFT]);
        $this->assertSame(DocumentStatus::CONFIRMED, $this->confirmed->fresh()->status, 'প্রস্তুতিটাই ভুল — কাউন্টারের বিল নিশ্চিত নয়।');
    }

    /** @param  callable(array<int, mixed>): string  $no */
    private function numbers(string $route, callable $no): array
    {
        return collect($this->get(route($route))->assertOk()->viewData('rows'))->map($no)->all();
    }

    public function test_the_receipts_page_lists_confirmed_and_closed_bills_but_not_drafts(): void
    {
        $nos = $this->numbers('pos.receipts', fn (array $row) => (string) $row[0]['text']);

        $this->assertContains($this->confirmed->document_no, $nos);
        $this->assertContains($this->closed->document_no, $nos, '⛔ বন্ধ বিল রসিদের পাতায় নেই — where(POSTED) ফিরে এসেছে?');
        $this->assertNotContains($this->draft->document_no, $nos, '⛔ খসড়া বিল রসিদের পাতায় এল।');
    }

    public function test_the_mushak_63_page_lists_confirmed_and_closed_bills_but_not_drafts(): void
    {
        $nos = $this->numbers('pos.mushak_63', fn (array $row) => (string) $row[0]);

        $this->assertContains($this->confirmed->document_no, $nos);
        $this->assertContains($this->closed->document_no, $nos, '⛔ বন্ধ বিল মূসক-৬.৩-এর তালিকায় নেই — where(POSTED) ফিরে এসেছে?');
        $this->assertNotContains($this->draft->document_no, $nos, '⛔ খসড়া বিল মূসক-৬.৩-এর তালিকায় এল।');

        // ⭐ তারিখের ছাঁকনি পাতায় আছে আর সত্যিই ছাঁকে (৩১ ডিসেম্বর ২০২৬)
        $old = $this->get(route('pos.mushak_63', ['to' => '2000-01-01']))->assertOk()->assertSee('data-filter-section', false);
        $this->assertCount(0, $old->viewData('rows'), '⛔ ২০০০ সাল পর্যন্ত চাইলেও আজকের বিল রইল।');
    }

    /**
     * ⛔ [[MushakController::show()]]-এর `$invoice->status === DocumentStatus::POSTED` — লেখা (string) বনাম তালিকা (array), তাই
     *   কখনো সত্যি নয়: কোনো বিলের মূসক-৬.৩ খোলে না (দেখা গেছে b3497d3a8-এ; ঠিক `in_array(..., POSTED, true)`)।
     */
    public function test_a_confirmed_or_closed_bills_mushak_63_opens_and_a_drafts_does_not(): void
    {
        $this->get(route('pos.mushak_63.show', $this->confirmed->id))->assertOk();
        $this->get(route('pos.mushak_63.show', $this->closed->id))->assertOk();
        $this->get(route('pos.mushak_63.show', $this->draft->id))->assertNotFound();
    }

    /**
     * ⭐ খুচরার বইয়েও খোঁজা আর কলামের মাথায় সাজানো (মালিক, ২ জানুয়ারি ২০২৭: *"প্রত্যেকটা তালিকাতে … সার্চ দিবা"*)।
     *
     * ভাঙার উপায়: [[RetailBooksController::bar()]] তুলে দিলে, বা ছাঁচের `sort` চাবি সরালে লাল।
     */
    public function test_the_receipts_are_searched_by_number_and_sorted_from_the_column_heads(): void
    {
        $no = fn ($page): array => collect($page->viewData('rows'))->map(fn (array $row) => (string) $row[0]['text'])->values()->all();

        $found = $this->get(route('pos.receipts', ['q' => $this->closed->document_no]))->assertOk()->assertSee('name="q"', false)
            ->assertDontSee('data-bar-find', false); // ⓘ পাতার নিজের খোঁজার খোপ (slot) না দিলে খালি খোপ আঁকা হয় না
        $this->assertSame([$this->closed->document_no], $no($found), '⛔ নম্বর খুঁজলে কেবল সেই রসিদ আসার কথা।');

        $this->confirmed->forceFill(['trx_date' => now()->subDays(3)->toDateString()])->saveQuietly();
        $oldest = $this->get(route('pos.receipts', ['sort' => 'std_oldest']))->assertOk()
            ->assertSee('aria-sort="ascending"', false)->assertSee('sort=std_high', false);
        $this->assertSame($this->confirmed->document_no, $no($oldest)[0], '⛔ পুরনো আগে চাইলে তিন দিন আগের রসিদ সবার উপরে থাকার কথা।');
    }
}
