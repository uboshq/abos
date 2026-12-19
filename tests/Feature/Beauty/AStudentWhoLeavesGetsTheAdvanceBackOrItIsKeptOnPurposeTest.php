<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Enrolment\EnrolmentEngine;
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
use Tests\TestCase;

/**
 * ⭐ বিউটি একাডেমি (Tab2-এর review, CO ১৯ ডিসেম্বর):
 *   - কোর্সের ভ্যাটের হার সেবার মতো (বাইরে হলে ফি + ভ্যাট); প্রতিটা আদায়ের ভেতরের ভ্যাট আদায়ের দিনেই ভ্যাটের খাতে;
 *   - একই ফর্ম দুবার চাপলে একটাই আদায় (চাবি);
 *   - ছেড়ে যাওয়া ছাত্রের অগ্রিম ব্যাচ বন্ধে আয়ে যায় না — ফেরত (ভাগে ভাগে, ভ্যাট আনুপাতিক, বেশি নয়) নয়তো ইচ্ছে করে আয়ে রাখা।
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

        $academy->pay($mitu, '1150', $cash, null); // ১০০০ + ভ্যাট ১৫০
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
        $this->assertSame('500.0000', $academy->forfeit($mitu, null));
        $this->assertSame('2500.0000', $moved(StandardChart::COURSE_FEES, $income));
        $this->assertSame('0.0000', $moved(StandardChart::COURSE_FEES_ADVANCE, $advance));
        $this->assertSame('nothing_held', $this->refused(fn () => $academy->forfeit($mitu, null)));
        $this->assertSame('too_much_back', $this->refused(fn () => $academy->refund($mitu, '1', $cash, null)));
    }
}
