<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Sync\SyncService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SyncChange;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ লাইভ, ৪ ডিসেম্বর ২০২৬ — ফোন থেকে আসা ৮টা রসিদের (RCV-0665…0672, ৳৩,১৫,৬৪০) মাথায় গ্রাহক, অন্য পাশে "কর্মীর অগ্রিম" (১১৩১)।
 * ঐ খাত গ্রাহক রাখে না, তাই খাতায় পক্ষ বসেনি আর গ্রাহকের লেজারে টাকা ওঠেনি — মালিক: "পার্টির লেজারে অ্যাড হয় নাই"।
 * ⭐ এখন গ্রাহকের রসিদে গ্রাহকের খাত ছাড়া অন্য খাত এলে সার্ভার বাংলায় থামায় — ওয়েবে, ফোনেও; খাত না পাঠালে আগের মতো প্রাপ্যে বসে।
 */
final class ACustomersReceiptMissedTheirLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
    }

    /** @return array<string, mixed> */
    private function receipt(?int $fromAccount): array
    {
        $shop = Customer::query()->orderBy('id')->firstOrFail();
        $cash = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();

        return array_filter([
            'type' => Voucher::RECEIPT, 'trx_date' => now()->toDateString(), 'narration' => 'বাকি আদায়',
            'party_type' => 'customer', 'party_id' => $shop->id,
            'from_account_id' => $fromAccount, 'to_account_id' => $cash->id,
            'amount' => '50000', 'instrument' => 'cash', 'save_as_draft' => '1',
        ], fn (mixed $v): bool => $v !== null);
    }

    public function test_the_web_refuses_a_customers_receipt_on_the_employee_advance(): void
    {
        $advance = StandardChart::find(StandardChart::EMPLOYEE_ADVANCE);

        $this->post(route('accounts.voucher.store', Voucher::RECEIPT), $this->receipt($advance->id))
            ->assertSessionHasErrors('from_account_id');
        $this->assertSame(0, Voucher::query()->count(), '⛔ গ্রাহকের রসিদ কর্মীর অগ্রিমে বসল — লেজারে উঠত না।');
        $this->assertStringContainsString('গ্রাহক', (string) session('errors')->first('from_account_id'), 'কারণ বাংলায়, পক্ষের নামে।');
    }

    public function test_without_an_account_the_receipt_still_lands_on_the_receivable(): void
    {
        $this->post(route('accounts.voucher.store', Voucher::RECEIPT), $this->receipt(null))->assertSessionHasNoErrors();

        $voucher = Voucher::query()->latest('id')->with('lines.account')->firstOrFail();
        $credit = $voucher->lines->firstWhere(fn ($l) => bccomp((string) $l->credit, '0', 4) > 0);
        $this->assertSame(StandardChart::RECEIVABLE, (string) $credit->account->code, '⛔ সাধারণ বাকি আদায় প্রাপ্যে বসেনি।');
        $this->assertTrue($credit->account->takesParty('customer'));
    }

    public function test_the_phone_is_refused_the_same_way_and_the_good_row_goes_through(): void
    {
        $advance = StandardChart::find(StandardChart::EMPLOYEE_ADVANCE);
        $sync = app(SyncService::class);
        $row = fn (string $id, array $payload): array => ['changeId' => $id, 'entityType' => 'Voucher', 'operation' => 'CREATE', 'payloadJson' => json_encode($payload)];

        $out = $sync->push($this->owner->fresh(), 'phone-r', 'accounts', [
            $row('bad-1', $this->receipt($advance->id)),
            $row('good-1', $this->receipt(null)),
        ]);

        $this->assertSame(SyncChange::REJECTED, $out[0]['status'] ?? null, '⛔ ফোনের ভুল-খাতের রসিদ জমা হলো।');
        $this->assertSame(1, Voucher::query()->count(), '⛔ ভালো সারিটা আটকাল, নয়তো খারাপটা ঢুকল।');
        $credit = Voucher::query()->firstOrFail()->lines()->where('credit', '>', 0)->with('account')->firstOrFail();
        $this->assertSame(StandardChart::RECEIVABLE, (string) $credit->account->code);
    }
}
