<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Core\Support\DateFormat;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Models\WorkCenterClosure;
use App\Modules\Production\Services\CapacityPlan;
use App\Modules\Production\Services\ProductionOrders;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ ধারণক্ষমতার ক্যালেন্ডার (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ৩ — ২৩ ডিসেম্বর ২০২৬; [[CapacityPlan]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - দিনের ঘর না মেনে অসীম ভরলে (সব এক দিনে), বা ছাড়া আদেশকে পরিকল্পিতর পরে বসালে — শেষের দিনের দাবি লাল।
 * - বন্ধের দিন, সাপ্তাহিক ছুটি, বা এক মেশিনের বন্ধ না মানলে — সরে যাওয়ার দাবি লাল।
 * - মেঝেতে লেখা সময় বাদ না দিলে (বা আজকের ঘরে না কাটলে) — লেখা সময়ের দাবি লাল।
 * - এক শাখা বাছা দর্শকের জন্য অন্য শাখার আদেশ বাদ দিলে (শাখার দেয়াল) — মেশিন ফাঁকা দেখায়, শাখার দাবি লাল।
 * - শিফট × ঘণ্টা × মেশিন × দক্ষতা ভুল গুণ করলে, বা দিনে ২৪ ঘণ্টার বেশি নিলে — কাজের জায়গার দাবি লাল।
 */
final class TheCapacityCalendarSaysWhenAnOrderCanFinishTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $warehouse;

    private int $unit;

    private CarbonImmutable $mon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');
        $this->unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        // ⓘ দুই সপ্তাহ পরের সোমবার — আজকের লেখা সময় বা আজকের বার পরীক্ষাকে নড়ায় না
        $this->mon = CarbonImmutable::today()->addDays(14)->next(CarbonInterface::MONDAY);
    }

    private function center(string $code, string $off = '5', array $more = []): WorkCenter
    {
        return WorkCenter::query()->create(['company_id' => $this->company->id, 'code' => $code, 'name_en' => $code, 'kind' => 'machine',
            'labour_rate' => '100', 'machine_rate' => '0', 'is_active' => true, 'shifts' => 1, 'shift_hours' => '8', 'units' => 1,
            'efficiency' => '100', 'off_days' => $off, ...$more]);
    }

    /** এক ফলনে এক একক; প্রতি এককে `$minutes` মিনিট, প্রস্তুতি নেই */
    private function bom(string $code, WorkCenter $center, string $minutes = '60'): Bom
    {
        $in = Product::query()->create(['code' => $code.'-IN', 'name_en' => $code, 'unit_id' => $this->unit, 'is_active' => true, 'track_batch' => false]);
        $out = Product::query()->create(['code' => $code.'-OUT', 'name_en' => $code, 'unit_id' => $this->unit, 'is_active' => true, 'track_batch' => false]);
        $bom = Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $out->id, 'code' => $code, 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $in->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);
        BomStep::query()->create(['bom_id' => $bom->id, 'work_center_id' => $center->id, 'name' => 'Mix', 'minutes' => $minutes, 'setup_minutes' => '0', 'sort' => 1]);

        return $bom;
    }

    private function order(Bom $bom, string $qty, CarbonImmutable $on): ProductionOrder
    {
        return app(ProductionOrders::class)->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse, 'planned_qty' => $qty, 'planned_on' => $on->toDateString()]);
    }

    /** @return array<int, string|null> */
    private function finishes(): array
    {
        return array_map(fn (array $r) => $r['finish'], app(CapacityPlan::class)->build()['orders']);
    }

    public function test_orders_fill_the_days_forward_the_released_first_and_a_full_day_is_red(): void
    {
        $mixer = $this->center('CAP-MIX');
        $bom = $this->bom('CAP-A', $mixer);
        $planned = $this->order($bom, '3', $this->mon);                       // ১৮০ মিনিট, পরিকল্পিত (নম্বরে আগে)
        $released = app(ProductionOrders::class)->release($this->order($bom, '12', $this->mon)); // ৭২০ মিনিট, ছাড়া
        $later = $this->order($bom, '6', $this->mon);                         // ৩৬০ মিনিট, পরিকল্পিত

        [$tue, $wed] = [$this->mon->addDay(), $this->mon->addDays(2)];
        $f = $this->finishes();
        $this->assertSame($tue->toDateString(), $f[$released->id], '⛔ ছাড়া আদেশ আগে বসেনি: সোম ৪৮০ + মঙ্গল ২৪০ মিনিট');
        $this->assertSame($tue->toDateString(), $f[$planned->id], '⛔ মঙ্গলের বাকি ২৪০-এ ১৮০ মিনিট ধরে');
        $this->assertSame($wed->toDateString(), $f[$later->id], '⛔ শেষ আদেশ: মঙ্গলের ৬০ + বুধের ৩০০');

        $plan = app(CapacityPlan::class);
        $plan->build();
        $cells = $plan->grid([$this->mon, $tue, $wed])[$mixer->id]['cells'];
        $this->assertSame(['480.00', '480.00', '300.00'], [$cells[$this->mon->toDateString()]['used'], $cells[$tue->toDateString()]['used'], $cells[$wed->toDateString()]['used']]);
        $this->assertSame('480.00', $cells[$this->mon->toDateString()]['capacity']);
        $this->assertArrayHasKey((string) $released->document_no, $cells[$this->mon->toDateString()]['orders'], '⛔ ঘরে কোন আদেশ কত মিনিট — দেখা যায় না');

        $page = $this->get(route('production.capacity.index', ['from' => $this->mon->toDateString()]))->assertOk();
        $page->assertSee('data-cap-row="CAP-MIX"', false)->assertSee('data-cap-cell="'.$this->mon->toDateString().'" data-cap-tone="full"', false)
            ->assertSee((string) $later->document_no);
        $this->get(route('production.capacity.index', ['view' => 'month', 'from' => $this->mon->toDateString()]))->assertOk()->assertSee('data-cap-grid', false);

        // ⭐ আদেশের পাতায় আনুমানিক শেষ
        $this->get(route('production.order.show', $later))->assertOk()->assertSee('data-order-finish', false)->assertSee(DateFormat::format($wed->toDateString()));
    }

    public function test_the_schedule_draws_each_step_on_the_days_it_runs(): void
    {
        $mixer = $this->center('CAP-GMIX');
        $oven = $this->center('CAP-GOVN');
        $bom = $this->bom('CAP-G', $mixer);
        BomStep::query()->create(['bom_id' => $bom->id, 'work_center_id' => $oven->id, 'name' => 'Bake', 'minutes' => '30', 'setup_minutes' => '0', 'sort' => 2]);
        $order = $this->order($bom, '12', $this->mon); // মিক্সার ৭২০ (সোম-মঙ্গল), ওভেন ৩৬০ (মঙ্গল)
        [$tue, $wed] = [$this->mon->addDay(), $this->mon->addDays(2)];

        $steps = app(CapacityPlan::class)->build()['orders'][$order->id]['steps'];
        $this->assertSame([['CAP-GMIX', $this->mon->toDateString(), $tue->toDateString()], ['CAP-GOVN', $tue->toDateString(), $tue->toDateString()]],
            array_map(fn (array $s) => [$s['code'], $s['from'], $s['to']], $steps), '⛔ ধাপের দণ্ড ভুল দিনে');

        $page = $this->get(route('production.capacity.schedule', ['from' => $this->mon->toDateString()]))->assertOk();
        $page->assertSee('data-gantt-row="'.$order->document_no.'"', false)
            ->assertSee('data-gantt-cell="'.$this->mon->toDateString().'" data-gantt-step="CAP-GMIX"', false)
            ->assertSee('data-gantt-cell="'.$tue->toDateString().'" data-gantt-step="CAP-GOVN"', false)
            ->assertDontSee('data-gantt-cell="'.$wed->toDateString().'"', false);
        $this->get(route('production.capacity.schedule', ['weeks' => 4]))->assertOk()->assertSee('data-gantt', false);
    }

    public function test_closed_days_weekly_off_and_one_machines_closure_push_the_finish(): void
    {
        $mixer = $this->center('CAP-MIX2');
        $bom = $this->bom('CAP-B', $mixer);
        $this->order($bom, '8', $this->mon);                 // সোম পুরো
        $second = $this->order($bom, '9', $this->mon);       // মঙ্গল ৪৮০ + ৬০
        [$tue, $wed, $thu, $sat] = [$this->mon->addDay(), $this->mon->addDays(2), $this->mon->addDays(3), $this->mon->addDays(5)];
        $this->assertSame($wed->toDateString(), $this->finishes()[$second->id]);

        // ⓘ বুধ পুরো কারখানা বন্ধ → বৃহস্পতি
        $this->post(route('production.capacity.close'), ['closed_on' => $wed->toDateString(), 'note' => 'Holiday'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($thu->toDateString(), $this->finishes()[$second->id], '⛔ পুরো কারখানার বন্ধের দিন মানেনি');

        // ⓘ বৃহস্পতি এই মেশিন বন্ধ, শুক্র সাপ্তাহিক ছুটি → শনি
        $this->post(route('production.capacity.close'), ['closed_on' => $thu->toDateString(), 'work_center_id' => $mixer->id])->assertSessionHasNoErrors();
        $this->assertSame($sat->toDateString(), $this->finishes()[$second->id], '⛔ এক মেশিনের বন্ধ বা শুক্রবারের ছুটি মানেনি');

        $page = $this->get(route('production.capacity.index', ['from' => $this->mon->toDateString()]))->assertOk();
        $page->assertSee('data-cap-cell="'.$wed->toDateString().'" data-cap-tone="closed"', false);

        // ⓘ আবার খোলা → বৃহস্পতি
        $closure = WorkCenterClosure::query()->where('work_center_id', $mixer->id)->sole();
        $this->delete(route('production.capacity.reopen', $closure))->assertRedirect();
        $this->assertSame($thu->toDateString(), $this->finishes()[$second->id]);

        // ⭐ নতুন আদেশ কবে শেষ — খোলা আদেশগুলোর পরে: সোম-মঙ্গল ভরা, বুধ বন্ধ, বৃহস্পতির বাকি ৪২০-এ ১২০
        $json = $this->getJson(route('production.capacity.estimate', ['bom_id' => $bom->id, 'qty' => '2', 'on' => $this->mon->toDateString()]))->assertOk()->json();
        $this->assertSame($thu->toDateString(), $json['finish']);
        $this->assertSame(0, ProductionOrder::query()->where('planned_qty', '2')->count(), '⛔ "কবে শেষ" জিজ্ঞেস করায় আদেশ লেখা হলো');

        // ⛔ অতীতের দিন বন্ধ করা যায় না; অন্য কোম্পানির বন্ধ খোলা যায় না
        $this->post(route('production.capacity.close'), ['closed_on' => CarbonImmutable::yesterday()->toDateString()])->assertSessionHasErrors('closed_on');
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $foreign = WorkCenterClosure::query()->withoutGlobalScopes()->create(['company_id' => $other->id, 'closed_on' => $thu->toDateString()]);
        $this->delete(route('production.capacity.reopen', $foreign))->assertNotFound();
        $this->assertNotNull(WorkCenterClosure::query()->withoutGlobalScopes()->find($foreign->id));
    }

    public function test_time_logged_on_the_floor_comes_off_the_order_and_off_todays_hours(): void
    {
        // ⓘ ছুটি নেই — আজ যে বারই হোক, ঘর খোলা
        $line = $this->center('CAP-LINE', '');
        $bom = $this->bom('CAP-C', $line);
        $today = CarbonImmutable::today();
        $order = app(ProductionOrders::class)->release($this->order($bom, '10', $today)); // ৬০০ মিনিট
        app(ProductionOrders::class)->logTime($order, $line->id, '120', 'Mix', $today->toDateString());

        // ⓘ বাকি ৪৮০: আজকের ঘরে লেখা ১২০ আগেই, তাই আজ ৩৬০, কাল ১২০
        $this->assertSame($today->addDay()->toDateString(), $this->finishes()[$order->id], '⛔ লেখা সময় বাদ যায়নি, বা আজকের ঘরে কাটেনি');

        $plan = app(CapacityPlan::class);
        $plan->build();
        $cells = $plan->grid([$today->subDay(), $today, $today->addDay()])[$line->id]['cells'];
        $this->assertSame('480.00', $cells[$today->toDateString()]['used']);
        $this->assertSame('120.00', $cells[$today->addDay()->toDateString()]['used']);
    }

    public function test_another_branchs_order_still_fills_the_machine_for_a_one_branch_viewer(): void
    {
        $branches = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->orderBy('id')->pluck('id')->all();
        $this->assertGreaterThanOrEqual(2, count($branches), 'TDEPOT needs two branches for this test');
        [$mine, $other] = [(int) $branches[0], (int) $branches[1]];

        $mixer = $this->center('CAP-MIX3');
        $bom = $this->bom('CAP-D', $mixer);
        CompanyContext::set($this->company->id, $other);
        $theirs = $this->order($bom, '8', $this->mon);
        CompanyContext::set($this->company->id, $mine);
        $ours = $this->order($bom, '1', $this->mon);

        $user = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, fn () => $user->givePermissionTo(Permission::findOrCreate('production.view', 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        UserDataScope::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'user_id' => $user->id,
            'scope_type' => UserDataScope::BRANCH, 'scope_id' => $mine]);
        app(DataScope::class)->forget();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
        CompanyContext::set($this->company->id, $mine);

        $this->assertNull(ProductionOrder::query()->find($theirs->id), 'পরীক্ষার শর্ত: দর্শক অন্য শাখার আদেশ দেখেন না');
        $tue = $this->mon->addDay();
        $this->get(route('production.order.show', $ours))->assertOk()->assertSee(DateFormat::format($tue->toDateString()));
        $this->assertSame($tue->toDateString(), $this->finishes()[$ours->id], '⛔ অন্য শাখার আদেশ মেশিনের সোমবার ভরেনি — ভুল তারিখের কথা');
        $this->get(route('production.capacity.index', ['from' => $this->mon->toDateString()]))->assertOk()
            ->assertSee('data-cap-cell="'.$this->mon->toDateString().'" data-cap-tone="full"', false)
            ->assertSee((string) $ours->document_no)
            ->assertDontSee((string) $theirs->document_no);
    }

    public function test_a_work_centres_day_is_shifts_hours_machines_and_efficiency(): void
    {
        $this->post(route('production.workcenter.store'), ['code' => 'CAP-OVEN', 'name_en' => 'Oven', 'kind' => 'machine', 'labour_rate' => '50', 'machine_rate' => '20',
            'is_active' => '1', 'shifts' => '2', 'shift_hours' => '8', 'units' => '3', 'efficiency' => '90', 'off_days' => ['5', '6'], 'off_days_sent' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $oven = WorkCenter::query()->where('code', 'CAP-OVEN')->sole();
        $this->assertSame('5,6', $oven->off_days);
        $this->assertSame('2592.00', $oven->minutesOn($this->mon), '⛔ ২ শিফট × ৮ ঘণ্টা × ৬০ × ৩ মেশিন × ৯০%');
        $this->assertSame('0', $oven->minutesOn($this->mon->addDays(4)), '⛔ শুক্রবারের ছুটিতে ঘণ্টা');

        // ⛔ দিনে ২৪ ঘণ্টার বেশি নয়
        $this->post(route('production.workcenter.store'), ['code' => 'CAP-BAD', 'name_en' => 'Bad', 'kind' => 'machine', 'labour_rate' => '0', 'machine_rate' => '0',
            'shifts' => '3', 'shift_hours' => '9'])->assertSessionHasErrors('shift_hours');

        // ⓘ পুরনো ডাক (ঘরগুলো ছাড়া) — ১ শিফট × ৮ ঘণ্টা, শুক্র ছুটি
        $this->post(route('production.workcenter.store'), ['code' => 'CAP-OLD', 'name_en' => 'Old', 'kind' => 'manual', 'labour_rate' => '0', 'machine_rate' => '0'])
            ->assertSessionHasNoErrors();
        $old = WorkCenter::query()->where('code', 'CAP-OLD')->sole();
        $this->assertSame(['1', '8.00', '1', '100.00', '5'], [(string) $old->shifts, (string) $old->shift_hours, (string) $old->units, (string) $old->efficiency, (string) $old->off_days]);

        // ⓘ ফর্ম থেকে সব ছুটি তুলে দিলে ছুটি নেই
        $this->put(route('production.workcenter.update', $old), ['code' => 'CAP-OLD', 'name_en' => 'Old', 'kind' => 'manual', 'labour_rate' => '0', 'machine_rate' => '0',
            'off_days_sent' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('', (string) $old->fresh()->off_days);
        $this->get(route('production.workcenter.edit', $old))->assertOk()->assertSee('data-wc-capacity', false);
    }
}
