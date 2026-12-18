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
use App\Modules\Beauty\Models\Academy\EnrolmentDue;
use App\Modules\Beauty\Models\Academy\Student;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি একাডেমি ([[EnrolmentEngine]]): ভর্তিতে কিস্তি (শেষটায় পয়সার বাকি), আসন ভরা হলে না, বাকির বেশি আদায় না,
 *   হাজিরা কম বা ফি বাকি থাকলে সার্টিফিকেট না, একবারই নম্বর; আদায় আগাম দায়ে (২১৬১), ব্যাচ শেষে আয়ে (৪৩৮০), শেষের পরের আদায় সরাসরি আয়ে।
 */
final class AStudentIsCertifiedOnlyWhenPresentAndPaidUpTest extends TestCase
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

    public function test_from_enrolment_to_certificate_and_the_fees_reach_income_when_the_batch_ends(): void
    {
        $academy = app(EnrolmentEngine::class);
        $cash = (int) app(VoucherService::class)->moneyAccounts()->first()->id;
        $course = Course::query()->create(['code' => 'HAIR-1', 'name' => 'Basic hair cutting', 'hours' => 40, 'fee' => '10000', 'installments' => 3, 'min_attendance' => '75', 'active' => true]);
        $start = CarbonImmutable::today()->subDays(10);
        $batch = Batch::query()->create(['course_id' => $course->id, 'branch_id' => CompanyContext::branchId(), 'name' => 'Jan-A', 'starts_on' => $start->toDateString(), 'capacity' => 1, 'state' => 'open']);
        $rina = Student::query()->create(['name' => 'Rina', 'phone' => '01700000001']);
        $mitu = Student::query()->create(['name' => 'Mitu', 'phone' => '01700000002']);

        $e = $academy->enrol((int) $batch->id, (int) $rina->id, '0', null);
        $this->assertSame(['3333.3300', '3333.3300', '3333.3400'], EnrolmentDue::query()->where('enrolment_id', $e)->orderBy('seq')->pluck('amount')->map(fn ($a) => (string) $a)->all());
        $this->assertSame('full', $this->refused(fn () => $academy->enrol((int) $batch->id, (int) $mitu->id, '0', null)));
        $this->assertSame('already', $this->refused(function () use ($academy, $batch, $rina): void {
            Batch::query()->whereKey($batch->id)->update(['capacity' => 5]);
            $academy->enrol((int) $batch->id, (int) $rina->id, '0', null);
        }));

        $this->assertSame('too_much', $this->refused(fn () => $academy->pay($e, '10000.01', $cash, null)));
        $academy->pay($e, '4000', $cash, null);
        $this->assertSame('4000.0000', $this->balance(StandardChart::COURSE_FEES_ADVANCE), '⛔ চলতি ব্যাচের ফি আগাম দায়ে বসেনি।');
        $this->assertSame(['3333.3300', '666.6700', '0.0000'], EnrolmentDue::query()->where('enrolment_id', $e)->orderBy('seq')->pluck('paid')->map(fn ($a) => (string) $a)->all());

        // হাজিরা: ৪ দিনে ২ দিন — ৫০% < ৭৫%
        foreach ([0, 1, 2, 3] as $i) {
            $academy->mark((int) $batch->id, $start->addDays($i)->toDateString(), $i < 2 ? [$e] : []);
        }
        $this->assertSame('bad_date', $this->refused(fn () => $academy->mark((int) $batch->id, CarbonImmutable::tomorrow()->toDateString(), [$e])));
        $this->assertSame('attendance_short', $this->refused(fn () => $academy->certify($e)));
        foreach ([2, 3] as $i) {
            $academy->mark((int) $batch->id, $start->addDays($i)->toDateString(), [$e]); // আবার দিলে বদলায়
        }
        $this->assertSame('fees_due', $this->refused(fn () => $academy->certify($e)));

        $academy->pay($e, '6000', $cash, null);
        $no = $academy->certify($e);
        $this->assertStringStartsWith('CERT-', $no);
        $this->assertSame('certified', $this->refused(fn () => $academy->certify($e)));

        // ব্যাচ শেষ — আগাম ফি আয়ে
        $this->assertSame('10000.0000', $academy->close((int) $batch->id));
        $this->assertSame('0.0000', $this->balance(StandardChart::COURSE_FEES_ADVANCE), '⛔ ব্যাচ শেষের পরে আগাম দায়ে টাকা রয়ে গেল।');
        $this->assertSame('10000.0000', $this->balance(StandardChart::COURSE_FEES));
        $this->assertSame('closed', $this->refused(fn () => $academy->close((int) $batch->id)));
    }
}
