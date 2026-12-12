<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\PriceChange;
use App\Modules\Inventory\Models\PriceChangeLine;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\PriceChanges;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ একসাথে বিক্রয় দাম বদল অনুমোদনে ([[PriceChanges]], 12 Dec 2026) — কোঅর্ডিনেটরের শর্ত ঘ: একই [[SalesPriceSetter]]।
 *
 * ⓘ অনুমোদনের আগে দাম এক পয়সাও নড়ে না; শেষ অনুমোদনে বসে, অডিটে "আগের → নতুন (PCH-…)"; "না" হলে কিছুই নয়; কাগজ তোলার পরে অন্য পথে
 * বদলানো দাম চুপচাপ মোছে না; ছক বন্ধ থাকলে কেবল মালিক সরাসরি।
 */
final class APriceChangeWaitsForItsApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $clerk;

    private User $manager;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();

        $this->clerk = $this->staffWith(['inventory.view']);
        $this->manager = $this->staffWith(['inventory.view']);

        [$this->a, $this->b] = Product::query()->orderBy('id')->take(2)->get()->all();
        $this->a->forceFill(['sale_price' => '100'])->save();
        $this->b->forceFill(['sale_price' => '200'])->save();
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_nothing_moves_before_the_approval_and_the_last_approval_sets_every_price_through_the_one_setter(): void
    {
        $this->flow();
        $change = app(PriceChanges::class)->raise([$this->a->id => '110', $this->b->id => '190.50'], 'ঈদের দাম', $this->clerk);

        $this->assertSame(PriceChange::PENDING, $change->status);
        $this->assertNotNull($change->approval_id, '⛔ অনুমোদনের অনুরোধ ওঠেনি।');
        $this->assertSame(0, bccomp('100', (string) $this->a->fresh()->sale_price, 4), '⛔ অনুমোদনের আগেই দাম বসে গেল।');
        $this->assertSame(0, AuditTrail::query()->where('action', 'price_changed')->count());

        $sheet = $change->signingSheet();
        $this->assertCount(2, $sheet['rows'], '⛔ অনুমোদনকারী সব সারি দেখেন না।');

        app(ApprovalEngine::class)->approve(Approval::query()->findOrFail($change->approval_id), $this->manager);

        $this->assertSame(0, bccomp('110', (string) $this->a->fresh()->sale_price, 4), '⛔ শেষ অনুমোদনের পরেও দাম বসেনি।');
        $this->assertSame(0, bccomp('190.5', (string) $this->b->fresh()->sale_price, 4));
        $this->assertSame(PriceChange::APPLIED, $change->fresh()->status);

        $audit = AuditTrail::query()->where('action', 'price_changed')->where('auditable_id', $this->a->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString($change->number(), (string) $audit->reason, '⛔ অডিটে কোন কাগজ, তা নেই।');
        $this->assertStringContainsString('100', (string) $audit->reason);
        $this->assertStringContainsString('110', (string) $audit->reason);
        $this->assertTrue(AuditTrail::query()->where('action', 'price_change_applied')->where('auditable_id', $change->id)->exists());
    }

    public function test_a_no_changes_nothing_and_a_price_moved_meanwhile_is_left_alone(): void
    {
        $this->flow();
        $no = app(PriceChanges::class)->raise([$this->a->id => '150'], 'চাই', $this->clerk);
        app(ApprovalEngine::class)->reject(Approval::query()->findOrFail($no->approval_id), $this->manager, 'এখন নয়');
        $this->assertSame(PriceChange::REJECTED, $no->fresh()->status);
        $this->assertSame(0, bccomp('100', (string) $this->a->fresh()->sale_price, 4), '⛔ "না"-র পরেও দাম বদলাল।');

        $change = app(PriceChanges::class)->raise([$this->a->id => '120', $this->b->id => '220'], 'চাই', $this->clerk);
        $this->b->forceFill(['sale_price' => '205'])->save();

        app(ApprovalEngine::class)->approve(Approval::query()->findOrFail($change->approval_id), $this->manager);

        $this->assertSame(0, bccomp('120', (string) $this->a->fresh()->sale_price, 4));
        $this->assertSame(0, bccomp('205', (string) $this->b->fresh()->sale_price, 4), '⛔ মাঝে বদলানো দাম অনুমোদনকারীর না-পড়া দামে মুছে গেল।');
        $this->assertSame(PriceChangeLine::MOVED, $change->lines()->where('product_id', $this->b->id)->value('outcome'));
        $this->assertNotNull($change->fresh()->note);
    }

    public function test_without_a_flow_only_the_owner_sets_prices_and_bad_papers_are_refused(): void
    {
        foreach ([
            'অনুমোদন ছাড়া কর্মী' => fn () => app(PriceChanges::class)->raise([$this->a->id => '130'], 'চাই', $this->clerk),
            'কারণ নেই' => fn () => app(PriceChanges::class)->raise([$this->a->id => '130'], ' ', $this->owner),
            'দাম শূন্য' => fn () => app(PriceChanges::class)->raise([$this->a->id => '0'], 'চাই', $this->owner),
            'দাম 1e5' => fn () => app(PriceChanges::class)->raise([$this->a->id => '1e5'], 'চাই', $this->owner),
            'কিছুই বদলায় না' => fn () => app(PriceChanges::class)->raise([$this->a->id => '100'], 'চাই', $this->owner),
            'অজানা পণ্য' => fn () => app(PriceChanges::class)->raise([999999 => '10'], 'চাই', $this->owner),
        ] as $why => $try) {
            try {
                $try();
                $this->fail("⛔ {$why} — তবু কাগজ উঠল।");
            } catch (ValidationException) {
                // প্রত্যাশিত
            }
        }

        $this->assertSame(0, PriceChange::query()->count(), '⛔ থামা কাগজ সারি ফেলে গেল।');

        $change = app(PriceChanges::class)->raise([$this->a->id => '130'], 'মালিক নিজে', $this->owner);
        $this->assertSame(PriceChange::APPLIED, $change->status);
        $this->assertSame(0, bccomp('130', (string) $this->a->fresh()->sale_price, 4));
    }

    private function flow(): void
    {
        $flow = ApprovalFlow::create(['module' => 'inventory', 'action' => 'price_change', 'threshold_amount' => null, 'is_active' => true]);
        ApprovalFlowStep::create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->manager->id]);
    }

    /** @param  list<string>  $keys */
    private function staffWith(array $keys): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);

        CompanyContext::forCompany($this->company->id, function () use ($user, $keys): void {
            $r = Role::create(['name' => 'price-change-'.Str::random(5), 'guard_name' => 'web']);
            $r->givePermissionTo(array_map(fn (string $k) => Permission::findOrCreate($k, 'web'), $keys));
            $user->assignRole($r);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
