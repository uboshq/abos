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
}
