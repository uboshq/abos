<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Reports\BeautyCenterReports;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ বিউটির রিপোর্ট রিপোর্ট সেন্টারে (মালিকের চূড়ান্ত পরিকল্পনা §13-80, "নির্ধারিত সময়ে রিপোর্ট ইমেইলে"; CO ১৯ ডিসেম্বর ২০২৬):
 *   তিনটা রিপোর্ট নিবন্ধিত, তাই সূচি/রপ্তানি/ফোন একই সংজ্ঞায় — বুকিং শাখা ধরে (UTC-তে রাখা সময় দিনের সীমায় ঠিক পড়ে),
 *   আগাম বিক্রি শাখা আর ধরন ধরে, কমিশন কর্মী আর মাস ধরে (ভাড়া বাদ); পাতা খোলে; এক শাখার মানুষ অন্য শাখার সারি পান না।
 */
final class TheSalonReportsGoToTheReportCenterAndCanBeMailedOnScheduleTest extends TestCase
{
    use RefreshDatabase;

    private int $home;

    private int $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->home = (int) $company->defaultBranch()?->id;
        $this->away = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereKeyNot($this->home)->orderBy('id')->value('id');
        CompanyContext::set($company->id, $this->home);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);
    }

    private function booking(int $branch, string $state, CarbonImmutable $at, string $channel = 'desk'): void
    {
        Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $branch, 'channel' => $channel, 'state' => $state,
            'starts_at' => $at->utc()->format('Y-m-d H:i:s'), 'ends_at' => $at->addHour()->utc()->format('Y-m-d H:i:s')]);
    }

    private function sale(int $branch, string $kind, string $net, string $vat): void
    {
        DB::table('bw_prepaid_sales')->insert(['company_id' => CompanyContext::id(), 'branch_id' => $branch, 'kind' => $kind, 'holding_id' => 1, 'customer_id' => 1,
            'net' => $net, 'vat' => $vat, 'total' => bcadd($net, $vat, 4), 'source_type' => 'test', 'source_id' => 1, 'idempotency_key' => (string) Str::uuid(),
            'public_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, array<string, mixed>> */
    private function rows(string $key, array $filters = []): array
    {
        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $result = app(ReportEngine::class)->run($key, $filters + ['from' => $today, 'to' => $today]);

        return array_map(fn ($r): array => (array) $r, $result->rows);
    }

    public function test_three_salon_reports_are_registered_add_up_and_open(): void
    {
        $engine = app(ReportEngine::class);
        foreach ([BeautyCenterReports::BOOKINGS, BeautyCenterReports::PREPAID_SOLD, BeautyCenterReports::COMMISSION] as $key) {
            $this->assertContains($key, $engine->keys(), "⛔ {$key} রিপোর্ট সেন্টারে নেই — সূচি করে পাঠানো যায় না");
        }
        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();

        // ⓘ ভোর ৫টা (ঢাকা) = আগের দিনের রাত ১১টা UTC — তবুও আজকের বুকিং
        $this->booking($this->home, 'completed', $today->setTime(5, 0));
        $this->booking($this->home, 'no_show', $today->setTime(12, 0), 'web');
        $this->booking($this->home, 'cancelled', $today->setTime(15, 0));
        $this->booking($this->home, 'confirmed', $today->addDay()->setTime(10, 0));
        $bookings = $this->rows(BeautyCenterReports::BOOKINGS, ['branch_id' => $this->home]);
        $this->assertCount(1, $bookings);
        $this->assertSame([2, 1, 1, 1, 1], array_map('intval', [$bookings[0]['booked'], $bookings[0]['served'], $bookings[0]['no_show'], $bookings[0]['cancelled'], $bookings[0]['online']]));

        $this->sale($this->home, 'package', '1000', '150');
        $this->sale($this->home, 'package', '500', '75');
        $this->sale($this->away, 'membership', '2000', '300');
        $sold = $this->rows(BeautyCenterReports::PREPAID_SOLD);
        $package = collect($sold)->firstWhere('branch_id', $this->home);
        $this->assertSame(2, (int) $package['sales']);
        $this->assertSame(['1500.0000', '225.0000', '1725.0000'], [bcadd((string) $package['net'], '0', 4), bcadd((string) $package['vat'], '0', 4), bcadd((string) $package['total'], '0', 4)]);

        $pro = Professional::query()->create(['display_name' => 'Rumi', 'engagement' => 'staff', 'home_branch_id' => $this->home]);
        $line = fn (string $ref, string $amount, string $state, string $source = 'service') => CommissionLine::query()->create(['branch_id' => $this->home,
            'professional_id' => $pro->id, 'source' => $source, 'source_ref' => $ref, 'base' => '0', 'amount' => $amount, 'period' => $today->format('Y-m'), 'state' => $state]);
        $line('rc:1', '150', 'open');
        $line('rc:2', '50', 'approved');
        $line('rc:3', '70', 'paid');
        $line('rc:4', '-1000', 'open', 'rent');
        $commission = $this->rows(BeautyCenterReports::COMMISSION);
        $this->assertCount(1, $commission);
        $this->assertSame(['270.0000', '120.0000', '70.0000'], [bcadd((string) $commission[0]['earned'], '0', 4), bcadd((string) $commission[0]['approved'], '0', 4),
            bcadd((string) $commission[0]['paid'], '0', 4)], '⛔ চেয়ার-ভাড়া কমিশনে গোনা হলো, নয়তো অবস্থা গুলিয়েছে।');

        foreach (['bookings', 'prepaid-sold', 'commission'] as $slug) {
            $this->get(route('beauty.report.show', ['slug' => $slug]))->assertOk();
        }
        $this->get(route('beauty.report.show', ['slug' => 'nothing']))->assertNotFound();
    }

    public function test_two_branches_of_one_brand_add_up_under_the_brand(): void
    {
        $company = (int) CompanyContext::id();
        $glow = DB::table('bw_brands')->insertGetId(['company_id' => $company, 'name_en' => 'Glow', 'booking_slug' => 'glow-'.Str::lower(Str::random(6)),
            'active' => true, 'public_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$this->home, $this->away] as $branch) {
            DB::table('bw_branch_profiles')->updateOrInsert(['branch_id' => $branch], ['company_id' => $company, 'brand_id' => $glow, 'public_id' => (string) Str::uuid()]);
        }
        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $this->booking($this->home, 'completed', $today->setTime(10, 0));
        $this->booking($this->home, 'no_show', $today->setTime(11, 0));
        $this->booking($this->away, 'completed', $today->setTime(12, 0), 'web');
        $this->booking($this->away, 'completed', $today->setTime(13, 0));
        $this->sale($this->away, 'package', '1000', '0');

        $rows = $this->rows(BeautyCenterReports::BY_BRAND);
        $this->assertCount(1, $rows, '⛔ এক ব্র্যান্ডের দুই শাখা দুই সারিতে।');
        $r = $rows[0];
        $this->assertSame('Glow', $r['brand_name']);
        $this->assertSame([2, 4, 3, 1, 1, 1], array_map('intval', [$r['branches'], $r['booked'], $r['served'], $r['no_show'], $r['online'], $r['prepaid_sales']]));
        $this->assertSame('25.0', number_format((float) $r['no_show_rate'], 1, '.', ''));
        $this->get(route('beauty.report.show', ['slug' => 'by-brand']))->assertOk()->assertSee('Glow');
    }

    public function test_the_group_page_puts_each_of_the_owners_companies_side_by_side_and_adds_them_up(): void
    {
        $owner = auth()->user();
        $other = $owner->companies()->where('companies.id', '!=', CompanyContext::id())->orderBy('companies.id')->first();
        $this->assertNotNull($other, 'ডেমোর মালিক দ্বিতীয় কোম্পানিতে নেই।');
        $otherBranch = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $other->id)->orderBy('id')->value('id');
        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $this->booking($this->home, 'completed', $today->setTime(10, 0));
        $this->booking($this->home, 'no_show', $today->setTime(11, 0));
        DB::table('bw_appointments')->insert(['company_id' => $other->id, 'branch_id' => $otherBranch, 'channel' => 'desk', 'state' => 'completed',
            'starts_at' => $today->setTime(12, 0)->utc()->format('Y-m-d H:i:s'), 'ends_at' => $today->setTime(13, 0)->utc()->format('Y-m-d H:i:s'),
            'public_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);

        $before = (int) CompanyContext::id();
        $g = app(\App\Modules\Beauty\Reports\BeautyGroupReport::class)->build($owner, $today, $today->endOfDay());
        $byId = collect($g['companies'])->keyBy('id');
        $this->assertSame(2, $byId[CompanyContext::id()]['booked']);
        $this->assertSame(1, $byId[$other->id]['booked'], '⛔ দ্বিতীয় কোম্পানির বুকিং গ্রুপের পাতায় নেই।');
        $this->assertSame(3, $g['total']['booked']);
        $this->assertSame($before, (int) CompanyContext::id(), '⛔ পাতা পড়ার পরে কোম্পানির প্রসঙ্গ বদলে গেছে');
        $this->get(route('beauty.report.group'))->assertOk()->assertSee('data-group-company="'.$other->id.'"', false);
    }

    public function test_a_one_branch_person_sees_only_that_branchs_rows_and_without_the_key_not_the_page(): void
    {
        $this->sale($this->home, 'package', '1000', '0');
        $this->sale($this->away, 'membership', '2000', '0');
        $company = (int) CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $company, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $this->home]);
        app(DataScope::class)->forget();
        foreach (['beauty.view', 'beauty.report.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo('beauty.view');
        $this->actingAs($clerk)->get(route('beauty.report.show', ['slug' => 'prepaid-sold']))->assertForbidden();

        $clerk->givePermissionTo('beauty.report.view');
        $this->actingAs($clerk);
        $this->assertSame([$this->home], array_values(array_unique(array_map(fn (array $r): int => (int) $r['branch_id'], $this->rows(BeautyCenterReports::PREPAID_SOLD)))),
            '⛔ অন্য শাখার আগাম বিক্রি দেখা গেল।');
        $this->get(route('beauty.report.show', ['slug' => 'prepaid-sold']))->assertOk();
        $this->get(route('beauty.report.show', ['slug' => 'commission']))->assertForbidden();
    }
}
