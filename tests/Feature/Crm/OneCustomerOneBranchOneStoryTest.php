<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\CustomerMark;
use App\Modules\Crm\Models\CustomerStanding;
use App\Modules\Crm\Models\CustomerTier;
use App\Modules\Crm\Models\Mark;
use App\Modules\Crm\Models\StandingMove;
use App\Modules\Crm\Services\ConsentRegister;
use App\Modules\Crm\Services\CustomerMarks;
use App\Modules\Crm\Services\CustomerTimeline;
use App\Modules\Crm\Services\TierPlacement;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Crm\Support\TimelineEntry;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C1: এক গ্রাহক, এক শাখা, এক টাইমলাইন — স্তর, চিহ্ন আর সম্মতিসহ (১৬ ডিসেম্বর ২০২৬)।
 *
 * ⛔ মালিকের নিয়ম (১২ ডিসেম্বর): একই মানুষ প্রতিটা শাখায় আলাদা গ্রাহক-ID, আলাদা হিসাব। এখানে "একই মানুষ" মানে
 * একই ফোন নম্বর, দুই শাখায় দুই গ্রাহক। প্রতিটা দাবি দেখায় যে এক শাখার কিছু অন্য শাখার গ্রাহকের ঘাড়ে চাপে না।
 * ⓘ ঘটনাগুলো NEXUS-এর টেস্ট থেকে নেওয়া: ACustomerStandsWhereItsPurchasesPutItTest (স্তর), আর সম্মতির নিয়ম V609।
 */
final class OneCustomerOneBranchOneStoryTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $here;

    private Customer $there;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        /* ⓘ ডেমোতে কোনো পাকা বিল নেই (Mac run crm-c1-c), তাই একজন গ্রাহককে দুটো পাকা বিল দেওয়া হয় */
        $this->here = Customer::query()->orderBy('id')->firstOrFail();
        $year = FinancialYear::query()->where('is_current', true)->firstOrFail()->id;
        foreach (['CRM-T-1' => '12000', 'CRM-T-2' => '8000'] as $no => $total) {
            SalesInvoice::create([
                'company_id' => $this->company->id, 'branch_id' => $this->here->branch_id ?? $this->company->defaultBranch()?->id,
                'financial_year_id' => $year, 'document_no' => $no, 'customer_id' => $this->here->id,
                'trx_date' => now()->subDays(3)->toDateString(), 'subtotal' => $total, 'total' => $total, 'status' => 'confirmed',
            ]);
        }
        if (blank($this->here->phone)) {
            $this->here->forceFill(['phone' => '01711000111'])->saveQuietly();
        }
        if ($this->here->branch_id === null) {
            $this->here->forceFill(['branch_id' => $this->company->defaultBranch()?->id])->saveQuietly();
        }

        $other = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)
            ->where('id', '!=', $this->here->branch_id)->first()
            ?? Branch::query()->create([
                'company_id' => $this->company->id, 'code' => 'CRM2', 'name_en' => 'Second Branch', 'is_active' => true,
            ]);

        /* একই মানুষ, অন্য শাখা: অন্য ID, অন্য কোড, একই ফোন */
        $this->there = $this->here->replicate(['public_id']); // ⓘ নতুন সারি, নতুন public_id (rt21v2: Duplicate customers_public_id)
        $this->there->forceFill([
            'branch_id' => $other->id,
            'code' => substr('X'.$this->here->code, 0, 20),
        ])->saveQuietly();
    }

    public function test_the_timeline_shows_this_customers_bills_and_nothing_from_the_other_branch(): void
    {
        $timeline = app(CustomerTimeline::class)->for($this->here);
        $bills = $timeline->filter(fn (TimelineEntry $e) => $e->kind === 'bill');

        $this->assertNotEmpty($bills, 'A customer with a posted bill shows it on the timeline.');
        $owners = SalesInvoice::query()->withoutGlobalScopes()
            ->whereIn('id', $bills->pluck('sourceId'))->pluck('customer_id')->unique()->values()->all();
        $this->assertSame([(int) $this->here->id], array_map('intval', $owners));

        $this->assertTrue(
            app(CustomerTimeline::class)->for($this->there)->filter(fn (TimelineEntry $e) => $e->kind === 'bill')->isEmpty(),
            'The same person in another branch is another customer: none of these bills are theirs.',
        );

        $dates = $timeline->map(fn (TimelineEntry $e) => $e->at->getTimestamp())->all();
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates, 'The newest comes first.');
    }

    public function test_a_no_in_one_branch_stops_promotions_there_only_and_never_receipts(): void
    {
        $register = app(ConsentRegister::class);

        $this->assertTrue($register->mayPromote($this->here, ConsentChannel::SMS));
        $register->record(ConsentChannel::SMS, ConsentState::OPT_OUT, ConsentSource::BY_HAND, $this->here, reason: 'বলেছেন দোকানে');

        $this->assertFalse($register->mayPromote($this->here, ConsentChannel::SMS));
        $this->assertTrue($register->mayPromote($this->here, ConsentChannel::WHATSAPP), 'A no on SMS says nothing of WhatsApp.');
        $this->assertTrue($register->mayTell($this->here, ConsentChannel::SMS, 'service'), 'Bills, receipts and dues still go.');
        $this->assertTrue($register->mayPromote($this->there, ConsentChannel::SMS), 'The other branch is another customer.');

        $register->record(ConsentChannel::SMS, ConsentState::OPT_IN, ConsentSource::FORM, $this->here);
        $this->assertTrue($register->mayPromote($this->here, ConsentChannel::SMS), 'The newest word decides.');

        $register->record(ConsentChannel::ALL, ConsentState::OPT_OUT, ConsentSource::STOP_REPLY, $this->here);
        $this->assertFalse($register->mayPromote($this->here, ConsentChannel::WHATSAPP), 'A no on all channels covers each.');
    }

    public function test_a_number_that_said_no_before_it_was_a_customer_is_heard_in_its_own_branch(): void
    {
        $register = app(ConsentRegister::class);
        $register->record(
            ConsentChannel::WHATSAPP, ConsentState::OPT_OUT, ConsentSource::STOP_REPLY,
            branchId: (int) $this->here->branch_id, phone: '+880 '.substr((string) ConsentRegister::phone($this->here->phone), 1),
        );

        $this->assertFalse($register->mayPromote($this->here, ConsentChannel::WHATSAPP));
        $this->assertTrue($register->mayPromote($this->there, ConsentChannel::WHATSAPP));
    }

    public function test_strict_opt_in_sends_nothing_without_a_yes(): void
    {
        $register = app(ConsentRegister::class);

        $this->assertFalse($register->mayPromote($this->here, ConsentChannel::EMAIL, strictOptIn: true));
        $this->assertTrue($register->mayTell($this->here, ConsentChannel::EMAIL, 'service', strictOptIn: true));
    }

    public function test_a_word_once_given_is_never_rewritten_or_erased(): void
    {
        $word = app(ConsentRegister::class)->record(ConsentChannel::SMS, ConsentState::OPT_OUT, ConsentSource::BY_HAND, $this->here);

        try {
            $word->update(['state' => ConsentState::OPT_IN]);
            $this->fail('A consent row was rewritten.');
        } catch (LogicException) {
        }

        try {
            $word->delete();
            $this->fail('A consent row was erased.');
        } catch (LogicException) {
        }

        $this->assertSame(1, ContactConsent::query()->count());
    }

    public function test_a_customer_stands_on_the_best_tier_its_own_bills_clear_and_a_pin_holds(): void
    {
        $placement = app(TierPlacement::class);
        $sum = (string) SalesInvoice::query()->withoutGlobalScopes()
            ->where('customer_id', $this->here->id)->whereIn('status', DocumentStatus::POSTED)
            ->where('trx_date', '>', now()->subMonths(36)->toDateString())->sum('total');
        $this->assertGreaterThan(0, (float) $sum, 'The demo bill falls inside the window.');

        $gold = CustomerTier::query()->create(['code' => 'GOLD', 'name_en' => 'Gold', 'months' => 36, 'min_sales' => $sum, 'min_bills' => 1, 'rank' => 1]);
        $silver = CustomerTier::query()->create(['code' => 'SILVER', 'name_en' => 'Silver', 'months' => 36, 'min_sales' => '1', 'min_bills' => 1, 'rank' => 2]);
        $bronze = CustomerTier::query()->create(['code' => 'BRONZE', 'name_en' => 'Bronze', 'months' => 36, 'min_sales' => '0', 'min_bills' => 0, 'rank' => 3]);

        $this->assertTrue($placement->placeOne($this->here));
        $this->assertSame($gold->id, CustomerStanding::query()->where('customer_id', $this->here->id)->value('tier_id'));
        $this->assertTrue(StandingMove::query()->where('customer_id', $this->here->id)->where('to_tier_id', $gold->id)->where('by_rule', true)->exists());

        $placement->placeOne($this->there);
        $this->assertNull(
            CustomerStanding::query()->where('customer_id', $this->there->id)->value('tier_id'),
            'The same person in another branch has no bills there, so no tier: nothing is added across branches.',
        );

        $gold->update(['min_sales' => bcadd($sum, '1', 4)]);
        $placement->placeAll();
        $this->assertSame($silver->id, CustomerStanding::query()->where('customer_id', $this->here->id)->value('tier_id'));

        $placement->pin($this->here, $bronze, 'মালিকের কথায়');
        $placement->placeAll();
        $this->assertSame($bronze->id, CustomerStanding::query()->where('customer_id', $this->here->id)->value('tier_id'), 'A pinned tier holds through the night.');

        $placement->unpin($this->here);
        $this->assertSame($silver->id, CustomerStanding::query()->where('customer_id', $this->here->id)->value('tier_id'));
        $this->assertSame(5, StandingMove::query()->where('customer_id', $this->here->id)->count(), 'Gold, silver, pin, unpin and back to silver: every move is written.');
    }

    public function test_a_mark_is_given_once_and_taken_off_cleanly(): void
    {
        $marks = app(CustomerMarks::class);
        $vip = Mark::query()->create(['code' => 'VIP', 'name_en' => 'VIP', 'name_bn' => 'ভিআইপি']);

        $marks->give($this->here, $vip);
        $marks->give($this->here, $vip);
        $this->assertSame(1, CustomerMark::query()->where('customer_id', $this->here->id)->count());
        $this->assertSame(['VIP'], $marks->of($this->here)->pluck('code')->all());
        $this->assertTrue($marks->of($this->there)->isEmpty(), 'A mark sits on one branch customer, not the person everywhere.');

        $marks->take($this->here, $vip);
        $this->assertTrue($marks->of($this->here)->isEmpty());
    }
}
