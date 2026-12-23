<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\ApprovalFlow;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\CommissionClaim;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CommissionClaimService;
use App\Modules\Sales\Services\DirectSaleService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬ (CO-র সিদ্ধান্ত): কমিশন দাবি যিনি লিখতেন তিনিই মানতেন — সরবরাহকারীর পাওনা একজনের
 *   কথায় কমত, সীমা ছাড়ানো দাবিতেও (override থাকলে)। ⭐ অনুমোদন চালু থাকলে আরেকজন মানেন (মালিক বাদে); ⛔ বন্ধ মানে বন্ধ —
 *   তখন একজনেই (মালিক, ২২ ডিসেম্বর ২০২৬)।
 */
final class ACommissionClaimIsSettledByAnotherHandWhenApprovalsAreOnTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $maker;

    private User $checker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, (int) $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.commission_max_amount', 100000);
        app(SettingsService::class)->set('sales.commission_max_percent', 60);

        $this->maker = $this->person('claim-maker@abos.test');
        $this->checker = $this->person('claim-checker@abos.test');
    }

    private function person(string $email): User
    {
        $user = User::query()->create(['name' => $email, 'email' => $email, 'password' => 'Person-pass-2026', 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $this->company->id, fn () => $user->givePermissionTo(
            array_map(fn (string $k) => Permission::findOrCreate($k, 'web'), ['sales.commission.manage', 'sales.commission.override'])));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function approvals(bool $on): void
    {
        ApprovalFlow::query()->update(['is_active' => false]);
        // ⓘ ডেমোতে sales · discount ছক আগে থেকেই আছে — একই চাবিতে দ্বিতীয় সারি নয় (Mac run sl4: approval_flow_scope-এ ১০৬২)
        ApprovalFlow::query()->updateOrCreate(['company_id' => $this->company->id, 'module' => 'sales', 'action' => 'discount', 'document_type' => ''],
            ['threshold_amount' => null, 'is_active' => $on]);
        ApprovalEngine::flowsChanged();
        $this->app->forgetInstance(ApprovalEngine::class);
        $this->assertSame(! $on, app(ApprovalEngine::class)->isSwitchedOff('sales', 'commission_claim'), 'দৃশ্যটাই ভুল — অনুমোদনের অবস্থা বসেনি');
    }

    private function claimBy(User $user): CommissionClaim
    {
        $invoice = app(DirectSaleService::class)->complete(
            ['customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->value('id'),
                'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'), 'own_transport' => '1',
                DirectSaleService::REPEAT_FIELD => '1'],
            [['product_id' => Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->value('id'), 'qty' => '10', 'rate' => '100', 'free_qty' => '0']],
        )['invoice'];
        $this->assertInstanceOf(SalesInvoice::class, $invoice);

        $this->actingAs($user);

        return app(CommissionClaimService::class)->create([
            'customer_id' => $invoice->customer_id,
            'supplier_id' => Supplier::query()->firstOrFail()->id,
            'sales_invoice_id' => $invoice->id,
            'rate_percent' => '5',
        ]);
    }

    public function test_with_approvals_on_the_writer_cannot_settle_their_own_claim_but_another_hand_can(): void
    {
        $this->approvals(true);
        $claim = $this->claimBy($this->maker);

        try {
            app(CommissionClaimService::class)->settle($claim->fresh());
            $this->fail('⛔ অনুমোদন চালু, তবু নিজের লেখা দাবি নিজে মানলেন');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('claim', $e->errors());
        }
        $this->assertSame(CommissionClaim::PENDING, (string) $claim->fresh()->status);

        $this->actingAs($this->checker);
        app(CommissionClaimService::class)->settle($claim->fresh());
        $this->assertSame(CommissionClaim::SETTLED, (string) $claim->fresh()->status);
    }

    public function test_the_owner_may_settle_a_claim_they_wrote_even_with_approvals_on(): void
    {
        $this->approvals(true);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $claim = $this->claimBy($owner);

        app(CommissionClaimService::class)->settle($claim->fresh());
        $this->assertSame(CommissionClaim::SETTLED, (string) $claim->fresh()->status);
    }

    public function test_with_approvals_off_one_hand_writes_and_settles(): void
    {
        $this->approvals(false);
        $claim = $this->claimBy($this->maker);

        app(CommissionClaimService::class)->settle($claim->fresh());
        $this->assertSame(CommissionClaim::SETTLED, (string) $claim->fresh()->status, '⛔ বন্ধ মানে বন্ধ — একজনেই চলার কথা');
    }
}
