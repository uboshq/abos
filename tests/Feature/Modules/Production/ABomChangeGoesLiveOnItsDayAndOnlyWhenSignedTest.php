<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Approval\Services\ApprovalFlowService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomChange;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Services\BomChanges;
use App\Modules\Production\Services\ProductionOrders;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ BOM-এর কার্যকর তারিখ আর বদলের প্রস্তাব (ECO) — প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬ ([[BomChanges]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - ছক চালু অথচ নতুন সংস্করণ সই ছাড়া চালু হলে, বা সইয়ের অপেক্ষায় খসড়া বদলানো গেলে — সইয়ের দাবি লাল।
 * - ছক না থাকলেও সই চাইলে (বন্ধ মানে বন্ধ) — এক চাপের দাবি লাল।
 * - সামনের তারিখে পুরনোটা আগেই বন্ধ করলে, বা আদেশের দিনে ভুল সংস্করণ নিলে — তারিখের দাবি লাল।
 * - অতীতের তারিখ নিলে, বা একই BOM-এ দুই খোলা প্রস্তাব নিলে — পাহারার দাবি লাল।
 */
final class ABomChangeGoesLiveOnItsDayAndOnlyWhenSignedTest extends TestCase
{
    use RefreshDatabase;

    private int $warehouse;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
    }

    private function bom(string $code): Bom
    {
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$in, $out] = array_map(fn (string $c) => Product::query()->create(['code' => $c, 'name_en' => $c, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            [$code.'-IN', $code.'-OUT']);
        $bom = Bom::query()->create(['product_id' => $out->id, 'code' => $code, 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $in->id, 'kind' => BomLine::INPUT, 'qty' => '2', 'scrap_percent' => '0']);

        return $bom->load(['lines', 'steps']);
    }

    private function v(string $code, int $version): Bom
    {
        return Bom::query()->withTrashed()->where('code', $code)->where('version', $version)->sole();
    }

    private function flowOn(): void
    {
        app(ApprovalFlowService::class)->create(['module' => BomChanges::MODULE, 'action' => BomChanges::ACTION, 'is_active' => true],
            [['level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => User::query()->where('email', 'accounts@abos.test')->value('id'), 'requires_all' => false]]);
        $this->app->forgetInstance(ApprovalEngine::class);
        $this->app->forgetInstance(BomChanges::class);
    }

    public function test_with_no_signing_flow_a_new_version_is_live_at_once_and_keeps_its_paper(): void
    {
        $bom = $this->bom('ECO-A');
        $this->post(route('production.bom.version', $bom))->assertRedirect(route('production.bom.edit', $this->v('ECO-A', 2)));

        [$v1, $v2] = [$this->v('ECO-A', 1), $this->v('ECO-A', 2)];
        $today = CarbonImmutable::today();
        $this->assertTrue($v2->is_active, '⛔ ছক নেই, তবু সই চাইল — বন্ধ মানে বন্ধ');
        $this->assertSame($today->toDateString(), $v2->effective_from?->toDateString());
        $this->assertFalse($v1->is_active);
        $this->assertSame($today->subDay()->toDateString(), $v1->effective_to?->toDateString(), '⛔ পুরনোটার শেষ দিন বসেনি');

        $change = BomChange::query()->sole();
        $this->assertSame([BomChange::APPLIED, (int) $v1->id, (int) $v2->id], [$change->status, (int) $change->from_bom_id, (int) $change->bom_id]);
        $this->get(route('production.bom.show', $v2))->assertOk()->assertSee('data-eco="'.$change->document_no.'" data-eco-status="applied"', false);
    }

    public function test_a_future_date_keeps_the_old_version_running_until_the_day(): void
    {
        $bom = $this->bom('ECO-B');
        $changes = app(BomChanges::class);
        $day = CarbonImmutable::today()->addDays(10);
        $changes->submit($changes->propose($bom, 'Less sugar'), $day->toDateString());

        [$v1, $v2] = [$this->v('ECO-B', 1), $this->v('ECO-B', 2)];
        $this->assertTrue($v1->is_active, '⛔ সামনের তারিখে পুরনোটা আজই বন্ধ হলো');
        $this->assertSame($day->subDay()->toDateString(), $v1->effective_to?->toDateString());
        $this->assertSame($day->toDateString(), $v2->effective_from?->toDateString());

        $orders = app(ProductionOrders::class);
        $orders->plan(['bom_id' => $v1->id, 'warehouse_id' => $this->warehouse, 'planned_qty' => '1']);
        $orders->plan(['bom_id' => $v2->id, 'warehouse_id' => $this->warehouse, 'planned_qty' => '1', 'planned_on' => $day->toDateString()]);

        foreach ([[$v2, CarbonImmutable::today()], [$v1, $day]] as [$wrong, $on]) {
            try {
                $orders->plan(['bom_id' => $wrong->id, 'warehouse_id' => $this->warehouse, 'planned_qty' => '1', 'planned_on' => $on->toDateString()]);
                $this->fail('⛔ v'.$wrong->version.' সেদিন চালু নয়, তবু আদেশ বসল');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('bom_id', $e->errors());
            }
        }
    }

    public function test_with_a_signing_flow_the_draft_waits_is_locked_and_goes_live_only_when_signed(): void
    {
        $this->flowOn();
        $bom = $this->bom('ECO-C');
        $this->post(route('production.bom.version', $bom))->assertRedirect();
        $v2 = $this->v('ECO-C', 2);
        $this->assertFalse($v2->is_active, '⛔ ছক চালু, তবু নতুন সংস্করণ সই ছাড়াই চালু');
        $this->get(route('production.bom.edit', $v2))->assertOk();

        $change = BomChange::query()->sole();
        $this->assertSame(BomChange::DRAFT, $change->status);
        $this->post(route('production.bom.eco_submit', $change), ['effective_from' => CarbonImmutable::today()->toDateString(), 'reason' => 'New supplier'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(BomChange::WAITING, $change->fresh()->status);
        $this->assertFalse($v2->fresh()->is_active);
        $this->assertTrue($this->v('ECO-C', 1)->is_active, '⛔ সইয়ের আগেই পুরনোটা বন্ধ');

        // ⛔ অপেক্ষার খসড়া বদলায় না
        $this->get(route('production.bom.edit', $v2))->assertRedirect(route('production.bom.show', $v2));
        $this->put(route('production.bom.update', $v2), ['product_id' => $v2->product_id, 'yield_qty' => '5', 'lines' => [['product_id' => $v2->lines()->value('product_id'), 'kind' => 'input', 'qty' => '9']]])
            ->assertSessionHasErrors('lines');
        $this->assertSame(0, bccomp('1', (string) $v2->fresh()->yield_qty, 4));

        $approval = Approval::query()->where('approvable_type', BomChange::class)->where('approvable_id', $change->id)->sole();
        $this->assertNotEmpty($change->fresh()->signingSheet()['rows'], '⛔ সইদাতা সারি না দেখে সই দিতেন');
        app(ApprovalEngine::class)->approve($approval, User::query()->where('email', 'accounts@abos.test')->firstOrFail());

        $this->assertSame(BomChange::APPLIED, $change->fresh()->status);
        $this->assertTrue($v2->fresh()->is_active);
        $this->assertFalse($this->v('ECO-C', 1)->is_active);
    }

    public function test_with_a_signing_flow_no_button_or_tick_goes_around_the_signature(): void
    {
        $this->flowOn();
        $bom = $this->bom('ECO-E');
        $form = fn (Bom $b, string $yield) => ['product_id' => $b->product_id, 'yield_qty' => $yield, 'is_active' => '1',
            'lines' => [['product_id' => $b->lines()->value('product_id'), 'kind' => 'input', 'qty' => '3']]];

        // ⛔ চালু BOM সরাসরি বদলায় না — আদেশ না চললেও; বন্ধ করে নিলেও নয়
        $this->put(route('production.bom.update', $bom), $form($bom, '7'))->assertSessionHasErrors('lines');
        $this->post(route('production.bom.toggle', $bom))->assertSessionHasNoErrors();
        $this->put(route('production.bom.update', $bom), $form($bom, '7'))->assertSessionHasErrors('lines');
        $this->assertSame(0, bccomp('1', (string) $bom->fresh()->yield_qty, 4), '⛔ সই ছাড়াই রেসিপি বদলাল');
        $this->post(route('production.bom.toggle', $bom))->assertSessionHasNoErrors();
        $this->assertTrue($bom->fresh()->is_active);

        // ⛔ প্রস্তাবের খসড়া বদলানো যায়, কিন্তু "চালু" টিক বা বোতামে চালু হয় না
        $this->post(route('production.bom.version', $bom))->assertRedirect();
        $v2 = $this->v('ECO-E', 2);
        $this->put(route('production.bom.update', $v2), $form($v2, '4'))->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp('4', (string) $v2->fresh()->yield_qty, 4));
        $this->assertFalse($v2->fresh()->is_active, '⛔ টিকেই সই ছাড়া চালু হলো');
        $this->post(route('production.bom.toggle', $v2))->assertSessionHasErrors('bom');
        $this->assertFalse($v2->fresh()->is_active, '⛔ বোতামেই সই ছাড়া চালু হলো');

        $change = BomChange::query()->sole();
        app(BomChanges::class)->submit($change, CarbonImmutable::today()->toDateString());
        $this->post(route('production.bom.toggle', $v2))->assertSessionHasErrors('bom');
        app(ApprovalEngine::class)->approve(Approval::query()->where('approvable_type', BomChange::class)->where('approvable_id', $change->id)->sole(),
            User::query()->where('email', 'accounts@abos.test')->firstOrFail());
        $this->assertTrue($v2->fresh()->is_active);

        // ⛔ সই হওয়া সংস্করণ চালু থাকতে পুরনোটা বোতামে ফেরে না
        $this->post(route('production.bom.toggle', $bom))->assertSessionHasErrors('bom');
        $this->assertFalse($bom->fresh()->is_active);
    }

    public function test_a_sent_back_change_stays_off_and_a_cancelled_draft_goes(): void
    {
        $this->flowOn();
        $bom = $this->bom('ECO-D');
        $changes = app(BomChanges::class);
        $change = $changes->submit($changes->propose($bom), CarbonImmutable::today()->toDateString());
        $approval = Approval::query()->where('approvable_type', BomChange::class)->where('approvable_id', $change->id)->sole();
        app(ApprovalEngine::class)->reject($approval, User::query()->where('email', 'accounts@abos.test')->firstOrFail(), 'Not yet');

        $this->assertSame(BomChange::REJECTED, $change->fresh()->status);
        $this->assertFalse($this->v('ECO-D', 2)->is_active);
        $this->assertTrue($this->v('ECO-D', 1)->is_active);

        // ⛔ একই BOM-এ দুই খোলা প্রস্তাব নয়
        try {
            $changes->propose($bom->fresh(['lines', 'steps']));
            $this->fail('⛔ দ্বিতীয় খোলা প্রস্তাব বসল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('bom', $e->errors());
        }

        // ⛔ অতীতের তারিখ নয়
        $this->expectException(ValidationException::class);
        try {
            $changes->submit($change->fresh(), CarbonImmutable::yesterday()->toDateString());
        } finally {
            $this->post(route('production.bom.eco_cancel', $change))->assertRedirect();
            $this->assertSame(BomChange::CANCELLED, $change->fresh()->status);
            $this->assertTrue($this->v('ECO-D', 2)->trashed(), '⛔ বাতিল প্রস্তাবের খসড়া রয়ে গেল');
        }
    }
}
