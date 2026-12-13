<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\PriceChange;
use App\Modules\Sales\Models\PriceChangeLine;
use App\Modules\Sales\Services\PriceChanges;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ⭐ দাম বদলের কাগজ (PCH) — মালিকের "ওকে" দেওয়া নমুনা `দাম-বদল-নমুনা.html`, 12 Dec 2026 ([[PriceChanges]])।
 *
 * দাবি:
 * - কাগজ তুললে কোনো দাম বদলায় না — অনুমোদনের অপেক্ষায়; শেষ সই পড়লে নতুন দাম বসে, সই একবারই খাটে।
 * - মাঝে কোনো পণ্যের দাম অন্য পথে বদলালে সেই সারি বসে না ("বাদ", এখনকার দামসহ) — কাগজ "বসেছে · Nটা বাদ"।
 * - "না" পড়লে কিছুই বদলায় না; অনুমোদনের ছক বন্ধ থাকলে পাঠালেই দাম বসে।
 * - কারণ ছাড়া, 500-র বেশি সারি, একই পণ্য দুইবার, ভুল দাম, কোনো বদল নেই — কাগজই ওঠে না।
 * - পাতা খোলে (তোলা, তালিকা, কাগজ, ছাপা); তোলার চাবি ছাড়া বিক্রয়কর্মী তুলতে পারেন না; অনুমোদনের পাতায় সারিগুলো।
 */
final class APriceChangeWaitsForItsSignatureTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    private Product $first;

    private Product $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        // ⓘ অনুমোদনকারী আলাদা মানুষ — নিজের কাগজে নিজে সই নয়
        $this->manager = User::create(['name' => 'Price Manager', 'email' => 'price-manager@abos.test', 'password' => 'x']);
        $this->manager->companies()->attach($company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $company->id, fn () => $this->manager->assignRole(
            Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web')));
        $this->manager->unsetRelation('roles');

        [$this->first, $this->second] = Product::query()->active()->where('sale_price', '>', 0)->orderBy('id')->take(2)->get()->all();
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_a_paper_waits_and_no_price_moves_before_the_signature(): void
    {
        $this->aFlow();
        $old = (string) $this->first->sale_price;

        $doc = $this->send([[$this->first, $this->raised($this->first)]]);

        $this->assertSame(PriceChange::PENDING, $doc->status);
        $this->assertNotNull($doc->approval_id, 'অনুমোদনের অনুরোধ নেই।');
        $this->assertStringStartsWith('PCH', (string) $doc->document_no);
        $this->assertSame(0, bccomp((string) $this->first->fresh()->sale_price, $old, 4), '⛔ সইয়ের আগেই দাম বদলেছে।');
        $this->assertSame(PriceChangeLine::WAITING, $doc->lines->sole()->status);
    }

    public function test_the_signature_sets_the_new_prices_once(): void
    {
        $this->aFlow();
        $doc = $this->send([[$this->first, $this->raised($this->first)], [$this->second, $this->lowered($this->second)]]);

        app(ApprovalEngine::class)->approve($this->pending(), $this->manager);

        $doc->refresh();
        $this->assertSame(PriceChange::APPLIED, $doc->status);
        $this->assertSame(0, (int) $doc->skipped_count);
        $this->assertNotNull($doc->applied_at);
        $this->assertSame(0, bccomp((string) $this->first->fresh()->sale_price, $this->raised($this->first), 4));
        $this->assertSame(0, bccomp((string) $this->second->fresh()->sale_price, $this->lowered($this->second), 4));
        $this->assertSame([PriceChangeLine::APPLIED], $doc->lines()->pluck('status')->unique()->values()->all());
        $this->assertTrue(Approval::query()->findOrFail($doc->approval_id)->isUsed(), 'সই একবার খাটার ছাপ নেই।');

        // ⭐ দাম বসে একমাত্র দরজা দিয়ে ([[SalesPriceSetter]]) — পণ্যের অডিটে আগের → নতুন আর কোন কাগজ; কাগজের অডিটে "বসল"
        $audit = AuditTrail::query()->where('action', 'price_changed')->where('auditable_id', $this->first->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString((string) $doc->document_no, (string) $audit->reason, '⛔ অডিটে কোন কাগজ, তা নেই।');
        $this->assertSame(1, AuditTrail::query()->where('action', 'price_changed')->where('auditable_id', $this->second->id)->count());
        $this->assertTrue(AuditTrail::query()->where('action', 'price_change_applied')->where('auditable_id', $doc->id)->exists(), '⛔ কাগজের অডিটে "বসল" নেই।');
    }

    public function test_a_price_moved_meanwhile_is_left_out_with_its_reason(): void
    {
        $this->aFlow();
        $doc = $this->send([[$this->first, $this->raised($this->first)], [$this->second, $this->raised($this->second)]]);

        // ⓘ কাগজ তোলার পরে অন্য পথে দাম বদল
        $this->second->forceFill(['sale_price' => bcadd((string) $this->second->sale_price, '7', 4)])->save();
        $moved = (string) $this->second->fresh()->sale_price;

        app(ApprovalEngine::class)->approve($this->pending(), $this->manager);

        $doc->refresh();
        $this->assertSame(PriceChange::PARTLY, $doc->status);
        $this->assertSame(1, (int) $doc->skipped_count);
        $this->assertSame(0, bccomp((string) $this->first->fresh()->sale_price, $this->raised($this->first), 4));
        $this->assertSame(0, bccomp((string) $this->second->fresh()->sale_price, $moved, 4), '⛔ অন্য পথে বদলানো দাম কাগজ মুছে দিয়েছে।');

        $skipped = $doc->lines()->where('product_id', $this->second->id)->sole();
        $this->assertSame(PriceChangeLine::SKIPPED, $skipped->status);
        $this->assertNotSame('', (string) $skipped->note, 'বাদের কারণ লেখা নেই।');
    }

    public function test_a_no_changes_nothing(): void
    {
        $this->aFlow();
        $old = (string) $this->first->sale_price;
        $doc = $this->send([[$this->first, $this->raised($this->first)]]);

        app(ApprovalEngine::class)->reject($this->pending(), $this->manager, 'not now');

        $this->assertSame(PriceChange::REJECTED, $doc->fresh()->status);
        $this->assertSame(0, bccomp((string) $this->first->fresh()->sale_price, $old, 4));
    }

    public function test_with_the_flow_off_the_price_is_set_on_sending(): void
    {
        $this->assertFalse(app(ApprovalEngine::class)->requires('sales', 'price_change', null, 'PriceChange'), 'ডেমোতে ছক চালু — দাবিটা অন্য কিছু মাপছে।');

        $doc = $this->send([[$this->first, $this->raised($this->first)]]);

        $this->assertSame(PriceChange::APPLIED, $doc->status);
        $this->assertNull($doc->approval_id);
        $this->assertSame(0, bccomp((string) $this->first->fresh()->sale_price, $this->raised($this->first), 4));
    }

    public function test_a_bad_paper_is_never_raised(): void
    {
        $cases = [
            'reason' => fn () => app(PriceChanges::class)->submit([['product_id' => $this->first->id, 'new_price' => '99']], '   ', $this->owner),
            'lines.1.product_id' => fn () => app(PriceChanges::class)->submit([
                ['product_id' => $this->first->id, 'new_price' => '99'], ['product_id' => $this->first->id, 'new_price' => '98'],
            ], 'twice', $this->owner),
            'lines.0.new_price' => fn () => app(PriceChanges::class)->submit([['product_id' => $this->first->id, 'new_price' => '-5']], 'bad', $this->owner),
            'lines' => fn () => app(PriceChanges::class)->submit([['product_id' => $this->first->id, 'new_price' => (string) $this->first->sale_price]], 'same', $this->owner),
        ];

        foreach ($cases as $field => $call) {
            try {
                $call();
                $this->fail("⛔ {$field}: ভুল কাগজ উঠে গেছে।");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), "{$field}: ভুল ঘরে বার্তা — ".json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            }
        }

        $this->assertSame(0, PriceChange::query()->count());
    }

    public function test_more_than_the_row_limit_is_turned_back(): void
    {
        $lines = [];
        for ($i = 1; $i <= PriceChange::MAX_LINES + 1; $i++) {
            $lines[] = ['product_id' => 900000 + $i, 'new_price' => '10'];
        }

        try {
            app(PriceChanges::class)->submit($lines, 'too many', $this->owner);
            $this->fail('⛔ সীমার বেশি সারির কাগজ উঠেছে।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }

        $this->assertSame(0, PriceChange::query()->count());
    }

    public function test_the_pages_open_and_the_form_sends_the_paper(): void
    {
        $this->aFlow();

        $this->get(route('sales.price_change.create'))->assertOk()
            ->assertSee('data-pch', false)->assertSee('priceChange(', false)->assertSee(route('sales.price_change.store'), false);

        $this->post(route('sales.price_change.store'), [
            'reason' => 'Company price list',
            'lines' => [['product_id' => $this->first->id, 'new_price' => '1,'.'234']],
        ])->assertRedirect(route('sales.price_change.index'));

        $doc = PriceChange::query()->sole();
        $this->assertSame(0, bccomp((string) $doc->lines->sole()->new_price, '1234', 4), 'কমাসহ দাম ঠিক পড়া হয়নি।');

        $this->get(route('sales.price_change.index'))->assertOk()->assertSee($doc->document_no)
            ->assertSee(__('sales::price_change.waiting_banner', ['no' => $doc->document_no]));
        $this->get(route('sales.price_change.show', $doc))->assertOk()->assertSee($doc->document_no)->assertSee($this->first->code);
        // ⓘ প্রিন্ট = PDF, অন্য সব কাগজের মতো (রেওয়ামিল, আর্থিক বিবরণী) — বাইটে নম্বর খোঁজা যায় না, তাই ধরন আর inline দেখা
        $pdf = $this->get(route('sales.price_change.show', ['change' => $doc, 'export' => 'print', 'paper' => 'a4']))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'), '⛔ দাম বদলের প্রিন্ট PDF নয়');
    }

    public function test_a_salesman_sees_the_papers_but_cannot_raise_one(): void
    {
        $this->actingAs(User::query()->where('email', 'sales@abos.test')->firstOrFail());

        $this->get(route('sales.price_change.index'))->assertOk();
        $this->get(route('sales.price_change.create'))->assertForbidden();
        $this->post(route('sales.price_change.store'), [
            'reason' => 'x', 'lines' => [['product_id' => $this->first->id, 'new_price' => '1']],
        ])->assertForbidden();

        $this->assertSame(0, PriceChange::query()->count());
    }

    public function test_the_signer_sees_every_line_with_cost_old_and_new(): void
    {
        $this->aFlow();
        $doc = $this->send([[$this->first, $this->raised($this->first)], [$this->second, $this->lowered($this->second)]]);

        $sheet = $doc->signingSheet();

        $this->assertCount(5, $sheet['columns']);
        $this->assertCount(2, $sheet['rows']);
        $this->assertStringContainsString((string) $this->first->code, (string) $sheet['rows'][0]['product']);
        $this->assertStringStartsWith('+', (string) $sheet['rows'][0]['change']);
        $this->assertStringStartsWith('−', (string) $sheet['rows'][1]['change']);
        $this->assertContains($doc->document_no, array_column($sheet['facts'], 'value'));

        // ⭐ স্বাক্ষরের পাতা প্রতিটা কলাম array হিসেবে পড়ে — সরল লেখার কলামে পাতাটাই ৫০০ (pcc L5, 13 Dec 2026)
        $keys = array_column($sheet['columns'], 'key');
        $this->assertCount(5, $keys, '⛔ কোনো কলামের key নেই।');
        foreach ($sheet['rows'] as $row) {
            $this->assertSame([], array_values(array_diff(array_keys($row), $keys)), '⛔ সারির ঘর কলামের key-তে নেই।');
        }
        $this->actingAs($this->manager)->get(route('approval.inbox.show', $this->pending()->id))
            ->assertOk()->assertSee((string) $this->first->code)->assertSee((string) $this->second->code);
    }

    public function test_a_paper_cannot_be_deleted(): void
    {
        $doc = $this->send([[$this->first, $this->raised($this->first)]]);

        $this->expectException(\RuntimeException::class);
        $doc->delete();
    }

    // ── সাহায্যকারী ─────────────────────────────────────────────────────

    private function aFlow(): void
    {
        $flow = ApprovalFlow::create(['module' => 'sales', 'action' => 'price_change', 'threshold_amount' => null]);

        ApprovalFlowStep::create([
            'approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->manager->id,
        ]);
    }

    /** @param  list<array{0: Product, 1: string}>  $rows */
    private function send(array $rows): PriceChange
    {
        return app(PriceChanges::class)->submit(
            array_map(fn (array $r) => ['product_id' => $r[0]->id, 'new_price' => $r[1]], $rows),
            'Company price list',
            $this->owner,
        );
    }

    private function raised(Product $p): string
    {
        return bcadd((string) $p->sale_price, '100', 4);
    }

    private function lowered(Product $p): string
    {
        return bcsub((string) $p->sale_price, '1', 4);
    }

    private function pending(): Approval
    {
        return Approval::query()->where('status', Approval::PENDING)->latest('id')->firstOrFail();
    }
}
