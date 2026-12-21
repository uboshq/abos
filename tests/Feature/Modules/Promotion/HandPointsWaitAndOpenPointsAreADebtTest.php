<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\PointAdjustment;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Promotion\Services\PointAdjustments;
use App\Modules\Promotion\Services\PointsLiability;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ রিওয়ার্ড পয়েন্ট P2 (CO/মালিক, ২০ ডিসেম্বর ২০২৬):
 *
 *   ⓵ হাতে পয়েন্ট বদল — অনুমোদনের ছক না থাকলে সরাসরি খাতায় (আগের মতো)
 *   ⓶ ছক থাকলে অনুমোদনের অপেক্ষা: আগে বসে না, দ্বিতীয় অনুরোধ নয়, অনুমোদনে বসে, প্রত্যাখ্যানে নয়
 *   ⓷ পয়েন্টের দায় (IFRS 15) শুরুতে বন্ধ — কিছুই লেখে না
 *   ⓸ চালু হলে খাতা মাপের সমান হয় (দায় বাড়লে ডেবিট বিক্রি, কমলে উল্টো), দ্বিতীয়বার কিছু লেখে না
 *   ⓹ দায়ের পাতা খোলে, বোতাম খাতা মেলায়
 */
final class HandPointsWaitAndOpenPointsAreADebtTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->customer = Customer::query()->whereKeyNot($walkIn)->orderBy('id')->firstOrFail();
    }

    public function test_without_a_flow_the_hand_change_lands_at_once(): void
    {
        $ledger = app(LoyaltyLedger::class);
        $before = $ledger->balance((int) $this->customer->id);

        $row = app(PointAdjustments::class)->request($this->customer, '250', 'পুরোনো কার্ডের পয়েন্ট', false, $this->owner);

        $this->assertSame(PointAdjustment::APPLIED, $row->status);
        $this->assertNotNull($row->loyalty_entry_id);
        $this->assertSame(0, bccomp(bcadd($before, '250', 4), $ledger->balance((int) $this->customer->id), 4), '⛔ ছক ছাড়া বদল খাতায় বসল না।');

        $this->expectException(ValidationException::class);
        app(PointAdjustments::class)->request($this->customer, '-999999', 'বেশি কাটা', false, $this->owner);
    }

    public function test_with_a_flow_the_change_waits_and_lands_only_on_approval(): void
    {
        $signer = $this->aSigner();
        $ledger = app(LoyaltyLedger::class);
        $before = $ledger->balance((int) $this->customer->id);

        $row = app(PointAdjustments::class)->request($this->customer, '300', 'অভিযোগের ক্ষতিপূরণ', false, $this->owner);

        $this->assertSame(PointAdjustment::PENDING, $row->status);
        $this->assertNotNull($row->approval_id, '⛔ অনুমোদনের কাগজ হলো না।');
        $this->assertSame(0, bccomp($before, $ledger->balance((int) $this->customer->id), 4), '⛔ অনুমোদনের আগেই পয়েন্ট বসল।');

        try {
            app(PointAdjustments::class)->request($this->customer, '50', 'আবার', false, $this->owner);
            $this->fail('⛔ একই ক্রেতার দ্বিতীয় অপেক্ষমাণ বদল খুলে গেল।');
        } catch (ValidationException) {
            $this->assertSame(1, PointAdjustment::query()->where('customer_id', $this->customer->id)->where('status', PointAdjustment::PENDING)->count());
        }

        app(ApprovalEngine::class)->approve(Approval::query()->findOrFail($row->approval_id), $signer);

        $this->assertSame(PointAdjustment::APPLIED, $row->fresh()->status, '⛔ অনুমোদন হলেও বদল বসল না।');
        $this->assertSame(0, bccomp(bcadd($before, '300', 4), $ledger->balance((int) $this->customer->id), 4));

        $refused = app(PointAdjustments::class)->request($this->customer, '100', 'চেনা মুখ', false, $this->owner);
        app(ApprovalEngine::class)->reject(Approval::query()->findOrFail($refused->approval_id), $signer, 'কারণ নেই');

        $this->assertSame(PointAdjustment::REJECTED, $refused->fresh()->status);
        $this->assertSame(0, bccomp(bcadd($before, '300', 4), $ledger->balance((int) $this->customer->id), 4), '⛔ প্রত্যাখ্যাত বদলও বসে গেল।');
    }

    public function test_the_points_liability_writes_nothing_until_switched_on(): void
    {
        app(PointAdjustments::class)->request($this->customer, '1000', 'শুরু', false, $this->owner);
        $vouchers = Voucher::query()->count();

        $this->assertNull(app(PointsLiability::class)->trueUp(), '⛔ সেটিং বন্ধ, তবু দায়ের জাবেদা হলো।');
        $this->assertSame($vouchers, Voucher::query()->count());
    }

    public function test_the_books_follow_the_open_points_both_ways_and_only_once(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('promotion.points_defer', true);
        $settings->set('promotion.points_redemption_rate', 50);
        $settings->set('promotion.loyalty_point_value', '1');
        $liability = app(PointsLiability::class);

        app(PointAdjustments::class)->request($this->customer, '1000', 'শুরু', false, $this->owner);
        $first = $liability->trueUp();

        $this->assertNotNull($first, '⛔ খোলা পয়েন্ট আছে, তবু দায় লেখা হলো না।');
        $this->assertSame(0, bccomp($liability->target(), $liability->book(), 2), '⛔ খাতা মাপের সমান হলো না।');
        $this->assertSame(0, bccomp('0', $liability->figures(now()->startOfMonth(), now())['difference'], 2));
        $this->assertSame($this->lineOf($first, StandardChart::SALES), 'debit', '⛔ দায় বাড়ায় বিক্রি ডেবিট হয়নি।');

        $this->assertNull($liability->trueUp(), '⛔ মেলানো খাতায় আবার জাবেদা হলো।');

        $bookBefore = $liability->book();
        app(PointAdjustments::class)->request($this->customer, '-400', 'ভুলে দেওয়া', false, $this->owner);
        $second = $liability->trueUp();

        $this->assertNotNull($second);
        $this->assertSame($this->lineOf($second, StandardChart::SALES), 'credit', '⛔ দায় কমায় আয় ফেরেনি।');
        $this->assertSame(0, bccomp(bcsub($bookBefore, '200', 2), $liability->book(), 2), '⛔ ৪০০ পয়েন্ট × ৫০% = ২০০ টাকা দায় কমার কথা।');
    }

    public function test_the_page_opens_and_its_button_matches_the_books(): void
    {
        app(SettingsService::class)->set('promotion.points_defer', true);
        app(PointAdjustments::class)->request($this->customer, '500', 'শুরু', false, $this->owner);

        $this->get(route('promotion.points.liability'))->assertOk()
            ->assertSee('data-points-liability', false)
            ->assertSee('data-points-liability-run', false);

        $this->post(route('promotion.points.liability.true_up'))->assertRedirect(route('promotion.points.liability'));
        $liability = app(PointsLiability::class);
        $this->assertSame(0, bccomp($liability->target(), $liability->book(), 2), '⛔ বোতামে খাতা মিলল না।');

        $this->get(route('promotion.points.edit'))->assertOk()->assertSee('data-points-section="defer"', false);
    }

    /** ⭐ পয়েন্ট প্রথমবার চালু হলে দায়ের সুইচও চালু — আয় বেশি দেখায় না (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) */
    public function test_turning_points_on_turns_the_debt_on_too(): void
    {
        $settings = app(SettingsService::class);
        $this->assertFalse((bool) $settings->get('promotion.points_defer', false), 'প্রস্তুতিটাই ভুল।');

        $this->put(route('promotion.points.update'), ['settings' => ['promotion.points_auto' => '1']])->assertRedirect();
        $settings->flush();

        $this->assertTrue((bool) $settings->get('promotion.points_auto', false), 'প্রস্তুতিটাই ভুল — পয়েন্ট চালু হয়নি।');
        $this->assertTrue((bool) $settings->get('promotion.points_defer', false), '⛔ পয়েন্ট চালু, অথচ দায় বন্ধ।');
    }

    private function lineOf(Voucher $voucher, string $code): string
    {
        $account = StandardChart::accountFor($code);
        $line = $voucher->lines()->where('account_id', $account->id)->firstOrFail();

        return bccomp((string) $line->debit, '0', 2) > 0 ? 'debit' : 'credit';
    }

    private function aSigner(): User
    {
        $flow = ApprovalFlow::query()->create(['company_id' => $this->company->id, 'module' => PointAdjustments::MODULE,
            'action' => PointAdjustments::ACTION, 'threshold_amount' => null, 'is_active' => true]);

        $signer = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $signer->companies()->attach($this->company->id, ['is_active' => true]);
        ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $signer->id]);

        return $signer->fresh();
    }
}
