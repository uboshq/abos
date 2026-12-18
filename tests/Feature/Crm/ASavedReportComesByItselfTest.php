<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ReportSubscription;
use App\Modules\Crm\Models\SavedReport;
use App\Modules\Crm\Services\ReportSubscriptions;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৩ — রাখা রিপোর্ট নিজে থেকে আসে ([[ReportSubscriptions]])।
 *
 * ⛔ যা ধরে: নিজের জন্য নেওয়া; সময় হলে একবারই আসে (একই দিনে দু'বার নয়), আগের বারের সংখ্যার পাশে; ঘড়িতে কেউ ঢোকা না থাকলেও
 *   প্রাপকের দেয়ালে চলে আর পরে কাউকে "ঢোকা" রেখে যায় না; রিপোর্ট আর না দেখলে থামে, কারণসহ।
 */
final class ASavedReportComesByItselfTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        foreach (['crm.report.build', 'crm.ticket.view'] as $key) {
            Permission::findOrCreate($key, 'web');
            $this->owner->givePermissionTo($key);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    private function report(bool $shared = false, ?int $owner = null): SavedReport
    {
        return SavedReport::query()->create(['company_id' => $this->company->id, 'owner_user_id' => $owner ?? $this->owner->id,
            'name' => 'Open complaints', 'object' => 'tickets', 'settings' => ['object' => 'tickets', 'measure' => 'count'], 'is_shared' => $shared]);
    }

    public function test_a_daily_report_comes_once_a_day_and_says_how_it_moved(): void
    {
        $report = $this->report();
        $this->post(route('crm.builder.every', $report->id), ['frequency' => 'daily'])->assertSessionHasNoErrors();
        $this->assertSame('daily', ReportSubscription::query()->value('frequency'));

        Auth::forgetGuards();
        $desk = app(ReportSubscriptions::class);
        $morning = CarbonImmutable::today()->setTime(9, 0);

        $this->assertSame(0, $desk->sendDue($this->company->id, CarbonImmutable::today()->setTime(7, 0)));
        $this->assertSame(1, $desk->sendDue($this->company->id, $morning));
        $this->assertSame(0, $desk->sendDue($this->company->id, $morning->addHour()));
        $this->assertNull(Auth::user());

        $sub = ReportSubscription::query()->firstOrFail();
        $this->assertSame($morning->toDateString(), $sub->last_sent_on?->toDateString());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $this->owner->id)->where('type', 'crm.report_ready')->count());

        $this->assertSame(1, $desk->sendDue($this->company->id, $morning->addDay()));
    }

    public function test_it_stops_when_the_report_is_no_longer_seen_and_off_removes_it(): void
    {
        $colleague = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $colleague->companies()->attach($this->company->id, ['is_active' => true]);
        $shared = $this->report(true, $colleague->id);

        $this->post(route('crm.builder.every', $shared->id), ['frequency' => 'weekly'])->assertSessionHasNoErrors();
        $shared->forceFill(['is_shared' => false])->save();

        Auth::forgetGuards();
        $today = CarbonImmutable::today()->setTime(9, 0);
        $this->assertSame(0, app(ReportSubscriptions::class)->sendDue($this->company->id, $today));
        $sub = ReportSubscription::query()->firstOrFail();
        $this->assertFalse($sub->is_active);
        $this->assertSame('report_hidden', $sub->stopped_because);

        $mine = $this->report();
        $this->actingAs($this->owner->fresh());
        $this->post(route('crm.builder.every', $mine->id), ['frequency' => 'monthly'])->assertSessionHasNoErrors();
        $this->post(route('crm.builder.every', $mine->id), ['frequency' => 'off'])->assertSessionHasNoErrors();
        $this->assertSame(0, ReportSubscription::query()->where('report_id', $mine->id)->count());

        /* ⓘ অন্যের না-ভাগ-করা রিপোর্ট নেওয়া যায় না */
        $this->post(route('crm.builder.every', $shared->id), ['frequency' => 'daily'])->assertNotFound();
    }

    private function subscribe(SavedReport $report, string $frequency, array $more = []): ReportSubscription
    {
        return ReportSubscription::query()->create(['company_id' => $this->company->id, 'report_id' => $report->id, 'user_id' => $this->owner->id,
            'frequency' => $frequency, 'hour' => 8, 'is_active' => true] + $more);
    }

    /* ⛔ রিভিউ (abos-64) ৬ — আজকের দিনের নয় এমন সাপ্তাহিক-মাসিক আগে ছাঁকা হয় (SQL-এ), তাই সারির সীমা কাউকে চিরকাল আটকায় না */
    public function test_only_todays_subscriptions_are_picked_and_other_days_wait(): void
    {
        $today = CarbonImmutable::today()->setTime(9, 0);
        $other = $today->addDays(2);
        $weekly = $this->subscribe($this->report(), 'weekly', ['weekday' => $other->dayOfWeekIso]);
        $monthly = $this->subscribe($this->report(), 'monthly', ['monthday' => $today->day]);
        Auth::forgetGuards();

        $this->assertSame(1, app(ReportSubscriptions::class)->sendDue($this->company->id, $today));
        $this->assertNull($weekly->fresh()?->last_sent_on);
        $this->assertSame($today->toDateString(), $monthly->fresh()?->last_sent_on?->toDateString());
        $this->assertSame(1, app(ReportSubscriptions::class)->sendDue($this->company->id, $other));
    }

    /* ⛔ রিভিউ ৭ — একটার ভুল বাকিদের থামায় না, আগের মানুষ ফেরে, আর পরপর তিনবারে খবরটা থামে কারণসহ */
    public function test_a_failing_report_does_not_stop_the_others_and_stops_itself_after_three_tries(): void
    {
        $bad = $this->subscribe($this->report(), 'daily');
        $deals = SavedReport::query()->create(['company_id' => $this->company->id, 'owner_user_id' => $this->owner->id,
            'name' => 'Deals', 'object' => 'deals', 'settings' => ['object' => 'deals', 'measure' => 'count'], 'is_shared' => false]);
        $good = $this->subscribe($deals, 'daily');
        DB::listen(function ($query): void {
            if (str_contains($query->sql, 'crm_tickets')) {
                throw new RuntimeException('tickets table is down');
            }
        });
        $this->actingAs($this->owner->fresh());
        $before = Auth::id();

        $day = CarbonImmutable::today()->setTime(9, 0);
        $this->assertSame(1, app(ReportSubscriptions::class)->sendDue($this->company->id, $day));
        $this->assertSame($before, Auth::id(), 'the person before comes back');
        $this->assertSame($day->toDateString(), $good->fresh()?->last_sent_on?->toDateString());
        $this->assertSame(1, (int) $bad->fresh()?->failures);
        $this->assertTrue((bool) $bad->fresh()?->is_active);

        app(ReportSubscriptions::class)->sendDue($this->company->id, $day->addMinutes(5));
        app(ReportSubscriptions::class)->sendDue($this->company->id, $day->addMinutes(10));
        $this->assertFalse((bool) $bad->fresh()?->is_active);
        $this->assertSame('failing', $bad->fresh()?->stopped_because);
    }

    /* ⛔ রিভিউ ৮ — কোম্পানি থেকে সরানো মানুষের কাছে আর যায় না */
    public function test_a_person_taken_off_the_company_gets_no_more_reports(): void
    {
        $colleague = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $sub = ReportSubscription::query()->create(['company_id' => $this->company->id, 'report_id' => $this->report(true)->id, 'user_id' => $colleague->id,
            'frequency' => 'daily', 'hour' => 8, 'is_active' => true]);
        Auth::forgetGuards();

        $this->assertSame(0, app(ReportSubscriptions::class)->sendDue($this->company->id, CarbonImmutable::today()->setTime(9, 0)));
        $this->assertSame('person_off', $sub->fresh()?->stopped_because);
    }
}
