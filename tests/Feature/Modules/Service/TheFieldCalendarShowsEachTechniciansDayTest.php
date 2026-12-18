<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৩ — মাঠের ভিজিটের ক্যালেন্ডার: টেকনিশিয়ান ধরে সারি, দিন আর সপ্তাহ, শাখার দেয়াল, ছুটি।
 */
final class TheFieldCalendarShowsEachTechniciansDayTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $main;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->main = (int) $this->company->defaultBranch()?->id;
        $this->other = (int) (Branch::query()->where('company_id', $this->company->id)->where('id', '!=', $this->main)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-FIELD', 'name_en' => 'Field branch', 'type' => 'branch'])->id);
        CompanyContext::set($this->company->id, $this->main);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
        Carbon::setTestNow(Carbon::parse('2027-01-13 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param list<string> $keys */
    private function person(string $name, array $keys, int $branch): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $branch, 'view_all_branches' => false]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function tech(string $name, int $branch, ?string $offUntil = null): Technician
    {
        return Technician::query()->create(['branch_id' => $branch, 'user_id' => $this->person($name, ['service.job.view'], $branch)->id,
            'is_active' => true, 'off_until' => $offUntil]);
    }

    private function visit(Technician $t, string $at, string $state = FieldVisit::PLANNED): FieldVisit
    {
        $job = JobCard::query()->create([
            'branch_id' => $t->branch_id, 'document_no' => 'JOB-CAL-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);

        return FieldVisit::query()->create(['branch_id' => $t->branch_id, 'job_card_id' => $job->id, 'technician_id' => $t->id,
            'address' => 'House 1', 'scheduled_at' => Carbon::parse($at), 'duration_minutes' => 60, 'state' => $state])->load('job');
    }

    public function test_the_day_shows_a_row_per_technician_of_the_branch_and_their_visits_by_the_hour(): void
    {
        $rahim = $this->tech('Rahim Tech', $this->main);
        $karim = $this->tech('Karim Tech', $this->main, '2027-01-14');
        $far = $this->tech('Far Tech', $this->other);
        $mine = $this->visit($rahim, '2027-01-13 10:30');
        $tomorrow = $this->visit($rahim, '2027-01-14 11:00');
        $cancelled = $this->visit($rahim, '2027-01-13 15:00', FieldVisit::CANCELLED);
        $farVisit = $this->visit($far, '2027-01-13 10:00');

        $boss = $this->person('Boss', ['service.job.view', 'service.field.manage'], $this->main);
        $page = $this->actingAs($boss)->get(route('service.field.board', ['date' => '2027-01-13']))->assertOk();

        $page->assertSee('Rahim Tech')->assertSee('Karim Tech')->assertDontSee('Far Tech');
        $page->assertSee('data-visit="'.$mine->id.'"', false)->assertSee($mine->job->document_no);
        $page->assertDontSee('data-visit="'.$tomorrow->id.'"', false);
        $page->assertDontSee('data-visit="'.$cancelled->id.'"', false);
        $page->assertDontSee('data-visit="'.$farVisit->id.'"', false);
        $page->assertSee(__('service::field.board_leave'));
        $page->assertSee('10:00');
    }

    public function test_the_week_shows_seven_days_and_a_technician_sees_only_their_own_row(): void
    {
        $rahim = $this->tech('Rahim Tech', $this->main);
        $karim = $this->tech('Karim Tech', $this->main);
        $later = $this->visit($rahim, '2027-01-14 16:00');
        $karims = $this->visit($karim, '2027-01-15 09:00');
        $nextWeek = $this->visit($rahim, '2027-01-17 09:00');

        $page = $this->actingAs($rahim->user)->get(route('service.field.board', ['date' => '2027-01-13', 'view' => 'week']))->assertOk();
        $page->assertSee('data-visit="'.$later->id.'"', false);
        $page->assertDontSee('data-visit="'.$nextWeek->id.'"', false);
        $page->assertDontSee('Karim Tech')->assertDontSee('data-visit="'.$karims->id.'"', false);
    }

    public function test_the_calendar_is_closed_without_the_service_view_key(): void
    {
        $nobody = $this->person('Nobody', [], $this->main);
        $this->actingAs($nobody)->get(route('service.field.board'))->assertForbidden();
    }

    /** ⭐ ফাঁক ৯৫ — দিনের পথ: প্রথম নির্ধারিত থেকে শুরু, তারপর কাছেরটা; স্থানাঙ্কহীন আর শেষ হওয়া বাদ */
    public function test_the_day_route_goes_to_the_nearest_next(): void
    {
        $v = function (string $at, ?float $lat, ?float $lng, string $state = \App\Modules\Service\Models\FieldVisit::PLANNED): \App\Modules\Service\Models\FieldVisit {
            $m = new \App\Modules\Service\Models\FieldVisit(['scheduled_at' => $at, 'latitude' => $lat, 'longitude' => $lng]);
            $m->state = $state;

            return $m;
        };
        $route = \App\Modules\Service\Services\FieldService::route([
            $v('2027-01-10 10:00', 23.80, 90.40),             // ⓘ শুরু
            $v('2027-01-10 11:00', 23.90, 90.50),             // ⓘ দূরে
            $v('2027-01-10 11:30', 23.81, 90.41),             // ⓘ একই ঘণ্টায় কাছে — আগে
            $v('2027-01-10 13:00', null, null),                // ⓘ স্থানাঙ্ক নেই
            $v('2027-01-10 09:00', 23.0, 90.0, \App\Modules\Service\Models\FieldVisit::DONE), // ⓘ শেষ
        ]);

        $this->assertCount(3, $route['order']);
        $this->assertSame(1, $route['skipped']);
        $this->assertSame('https://www.google.com/maps/dir/23.8,90.4/23.81,90.41/23.9,90.5', $route['url']);

        // ⓘ রিভিউ: ১১টার বুকিং বিকেলের কাছের ভিজিটের আগে যায়
        $timed = \App\Modules\Service\Services\FieldService::route([
            $v('2027-01-10 10:00', 23.80, 90.40), $v('2027-01-10 11:00', 23.90, 90.50), $v('2027-01-10 16:00', 23.81, 90.41),
        ]);
        $this->assertSame('https://www.google.com/maps/dir/23.8,90.4/23.9,90.5/23.81,90.41', $timed['url'], '⛔ গ্রাহককে বলা সময় মানা হয়নি।');
    }
}
