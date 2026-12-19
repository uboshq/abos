<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Enrolment\EnrolmentEngine;
use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Beauty\Models\Academy\Enrolment;
use App\Core\Engines\Enrolment\EnrolmentRefused;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Academy\Batch;
use App\Modules\Beauty\Models\Academy\Course;
use App\Modules\Beauty\Models\Academy\EnrolmentPayment;
use App\Modules\Beauty\Models\Academy\Student;
use App\Modules\MasterData\Models\Tax;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ বিউটি একাডেমি (Tab2-এর review, CO ১৯ ডিসেম্বর):
 *   - কোর্সের ভ্যাটের হার সেবার মতো (বাইরে হলে ফি + ভ্যাট); প্রতিটা আদায়ের ভেতরের ভ্যাট আদায়ের দিনেই ভ্যাটের খাতে;
 *   - একই ফর্ম দুবার চাপলে একটাই আদায় (চাবি);
 *   - ছেড়ে যাওয়া ছাত্রের অগ্রিম ব্যাচ বন্ধে আয়ে যায় না — ফেরত (ভাগে ভাগে, ভ্যাট আনুপাতিক, বেশি নয়) নয়তো ইচ্ছে করে আয়ে রাখা।
 *   - (দ্বিতীয় review) চাবি ভর্তি ধরে, বাজেয়াপ্তেও চাবি; ভ্যাট যে খাতে বসেছিল ফেরত সেখান থেকে; শাখার দেয়াল — অন্য শাখার মানুষ ৪০৪,
 *     টাকার খাত কেবল ব্যাচের শাখার।
 */
final class AStudentWhoLeavesGetsTheAdvanceBackOrItIsKeptOnPurposeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    private function refused(callable $call): string
    {
        try {
            $call();
        } catch (EnrolmentRefused $e) {
            return $e->reason;
        }
        $this->fail('⛔ একাডেমি "না" বলেনি।');
    }

    private function balance(string $code): string
    {
        return bcadd((string) LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id)
            ->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) as b')->value('b'), '0', 4);
    }

    public function test_vat_on_each_payment_one_payment_per_click_and_a_leavers_advance_is_refunded_or_kept_never_earned_by_itself(): void
    {
        $academy = app(EnrolmentEngine::class);
        $cash = (int) app(VoucherService::class)->moneyAccounts()->first()->id;
        $vat15 = Tax::query()->create(['company_id' => CompanyContext::id(), 'code' => 'ACAD-VAT15', 'name_en' => 'VAT 15%', 'name_bn' => 'ভ্যাট ১৫%',
            'rate' => '15', 'kind' => 'vat', 'is_inclusive' => false, 'is_active' => true]);
        $course = Course::query()->create(['code' => 'NAIL-1', 'name' => 'Nail art', 'fee' => '10000', 'installments' => 1, 'min_attendance' => '75', 'active' => true, 'vat_rate_id' => $vat15->id]);
        $batch = Batch::query()->create(['course_id' => $course->id, 'branch_id' => CompanyContext::branchId(), 'name' => 'Feb-A',
            'starts_on' => CarbonImmutable::today()->subDays(5)->toDateString(), 'capacity' => 5, 'state' => 'open']);
        $rina = $academy->enrol((int) $batch->id, (int) Student::query()->create(['name' => 'Rina', 'phone' => '01700000011'])->id, '0', null);
        $mitu = $academy->enrol((int) $batch->id, (int) Student::query()->create(['name' => 'Mitu', 'phone' => '01700000012'])->id, '0', null);
        [$advance, $vat, $income] = [$this->balance(StandardChart::COURSE_FEES_ADVANCE), $this->balance(StandardChart::VAT_PAYABLE), $this->balance(StandardChart::COURSE_FEES)];
        $moved = fn (string $code, string $from): string => bcsub($this->balance($code), $from, 4);

        // ⓘ ভ্যাট বাইরে: দেওয়ার ফি ১১৫০০; বেশি নয়
        $this->assertSame('too_much', $this->refused(fn () => $academy->pay($rina, '11500.01', $cash, null)));

        // ⓘ একই চাবিতে দুবার — একটাই আদায়; ২৩০০-র ভেতরে ভ্যাট ৩০০
        $first = $academy->pay($rina, '2300', $cash, null, 'click-1');
        $this->assertSame($first, $academy->pay($rina, '2300', $cash, null, 'click-1'));
        $this->assertSame(1, EnrolmentPayment::query()->where('enrolment_id', $rina)->count(), '⛔ এক চাপে দুই আদায়।');
        $this->assertSame(['2000.0000', '300.0000'], [$moved(StandardChart::COURSE_FEES_ADVANCE, $advance), $moved(StandardChart::VAT_PAYABLE, $vat)]);
        $this->assertSame((int) StandardChart::accountFor(StandardChart::VAT_PAYABLE)->id, (int) EnrolmentPayment::query()->where('enrolment_id', $rina)->value('vat_account_id'),
            '⛔ আদায়ের সারিতে ভ্যাটের খাত লেখা নেই।');

        // ⓘ চাবি ভর্তি ধরে — রিনার চাবি মিতুর আদায়ে রিনার সূত্র ফেরায় না
        $this->assertNotSame($first, $academy->pay($mitu, '1150', $cash, null, 'click-1')); // ১০০০ + ভ্যাট ১৫০
        $academy->drop($mitu);
        $this->assertSame('not_dropped', $this->refused(fn () => $academy->refund($rina, '100', $cash, null)));
        $this->assertSame('too_much_back', $this->refused(fn () => $academy->refund($mitu, '1150.01', $cash, null)));

        // ⓘ অর্ধেক ফেরত: ৫৭৫ = ৫০০ নিট + ৭৫ ভ্যাট; একই চাবিতে আবার — কিছু না
        $academy->refund($mitu, '575', $cash, null, 'back-1');
        $academy->refund($mitu, '575', $cash, null, 'back-1');
        $this->assertSame(['2500.0000', '375.0000'], [$moved(StandardChart::COURSE_FEES_ADVANCE, $advance), $moved(StandardChart::VAT_PAYABLE, $vat)]);

        // ⓘ ব্যাচ বন্ধ — কেবল রিনার নিট আয়ে; মিতুর বাকি অগ্রিম (৫০০) দায়েই থাকে
        $this->assertSame('2000.0000', $academy->close((int) $batch->id));
        $this->assertSame('2000.0000', $moved(StandardChart::COURSE_FEES, $income));
        $this->assertSame('500.0000', $moved(StandardChart::COURSE_FEES_ADVANCE, $advance), '⛔ ছেড়ে যাওয়া ছাত্রের অগ্রিম আপনা-আপনি আয়ে গেল।');

        // ⓘ বাকিটা ইচ্ছে করে রাখা — নিট আয়ে, দায় শূন্য; আর ফেরত বা রাখা নয়
        $this->assertSame('500.0000', $academy->forfeit($mitu, null, null, 'keep-1'));
        $this->assertSame('0.0000', $academy->forfeit($mitu, null, null, 'keep-1'), '⛔ একই চাবিতে দুবার বাজেয়াপ্ত।');
        $this->assertSame('2500.0000', $moved(StandardChart::COURSE_FEES, $income));
        $this->assertSame('0.0000', $moved(StandardChart::COURSE_FEES_ADVANCE, $advance));
        $this->assertSame('nothing_held', $this->refused(fn () => $academy->forfeit($mitu, null)));
        $this->assertSame('too_much_back', $this->refused(fn () => $academy->refund($mitu, '1', $cash, null)));
    }

    public function test_a_batch_of_another_branch_is_not_found_and_its_money_goes_only_through_its_own_branchs_accounts(): void
    {
        app(SettingsService::class)->set('beauty.enabled', true);
        $company = (int) CompanyContext::id();
        $home = (int) CompanyContext::branchId();
        $away = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $company)->whereKeyNot($home)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $away, 'ডেমোতে দ্বিতীয় শাখা নেই।');
        $academy = app(EnrolmentEngine::class);
        $course = Course::query()->create(['code' => 'NAIL-W', 'name' => 'Nail wall', 'fee' => '1000', 'installments' => 1, 'min_attendance' => '0', 'active' => true]);
        $batch = Batch::query()->create(['course_id' => $course->id, 'branch_id' => $away, 'name' => 'Away-A',
            'starts_on' => CarbonImmutable::today()->toDateString(), 'capacity' => 5, 'state' => 'open']);
        $enrolment = Enrolment::query()->findOrFail($academy->enrol((int) $batch->id, (int) Student::query()->create(['name' => 'Joya', 'phone' => '01700000013'])->id, '0', null));

        // ⓘ ঠিকানায় public_id — মালিক দেখেন; সংখ্যার ঠিকানা আর খোলে না
        $this->get(route('beauty.academy.batch', ['batch' => $batch->public_id]))->assertOk();
        $this->get('/beauty/academy/batches/'.$batch->id)->assertNotFound();

        // ⓘ টাকার খাত: ব্যাচের শাখার বাইরের টিলের খাত বাছা যায় না
        $sibling = Account::query()->where('money_kind', Account::CASH)->postable()->firstOrFail();
        $homeTill = $sibling->replicate(['public_id']);
        $homeTill->forceFill(['code' => 'ACAD-TILL-H', 'name_en' => 'ACAD-TILL-H', 'name_bn' => 'ACAD-TILL-H'])->save();
        CashTill::query()->create(['company_id' => $company, 'branch_id' => $home, 'account_id' => $homeTill->id, 'code' => 'TILL-ACAD-H',
            'name_en' => 'Till academy home', 'holder_id' => auth()->id(), 'is_active' => true]);
        $this->post(route('beauty.academy.pay', ['batch' => $batch->public_id, 'enrolment' => $enrolment->public_id]),
            ['amount' => '100', 'money_account_id' => $homeTill->id])->assertSessionHasErrors('money_account_id');
        $this->assertSame(0, EnrolmentPayment::query()->where('enrolment_id', $enrolment->id)->count());

        // ⓘ শুধু নিজের শাখার মানুষ — অন্য শাখার ব্যাচ, ভর্তি, ফেরত, বাজেয়াপ্ত সব ৪০৪
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $company, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $home]);
        app(DataScope::class)->forget();
        foreach (['beauty.view', 'beauty.academy.manage'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.academy.manage']);
        $this->actingAs($clerk);
        $at = ['batch' => $batch->public_id, 'enrolment' => $enrolment->public_id];
        $this->get(route('beauty.academy.batch', ['batch' => $batch->public_id]))->assertNotFound();
        $this->post(route('beauty.academy.pay', $at), ['amount' => '100', 'money_account_id' => (int) app(VoucherService::class)->moneyAccounts()->first()->id])->assertNotFound();
        $this->post(route('beauty.academy.refund', $at), ['amount' => '1', 'money_account_id' => (int) app(VoucherService::class)->moneyAccounts()->first()->id])->assertNotFound();
        $this->post(route('beauty.academy.forfeit', $at))->assertNotFound();
        $this->post(route('beauty.academy.drop', $at))->assertNotFound();
        $this->get(route('beauty.academy.index'))->assertOk()->assertDontSee('Away-A');
        $this->assertSame(0, EnrolmentPayment::query()->where('enrolment_id', $enrolment->id)->count());
    }
}
