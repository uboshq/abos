<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherApproval;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Accounts\Services\VoucherSigning;
use App\Modules\Accounts\Services\VoucherWriter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ ভাউচার লেখার পথও সই-অপেক্ষার উত্তর নেয় [[VoucherApproval::waitFor()]] থেকে, নিজে `pending` গুনে নয় (CO, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বাসি অনুরোধ (অনুরোধের পরে কাগজ বদলেছে) বোর্ডে খসড়া — তাই সইকারী সেই কাগজ বদলালে সেটা "সইকারীর নিজের বদল" নয়: লেখকের পথে যায়,
 * পুরনো অনুরোধ উঠে যায় ([[VoucherApproval::stopping()]])। ⛔ আগে সইকারী বাসি অনুরোধেই বদলে সই দিতেন — যে অনুরোধ আর এই কাগজের নয়।
 * ⓘ টাটকা অনুরোধে সব আগের মতো ([[ASignerSendsBackOrCorrectsOnlyTheTextTest]])।
 */
final class AStaleRequestIsNotTheSignersOwnTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $signer;

    private User $writer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set(VoucherService::MAKER_CHECKER, false);

        $this->signer = $this->person(['approval.view', 'approval.decide', 'accounts.voucher.view', 'accounts.voucher.update']);
        $this->writer = $this->person(['approval.view', 'accounts.voucher.view', 'accounts.voucher.create', 'accounts.voucher.update']);
    }

    public function test_the_owner_editing_a_stale_request_does_not_sign_on_it(): void
    {
        $this->signedBy($this->owner);
        [$voucher, $asked] = $this->waiting('500');
        $asked->forceFill(['state_hash' => str_repeat('0', 64)])->save();
        $this->assertSame(VoucherSigning::STALE, app(VoucherApproval::class)->waitFor($this->reread($voucher)), 'দৃশ্যটাই বানানো যায়নি — অনুরোধটা বাসি হয়নি।');

        $this->as($this->owner);
        $this->rewrite($voucher, '700', narration: 'মালিক বদলালেন');

        $old = $asked->fresh();
        $this->assertSame(Approval::CANCELLED, $old->status, '⛔ বাসি অনুরোধটা রয়ে গেল — সইকারী পুরনো অনুরোধেই বদলে সই দিতেন।');
        $this->assertTrue((bool) (((array) $old->payload)['stale'] ?? false), 'পুরনোটা "বাসি" বলে তোলা হয়নি।');
        $this->assertFalse(AuditTrail::query()->forRecord(Voucher::class, $voucher->id)->where('action', 'edited_by_signer')->exists(),
            '⛔ বাসি অনুরোধে বদলটা "সইকারীর নিজের বদল" ধরা হলো।');
        $this->assertNotSame(VoucherSigning::STALE, app(VoucherApproval::class)->waitFor($this->reread($voucher)), '⛔ কাগজ বাসি অনুরোধেই পড়ে রইল।');
    }

    public function test_a_draft_save_on_a_stale_request_still_asks_again(): void
    {
        $this->signedBy($this->signer);
        [$voucher, $asked] = $this->waiting('500');
        $asked->forceFill(['state_hash' => str_repeat('0', 64)])->save();

        $this->as($this->writer);
        [$a, $b] = $this->accounts();
        app(VoucherWriter::class)->update($this->reread($voucher), ['narration' => 'খসড়ায় রাখা'],
            [['account_id' => $a->id, 'debit' => '600', 'credit' => '0'], ['account_id' => $b->id, 'debit' => '0', 'credit' => '600']],
            asDraft: true);

        $this->assertSame(Approval::CANCELLED, $asked->fresh()->status, '⛔ খসড়ায় রাখায় বাসি অনুরোধটা রয়ে গেল।');
        $this->assertSame(VoucherSigning::AWAITING, app(VoucherApproval::class)->waitFor($this->reread($voucher)), '⛔ নতুন কাগজে নতুন করে চাওয়া হয়নি।');
    }

    // ── হাতিয়ার ([[ASignerSendsBackOrCorrectsOnlyTheTextTest]]-এর একই) ──────────────────

    private function signedBy(User $approver): void
    {
        $flow = ApprovalFlow::create(['company_id' => $this->company->id, 'module' => 'accounts', 'action' => 'journal', 'is_active' => true]);
        ApprovalFlowStep::create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => 'user', 'approver_id' => $approver->id]);
    }

    /** @return array{0: Voucher, 1: Approval} */
    private function waiting(string $amount): array
    {
        [$a, $b] = $this->accounts();

        $this->as($this->writer);
        [$voucher] = app(VoucherWriter::class)->store(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'প্রথম লেখা', 'branch_id' => CompanyContext::branchId()],
            [['account_id' => $a->id, 'debit' => $amount, 'credit' => '0'], ['account_id' => $b->id, 'debit' => '0', 'credit' => $amount]],
            asDraft: false,
        );

        $asked = Approval::query()->where('approvable_type', Voucher::class)->where('approvable_id', $voucher->id)->sole();
        $this->assertSame(Approval::PENDING, $asked->status, 'প্রস্তুতি — সই চাওয়ার কথা');

        return [$voucher, $asked];
    }

    private function rewrite(Voucher $voucher, string $amount, ?Account $account = null, ?string $narration = null): void
    {
        [$a, $b] = $this->accounts();

        app(VoucherWriter::class)->update($this->reread($voucher), $narration === null ? [] : ['narration' => $narration],
            [['account_id' => ($account ?? $a)->id, 'debit' => $amount, 'credit' => '0'], ['account_id' => $b->id, 'debit' => '0', 'credit' => $amount]],
            asDraft: false);
    }

    /** @return list<Account> */
    private function accounts(): array
    {
        return Account::query()->postable()->active()->whereNull('money_kind')->where('code', 'like', '5%')->orderBy('code')->take(3)->get()->all();
    }

    private function reread(Voucher $voucher): Voucher
    {
        return Voucher::query()->withoutGlobalScope('user-branch')->findOrFail($voucher->id);
    }

    private function as(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($user->fresh());
    }

    /** @param  list<string>  $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->companies()->attach($this->company, ['is_active' => true]);
        $user->forceFill(['current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id])->save();
        CompanyContext::forCompany($this->company->id, fn () => $user->givePermissionTo(
            array_map(fn (string $k) => Permission::findOrCreate($k, 'web'), $keys)));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
