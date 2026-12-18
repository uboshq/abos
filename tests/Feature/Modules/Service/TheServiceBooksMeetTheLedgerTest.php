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

        $cash = StandardChart::accountFor(StandardChart::CASH_IN_HAND);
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
}
