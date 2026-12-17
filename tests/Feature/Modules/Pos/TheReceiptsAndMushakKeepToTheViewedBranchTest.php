<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রসিদ আর মূসক-৬.৩-এর তালিকা হেডারের শাখা মানে — [[ScopedToUserBranch]] (বিলের নিজের ছাঁকনি)।
 *
 * ⓘ যা ধরে: এক শাখা বাছা থাকলে কেবল সেই শাখার বিল; হেডারে শাখা বদলালে আগেরটার বিল চলে যায়, নতুনটার আসে;
 *   "সব শাখা"-তে দুটোই। ⛔ অন্য শাখার বিলের মূসক-৬.৩ এক শাখা বাছা অবস্থায় খোলে না।
 *
 * ভাঙার উপায়: [[SalesInvoice]] থেকে `ScopedToUserBranch` সরালে, বা পাতা `withoutGlobalScopes()` ধরলে — শাখার পরীক্ষা লাল।
 */
final class TheReceiptsAndMushakKeepToTheViewedBranchTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $here;

    private int $away;

    private SalesInvoice $homeBill;

    private SalesInvoice $awayBill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->here);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'RM-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;

        $customer = Customer::query()->firstOrFail();
        $this->homeBill = $this->bill($customer, $this->here, DocumentStatus::CONFIRMED);
        $this->awayBill = $this->bill($customer, $this->away, DocumentStatus::CLOSED);
    }

    /** @return array<string, array{string, int}> route, কোন ঘরে নম্বর (রসিদে লিংকের লেখা, মূসকে সরল লেখা) */
    public static function pages(): array
    {
        return ['receipts' => ['pos.receipts', 1], 'mushak_63' => ['pos.mushak_63', 0]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_one_viewed_branch_shows_only_its_own_bills_and_switching_swaps_them(string $route, int $linked): void
    {
        $this->lookAtBranch($this->here);
        $nos = $this->numbers($route, $linked);
        $this->assertContains($this->homeBill->document_no, $nos);
        $this->assertNotContains($this->awayBill->document_no, $nos, '⛔ অন্য শাখার বিল দেখা গেল।');

        $this->lookAtBranch($this->away);
        $nos = $this->numbers($route, $linked);
        $this->assertContains($this->awayBill->document_no, $nos, 'হেডারে শাখা বদলালে নতুন শাখার বিল আসে।');
        $this->assertNotContains($this->homeBill->document_no, $nos, '⛔ শাখা বদলানোর পরেও আগের শাখার বিল রইল।');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_all_branches_shows_both(string $route, int $linked): void
    {
        $this->lookAtBranch(null);
        $nos = $this->numbers($route, $linked);

        $this->assertContains($this->homeBill->document_no, $nos);
        $this->assertContains($this->awayBill->document_no, $nos);
    }

    public function test_another_branchs_mushak_63_does_not_open_while_one_branch_is_viewed(): void
    {
        $this->lookAtBranch($this->here);
        $this->get(route('pos.mushak_63.show', $this->homeBill->id))->assertOk();
        $this->get(route('pos.mushak_63.show', $this->awayBill->id))->assertNotFound();
    }

    /** ⓘ হেডারে শাখা বাছা = ব্যবহারকারীর চলতি শাখা আর "সব শাখা" বন্ধ; null = "সব শাখা" */
    private function lookAtBranch(?int $branch): void
    {
        $this->owner->forceFill(['view_all_branches' => $branch === null, 'current_branch_id' => $branch ?? $this->here])->save();
        $this->owner = $this->owner->fresh();
        $this->actingAs($this->owner);
        CompanyContext::set($this->company->id, $branch ?? $this->here);
    }

    /** @return list<string> */
    private function numbers(string $route, int $linked): array
    {
        return collect($this->get(route($route))->assertOk()->viewData('rows'))
            ->map(fn (array $row) => (string) ($linked === 1 ? $row[0]['text'] : $row[0]))->values()->all();
    }

    private function bill(Customer $customer, int $branch, string $status): SalesInvoice
    {
        $bill = new SalesInvoice;
        $bill->forceFill([
            'document_no' => 'BR-'.uniqid(), 'customer_id' => $customer->id, 'branch_id' => $branch,
            'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '100', 'discount' => '0', 'tax' => '0', 'total' => '100', 'status' => $status,
        ])->save();

        return SalesInvoice::query()->withoutGlobalScopes()->findOrFail($bill->id);
    }
}
