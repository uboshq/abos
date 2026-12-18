<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Http\Controllers\RmaController;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\RmaDesk;
use App\Modules\Service\Services\VanStock;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের সপ্তম তালিকা — হিসাব আর মজুদের সাথে মেলা: ফাঁক ২০১ ব্র্যান্ডের দাবির টাকার রসিদ (খসড়া), ২০২ কাজ শেষ বিল বাকি,
 *   ২০৩ ভ্যানের মাল গোনা (মজুদের গণনার খসড়া)।
 */
final class TheServiceBooksMeetTheLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->main = Warehouse::query()->where('is_default', true)->whereNotNull('branch_id')->firstOrFail();
        CompanyContext::set($company->id, (int) $this->main->branch_id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    private function job(string $kind, string $status, array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-BK-'.uniqid(), 'received_at' => now(),
            'intake_kind' => $kind, 'status' => $status, 'customer_name' => 'Books '.uniqid(), 'customer_phone' => '01700000201',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    /** ⭐ ফাঁক ২০১ — এল টাকার রসিদ খসড়া হয় (খাতায় কিছু বসে না), একবারই; মেলানোর ঘরে "খসড়া" দেখায় */
    public function test_claim_money_gets_a_draft_receipt_once(): void
    {
        $job = $this->job(JobCard::OWN_REPAIR, JobCard::DELIVERED, ['claim_amount' => '1000', 'claim_received' => '800', 'claim_state' => 'settled', 'claim_opened_on' => now()->toDateString()]);
        $none = $this->job(JobCard::OWN_REPAIR, JobCard::DELIVERED, ['claim_amount' => '500', 'claim_state' => 'open']);
        $this->assertSame('800.0000', RmaController::booksMatch()['unbooked']);

        // ⓘ ডেমো কোম্পানির ছকে ১১০১ নাও থাকতে পারে — যেকোনো সক্রিয় টাকার খাত (বুক করার পর্দা যা দেয়)
        $cash = \App\Modules\Accounts\Models\Account::query()->whereIn('money_kind', \App\Modules\Accounts\Models\Account::MONEY_KINDS)
            ->where('is_group', false)->where('is_active', true)->orderBy('code')->firstOrFail();
        $this->get(route('service.claim.index', ['state' => 'all']))->assertOk()->assertSee('data-claim-book', false);
        $this->post(route('service.claim.book'), ['money_account_id' => $cash->id])->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertNotNull($job->claim_voucher_id);
        $this->assertNull($none->fresh()->claim_voucher_id, '⛔ টাকা না আসা দাবির রসিদ হলো।');
        $voucher = Voucher::query()->findOrFail($job->claim_voucher_id);
        $this->assertTrue($voucher->isDraft(), '⛔ রসিদ নিজে পাকা হলো — হিসাবরক্ষক দেখার আগেই খাতায়।');
        $this->assertSame(Voucher::RECEIPT, $voucher->type);
        $books = RmaController::booksMatch();
        $this->assertSame('800.0000', $books['draft']);
        $this->assertSame('0', $books['unbooked']);

        $this->expectException(ValidationException::class);
        app(RmaDesk::class)->book($job, (int) $cash->id);
    }

    /** ⭐ ফাঁক ২০২ — টাকার কাজ প্রস্তুত অথচ বিল নেই → তালিকায়, অঙ্কসহ; ওয়ারেন্টির কাজ নয় */
    public function test_finished_paid_work_without_a_bill_is_listed(): void
    {
        $paid = $this->job(JobCard::OWN_PAID, JobCard::READY, ['outcome' => JobCard::DECLINED, 'diagnosis_fee' => '300']);
        $warranty = $this->job(JobCard::OWN_REPAIR, JobCard::READY, ['outcome' => JobCard::REPAIRED]);

        $this->get(route('service.unbilled'))->assertOk()
            ->assertSee('data-unbilled-row="'.$paid->id.'"', false)
            ->assertDontSee('data-unbilled-row="'.$warranty->id.'"', false)
            ->assertSee('data-unbilled-total', false);
    }

    /** ⭐ ফাঁক ২০৩ — ভ্যানের খাতার সংখ্যা পাশে, গোনা লিখলে মজুদের গণনার খসড়া; মজুদ তখনই বদলায় না */
    public function test_the_van_count_makes_a_stock_count_draft(): void
    {
        $user = User::factory()->create(['name' => 'Van Counter', 'is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => $this->main->branch_id]);
        $user->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $tech = Technician::query()->create(['branch_id' => $this->main->branch_id, 'user_id' => $user->id, 'is_active' => true]);
        $van = app(VanStock::class)->open($tech);
        $part = Product::query()->where('track_batch', false)->where('track_serial', false)->orderBy('id')->get()->first(fn (Product $p) => ! $p->isService());
        app(StockService::class)->move(product: $part, warehouse: $van, sourceType: 'test_opening', sourceId: 1, floor: '5', date: now());
        app(CostLayerService::class)->receive($part, '5', '300', 'test_opening', 1, 'OPEN-1', now());

        $sheet = app(VanStock::class)->countSheet($tech->fresh());
        $row = collect($sheet)->first(fn (array $r) => (int) $r['product']->id === (int) $part->id);
        $this->assertNotNull($row);
        $this->assertSame(0, bccomp('5', $row['book'], 4));

        $this->get(route('service.technician.van', ['technician' => $tech->id]))->assertOk()->assertSee('data-van-count-row="'.$part->id.'"', false);
        $this->post(route('service.technician.van.count', ['technician' => $tech->id]), ['counted' => [$part->id => '']])->assertSessionHasErrors('counted');
        $this->post(route('service.technician.van.count', ['technician' => $tech->id]), ['counted' => [$part->id => '4']])->assertSessionHasNoErrors();

        $paper = StockCount::query()->where('warehouse_id', $van->id)->latest('id')->firstOrFail();
        $this->assertSame(\App\Core\Support\DocumentStatus::DRAFT, (string) $paper->status);
        $this->assertSame(0, bccomp('5', app(StockService::class)->statesFor($part, $van)['on_hand'], 4), '⛔ অনুমোদনের আগেই মজুদ বদলাল।');
    }

    /** ⭐ ফাঁক ২০৪ — ফেরতের অবস্থা: কাগজ খসড়া, টাকা ফেরতে দায় কমেছে, বদলির অপেক্ষা → এসেছে; পাতা খোলে */
    public function test_a_part_return_says_where_it_stands_with_the_supplier(): void
    {
        $credit = new \App\Modules\Service\Models\PartReturn(['outcome' => 'credit']);
        $this->assertSame('not_sent', $credit->settlement());
        $credit->setRelation('purchaseReturn', new \App\Modules\Purchase\Models\PurchaseReturn(['status' => 'confirmed', 'total' => '450']));
        $this->assertSame('credited', $credit->settlement());

        $swap = new \App\Modules\Service\Models\PartReturn(['outcome' => 'replacement']);
        $swap->setRelation('purchaseReturn', new \App\Modules\Purchase\Models\PurchaseReturn(['status' => 'confirmed']));
        $this->assertSame('awaiting_replacement', $swap->settlement());
        $swap->replacement_in_at = now();
        $this->assertSame('replaced', $swap->settlement());
        $swap->setRelation('purchaseReturn', new \App\Modules\Purchase\Models\PurchaseReturn(['status' => 'cancelled']));
        $this->assertSame('cancelled', $swap->settlement());

        $this->get(route('service.part_returns', ['show' => 'all']))->assertOk()->assertSee(__('service::field.part_returns_title'));
    }

    /** ⭐ ফাঁক ২০৫, ২০৬ — হাতে থাকা জামানত সার্ভিসের হিসাবে ওঠে; খাতে না থাকলে পার্থক্য ঠিক ততটা; পাতা দেখায় */
    public function test_service_liabilities_are_matched_with_the_accounts(): void
    {
        $ledger = app(\App\Modules\Accounts\Services\CashOnHand::class);
        $before = \App\Modules\Service\Http\Controllers\BooksMatchController::deposits($ledger);
        $job = $this->job(JobCard::OWN_PAID, JobCard::IN_REPAIR);
        $loaner = \App\Modules\Service\Models\Loaner::query()->create(['branch_id' => CompanyContext::branchId(), 'name' => 'Loaner 205', 'status' => 'out']);
        $issue = \App\Modules\Service\Models\LoanerIssue::query()->create(['loaner_id' => $loaner->id, 'job_card_id' => $job->id, 'issued_at' => now(),
            'deposit_amount' => '500', 'issued_by' => $this->owner->id]);
        $issue->forceFill(['deposit_voucher_id' => 99999999])->save();

        $after = \App\Modules\Service\Http\Controllers\BooksMatchController::deposits($ledger);
        $this->assertSame(0, bccomp(bcadd($before['service'], '500', 4), $after['service'], 4));
        $this->assertSame(0, bccomp(bcsub($before['gap'], '500', 4), $after['gap'], 4), '⛔ খাতে নেই এমন জামানত পার্থক্যে দেখাল না।');
        $this->assertArrayHasKey('expired', \App\Modules\Service\Http\Controllers\BooksMatchController::packages($ledger));

        $this->get(route('service.books'))->assertOk()->assertSee('data-books-deposits', false)->assertSee('data-books-packages', false)
            ->assertSee('data-held-deposit="'.$issue->id.'"', false);
    }

    /** ⭐ ফাঁক ২০৭, ২০৮ — বাইরের মেরামতের খরচ আর কমিশনের টাকা দেওয়ার খসড়া ভাউচার; একবারই; খাতায় তখনই কিছু বসে না */
    public function test_outside_repair_cost_and_commission_get_draft_payments(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::IN_REPAIR);
        $sublet = \App\Modules\Service\Models\JobSublet::query()->create(['job_card_id' => $job->id, 'vendor_name' => 'Board Lab', 'work' => 'Reball',
            'cost' => '700', 'sent_at' => now()->subDays(3), 'returned_at' => now()]);
        // ⓘ ডেমো কোম্পানির ছকে ১১০১ নাও থাকতে পারে — যেকোনো সক্রিয় টাকার খাত (বুক করার পর্দা যা দেয়)
        $cash = \App\Modules\Accounts\Models\Account::query()->whereIn('money_kind', \App\Modules\Accounts\Models\Account::MONEY_KINDS)
            ->where('is_group', false)->where('is_active', true)->orderBy('code')->firstOrFail();
        $expense = \App\Modules\Accounts\Models\Account::query()->where('type', \App\Modules\Accounts\Models\Account::EXPENSE)->where('is_group', false)->where('is_active', true)->firstOrFail();

        $this->get(route('service.costs'))->assertOk()->assertSee('data-cost-row="sublet-'.$sublet->id.'"', false)->assertSee('data-cost-state="unbooked"', false);
        $this->post(route('service.costs.book'), ['kind' => 'sublet', 'ids' => [$sublet->id], 'money_account_id' => $cash->id, 'expense_account_id' => $cash->id])
            ->assertSessionHasErrors('expense_account_id');
        $this->post(route('service.costs.book'), ['kind' => 'sublet', 'ids' => [$sublet->id], 'money_account_id' => $cash->id, 'expense_account_id' => $expense->id])
            ->assertSessionHasNoErrors();
        $voucher = Voucher::query()->findOrFail($sublet->fresh()->voucher_id);
        $this->assertTrue($voucher->isDraft(), '⛔ খরচের ভাউচার নিজে পাকা হলো।');
        $this->assertSame(Voucher::PAYMENT, $voucher->type);
        $this->assertSame(now()->toDateString(), \Illuminate\Support\Carbon::parse($voucher->trx_date)->toDateString()); // ⓘ ফেরার দিন
        // ⓘ abos-64 — খসড়ার অঙ্ক পর্দায় বদলালে "অঙ্ক মেলে না"
        \App\Modules\Accounts\Models\VoucherLine::query()->where('voucher_id', $voucher->id)->where('debit', '>', 0)->update(['debit' => '650']);
        $this->assertSame('mismatch', \App\Modules\Service\Services\CostBooking::state($voucher->fresh('lines'), '700'));
        $this->assertSame('draft', \App\Modules\Service\Services\CostBooking::state($voucher->fresh(), null));
        $this->post(route('service.costs.book'), ['kind' => 'sublet', 'ids' => [$sublet->id], 'money_account_id' => $cash->id, 'expense_account_id' => $expense->id])
            ->assertSessionHasErrors('ids');

        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        $payout = \App\Modules\Service\Models\CommissionPayout::query()->create(['technician_id' => $tech->id, 'period_from' => now()->subMonth()->toDateString(),
            'period_to' => now()->toDateString(), 'jobs' => 3, 'amount' => '1200', 'paid_by' => $this->owner->id, 'paid_at' => now()]);
        $v = app(\App\Modules\Service\Services\CostBooking::class)->book('payout', (int) $payout->id, $cash, $expense);
        $this->assertSame((int) $v->id, (int) $payout->fresh()->voucher_id);
        $this->assertTrue($v->isDraft());
    }

    /** ⭐ ফাঁক ২০৯ — অনুমোদিত ভ্যান গণনার কম পড়া টেকনিশিয়ান ধরে, খরচের দামে */
    public function test_van_shrinkage_is_shown_per_technician(): void
    {
        $user = User::factory()->create(['name' => 'Shrink Tech', 'is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => $this->main->branch_id]);
        $user->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $tech = Technician::query()->create(['branch_id' => $this->main->branch_id, 'user_id' => $user->id, 'is_active' => true]);
        $van = app(VanStock::class)->open($tech);
        $part = Product::query()->orderBy('id')->get()->first(fn (Product $p) => ! $p->isService());
        $count = StockCount::query()->create(['branch_id' => $this->main->branch_id, 'document_no' => 'SC-T209', 'kind' => StockCount::KIND_COUNT,
            'count_date' => now()->toDateString(), 'warehouse_id' => $van->id, 'status' => \App\Core\Support\DocumentStatus::CONFIRMED, 'created_by' => $this->owner->id]);
        \App\Modules\Inventory\Models\StockCountLine::query()->create(['stock_count_id' => $count->id, 'product_id' => $part->id,
            'book_qty' => '5', 'counted_qty' => '3', 'difference' => '-2', 'unit_cost' => '300']);

        $this->get(route('service.van_shrinkage'))->assertOk()->assertSee('data-shrink-row="'.$tech->id.'"', false)
            ->assertSee(\App\Core\Support\Money::format('600'));
    }

    /** ⭐ ফাঁক ২১০–২১২ — দাবি না করা ওয়ারেন্টি খরচ (দাবি খোলা হলে বাদ), রাখার খরচের ভাগ, বিশেষ অর্ডারের কাজ */
    public function test_money_and_parts_held_up_are_listed(): void
    {
        $unclaimed = $this->job(JobCard::OWN_REPAIR, JobCard::DELIVERED, ['parts_issue_cost' => '450', 'parts_issued_at' => now()]);
        $claimed = $this->job(JobCard::OWN_REPAIR, JobCard::DELIVERED, ['parts_issue_cost' => '300', 'parts_issued_at' => now(), 'claim_state' => 'open', 'claim_amount' => '300']);
        $waiting = $this->job(JobCard::OWN_PAID, JobCard::AWAITING_PARTS);
        $waiting->forceFill(['special_order_id' => 99999999])->saveQuietly(); // ⓘ ঘরটা ক্রয়ের সেবা বসায়, ফর্ম নয় — fillable নয়

        $this->get(route('service.loose_ends'))->assertOk()
            ->assertSee('data-unclaimed-row="'.$unclaimed->id.'"', false)
            ->assertDontSee('data-unclaimed-row="'.$claimed->id.'"', false)
            ->assertSee('data-loose-storage', false)
            ->assertSee('data-order-row="'.$waiting->id.'"', false)
            ->assertSee('data-order-state="asked"', false);
    }

    /** ⭐ ফাঁক ২১৩, ২১৪ — বন্ধ কাজের নামে ধরা মাল (এক চাপে ছাড়া; খোলা কাজে নয়), আর বন্ধ কাজের ধার যন্ত্র */
    public function test_stock_held_and_loaners_out_on_closed_jobs(): void
    {
        $part = Product::query()->where('track_batch', false)->where('track_serial', false)->orderBy('id')->get()->first(fn (Product $p) => ! $p->isService());
        app(StockService::class)->move(product: $part, warehouse: $this->main, sourceType: 'test_opening', sourceId: 1, floor: '10', date: now());
        $closed = $this->job(JobCard::OWN_PAID, JobCard::CANCELLED);
        $open = $this->job(JobCard::OWN_PAID, JobCard::IN_REPAIR);
        foreach ([$closed, $open] as $j) {
            app(StockService::class)->move(product: $part, warehouse: $this->main, sourceType: \App\Modules\Service\Services\JobParts::SOURCE, sourceId: (int) $j->id,
                reserved: '1', date: now(), documentNo: $j->document_no); // ⓘ JobParts::reserve()-এর একই পথ
        }
        $stuck = \App\Modules\Service\Http\Controllers\LooseEndsController::stuckHolds();
        $this->assertNotNull($stuck->first(fn (array $r) => (int) $r['job']->id === (int) $closed->id));
        $this->assertNull($stuck->first(fn (array $r) => (int) $r['job']->id === (int) $open->id), '⛔ চলতি কাজের ধরা মাল আটকে থাকা বলে দেখাল।');
        $this->post(route('service.loose_ends.release', ['job' => $open->id]))->assertStatus(422);
        $this->post(route('service.loose_ends.release', ['job' => $closed->id]))->assertRedirect(route('service.loose_ends'))->assertSessionHasNoErrors();
        $this->assertSame([], app(\App\Modules\Service\Services\JobParts::class)->held($closed));
        $this->assertNotSame([], app(\App\Modules\Service\Services\JobParts::class)->held($open));

        $loaner = \App\Modules\Service\Models\Loaner::query()->create(['branch_id' => CompanyContext::branchId(), 'name' => 'Loaner 214', 'status' => 'out']);
        $issue = \App\Modules\Service\Models\LoanerIssue::query()->create(['loaner_id' => $loaner->id, 'job_card_id' => $closed->id, 'issued_at' => now()->subDays(4),
            'deposit_amount' => '0', 'issued_by' => $this->owner->id]);
        $this->get(route('service.loose_ends'))->assertOk()->assertSee('data-loaner-out="'.$issue->id.'"', false);
    }

    /** ⭐ ফাঁক ২১৫ — মাস শেষের তালিকা: সব মেলানো এক পাতায়, বাকি থাকলে গোনা */
    public function test_the_month_end_checklist_counts_what_is_open(): void
    {
        $this->job(JobCard::OWN_PAID, JobCard::READY, ['outcome' => JobCard::DECLINED, 'diagnosis_fee' => '300']);
        $items = collect(\App\Modules\Service\Http\Controllers\MonthEndController::items(app(\App\Modules\Accounts\Services\CashOnHand::class)))->keyBy('key');
        $this->assertCount(10, $items);
        $this->assertGreaterThanOrEqual(1, $items['unbilled']['count']);
        $this->get(route('service.month_end'))->assertOk()->assertSee('data-month-end-item="unbilled"', false)->assertSee('data-month-end-item="packages"', false);
    }
}
