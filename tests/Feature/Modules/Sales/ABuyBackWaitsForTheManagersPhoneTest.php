<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Support\BuyBackChecks;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ পুরনো কেনা ম্যানেজারের মোবাইলে (CO, ১৯ ডিসেম্বর ২০২৬; নমুনা s4 "অনুমোদন চান") — PIN-এর বদলে অনুমোদনের ইঞ্জিন।
 *
 * ভাঙার উপায়:
 * - অপেক্ষার সময়েই পিস, মজুদ বা টাকা নড়লে — প্রথম পরীক্ষা লাল (সই ছাড়া টাকা গেল)।
 * - সইয়ের পর কাউন্টারের "টাকা দিন" পিস/ভাউচার না বসালে, বা অনুমোদক না রাখলে — দ্বিতীয় লাল।
 * - ম্যানেজার ফেরালেও কেনা শেষ হলে — তৃতীয় লাল।
 * - ছক না থাকলেও মোবাইলের পথ খুললে (সই ছাড়া কাগজ ঝোলে), বা PIN-এর পথ ভাঙলে — শেষ দুই লাল।
 */
final class ABuyBackWaitsForTheManagersPhoneTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const OLD1 = '350000111144446';

    private Product $phone;

    private Customer $seller;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);
        // ⓘ সীমা ০ — প্রতিটা পুরনো কেনায় অনুমোদন লাগে
        app(SettingsService::class)->set('sales.buyback_cash_limit', '0');

        $till = app(CashTillService::class)->create(['name_en' => 'Counter M', 'name_bn' => 'কাউন্টার M', 'holder_id' => $this->owner->id]);
        app(ShiftService::class)->open($till, '0');
        $this->putMoneyIn(Account::query()->findOrFail(app(CashTillService::class)->ensurePrimaryTill()->account_id), '100000');
        $this->putMoneyIn(Account::query()->findOrFail($till->account_id), '100000');

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        UsedGrade::ensureFor();
        foreach (UsedGrade::query()->pluck('id') as $gradeId) {
            TradeInGuide::query()->updateOrCreate(['model_product_id' => $this->phone->id, 'grade_id' => $gradeId], ['price' => '999999999']);
        }

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->seller = Customer::query()->whereKeyNot($walkIn)->firstOrFail();

        // ⓘ ম্যানেজার আলাদা মানুষ — নিজের কাগজে নিজে সই নয়
        $this->manager = User::create(['name' => 'Floor Manager', 'email' => 'floor-manager@abos.test', 'password' => 'x']);
        $this->manager->companies()->attach($company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $company->id, fn () => $this->manager->assignRole(
            Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web')));
        $this->manager->unsetRelation('roles');
    }

    public function test_sent_to_the_phone_nothing_moves_until_the_manager_signs(): void
    {
        $this->aFlow();

        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors()
            ->assertRedirectContains('buy_wait=');

        $trade = TradeIn::query()->sole();
        $this->assertSame(TradeIn::WAITING, $trade->status);
        $this->assertNotNull($trade->document_no, 'অপেক্ষার কাগজেরও BB নম্বর লাগে — ম্যানেজার কোনটায় সই দিচ্ছেন');
        $this->assertNull($trade->voucher_id, '⛔ সই ছাড়াই ড্রয়ার থেকে টাকা গেল');
        $this->assertNull($trade->serial_number_id);
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first(), '⛔ সই ছাড়াই ফোন মজুদে ঢুকল');
        $this->assertSame(self::OLD1, $trade->held_input['imei'] ?? null);

        $approval = $this->pending();
        $this->assertSame([(int) $this->manager->id], app(ApprovalEngine::class)->signersNow($approval));
        $this->assertTrue(
            Notification::query()->where('user_id', $this->manager->id)->where('type', 'approval.waiting')->exists(),
            'ম্যানেজারের ফোনে খবর যায়নি'
        );

        $this->getJson(route('sales.pos.buy_approval_state', $trade->id))->assertOk()
            ->assertJson(['state' => 'waiting', 'signers' => ['Floor Manager']]);

        // ⛔ সইয়ের আগে "টাকা দিন" চাপলে থামে
        $this->post(route('sales.pos.buy_finish', $trade->id))->assertSessionHasErrors('trade');
        $this->assertSame(TradeIn::WAITING, $trade->fresh()->status);

        // ⓘ সইয়ের পাতা কাগজটা দেখায় — ৫০০ নয়
        $this->actingAs($this->manager)->get(route('approval.inbox.show', $approval->id))->assertOk()->assertSee((string) $trade->document_no);
    }

    public function test_after_the_signature_the_counter_pays_and_the_phone_goes_to_qc(): void
    {
        $this->aFlow();
        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors();
        $trade = TradeIn::query()->sole();

        app(ApprovalEngine::class)->approve($this->pending(), $this->manager);
        $this->actingAs($this->owner);

        $this->getJson(route('sales.pos.buy_approval_state', $trade->id))->assertOk()->assertJson(['state' => 'ready']);

        $this->post(route('sales.pos.buy_finish', $trade->id))->assertSessionHasNoErrors();

        $trade->refresh();
        $this->assertSame(TradeIn::DONE, $trade->status);
        $this->assertNotNull($trade->voucher_id, 'সইয়ের পর টাকার ভাউচার নেই');
        $this->assertSame((int) $this->manager->id, (int) $trade->approved_by, 'অনুমোদক = যিনি মোবাইলে সই দিলেন');
        $this->assertNull($trade->held_input);
        $piece = SerialNumber::query()->numbered(self::OLD1)->firstOrFail();
        $this->assertSame(SerialNumber::IN_QC, $piece->status);
        $this->assertSame((int) $piece->id, (int) $trade->serial_number_id);

        // ⛔ দুবার নয়
        $this->post(route('sales.pos.buy_finish', $trade->id))->assertSessionHasErrors('trade');
        $this->assertSame(1, SerialNumber::query()->numbered(self::OLD1)->count());
    }

    public function test_refused_by_the_manager_nothing_is_bought(): void
    {
        $this->aFlow();
        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors();
        $trade = TradeIn::query()->sole();

        app(ApprovalEngine::class)->reject($this->pending(), $this->manager, 'দাম বেশি');
        $this->actingAs($this->owner);

        $this->getJson(route('sales.pos.buy_approval_state', $trade->id))->assertOk()->assertJson(['state' => 'rejected']);
        $this->post(route('sales.pos.buy_finish', $trade->id))->assertSessionHasNoErrors();

        $trade->refresh();
        $this->assertSame(TradeIn::CANCELLED, $trade->status);
        $this->assertNull($trade->voucher_id);
        $this->assertNull(SerialNumber::query()->numbered(self::OLD1)->first(), '⛔ ফেরানো কেনার ফোন মজুদে ঢুকল');
    }

    public function test_without_a_flow_the_phone_way_is_refused_and_nothing_waits(): void
    {
        $this->post($this->url(), $this->buy())->assertSessionHasErrors('trade_in.approver_id');

        $this->assertSame(0, TradeIn::query()->count());
        $this->assertSame(0, Approval::query()->where('action', 'buy_back')->count());
    }

    public function test_the_same_imei_cannot_wait_twice(): void
    {
        $this->aFlow();
        $this->post($this->url(), $this->buy())->assertSessionHasNoErrors();
        $this->post($this->url(), $this->buy())->assertSessionHasErrors('trade_in.imei');

        $this->assertSame(1, TradeIn::query()->count());
    }

    public function test_the_pin_way_still_works_beside_the_flow(): void
    {
        $this->aFlow();
        app(\App\Modules\Sales\Services\CounterPins::class)->set($this->manager, '4718');

        $this->post($this->url(), $this->buy(['ask_phone' => '0', 'approver_id' => $this->manager->id, 'approver_pin' => '4718']))
            ->assertSessionHasNoErrors();

        $trade = TradeIn::query()->sole();
        $this->assertSame(TradeIn::DONE, $trade->status);
        $this->assertSame((int) $this->manager->id, (int) $trade->approved_by);
        $this->assertNotNull($trade->voucher_id);
        $this->assertSame(0, Approval::query()->where('action', 'buy_back')->count(), 'PIN-এর পথে ইঞ্জিনে অনুরোধ গেল');
    }

    private function aFlow(): void
    {
        $flow = ApprovalFlow::create(['module' => 'sales', 'action' => 'buy_back', 'threshold_amount' => null]);

        ApprovalFlowStep::create([
            'approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->manager->id,
        ]);
    }

    private function pending(): Approval
    {
        return Approval::query()->where('module', 'sales')->where('action', 'buy_back')
            ->where('status', Approval::PENDING)->latest('id')->firstOrFail();
    }

    private function url(): string
    {
        return route('sales.pos.buy_back', ['counter' => 1]);
    }

    /**
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private function buy(array $over = []): array
    {
        $checks = [];
        foreach (BuyBackChecks::QUESTIONS as $key => $answers) {
            $checks[$key] = $key === BuyBackChecks::BATTERY ? '90' : $answers[0];
        }

        return ['customer_id' => $this->seller->id, 'trade_in' => array_merge([
            'product_id' => $this->phone->id,
            'imei' => self::OLD1,
            'grade_id' => UsedGrade::query()->where('code', 'C')->value('id'),
            'price' => '15000',
            'nid' => '1990123456789',
            'declared' => '1',
            'data_wiped' => '1',
            'neir_checked' => '1',
            'checks' => $checks,
            'ask_phone' => '1',
        ], $over), 'photos' => ['nid' => UploadedFile::fake()->image('nid.jpg', 640, 400)]];
    }
}
