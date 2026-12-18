<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — Service পাতার ফাঁক, ধাপ ৩: নতুন বানানোর ফর্ম (লোনার, দাম, টেকনিশিয়ান)।
 *
 * ⓘ যা ধরে: খালি ফর্ম লাগার ঘর দেখিয়ে ফেরে, কিছু লেখা হয় না; অন্য কোম্পানির শাখা বা মানুষ নেওয়া হয় না; কেবল দেখার চাবি
 *   আছে এমন মানুষ ফর্মও খুলতে পারেন না, জমাও দিতে পারেন না (৪০৩)।
 */
final class TheServiceFormsTakeOnlyWhatIsTheirsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->other = Company::query()->whereKeyNot($this->company->id)->orderBy('id')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_an_empty_form_says_what_it_needs_and_writes_nothing(): void
    {
        $this->post(route('service.loaner.store'), [])->assertSessionHasErrors(['name']);
        $this->post(route('service.price.store'), [])->assertSessionHasErrors(['name', 'labour_price']);
        $this->post(route('service.technician.store'), [])->assertSessionHasErrors(['user_id']);

        $this->assertSame(0, Loaner::query()->count() + PriceItem::query()->count() + Technician::query()->count());
    }

    public function test_another_companys_branch_or_person_is_refused(): void
    {
        $away = Branch::query()->withoutGlobalScopes()->create(['company_id' => $this->other->id, 'code' => 'SVF-OTHER', 'name_en' => 'Other co branch', 'is_active' => true]);
        $stranger = User::factory()->create(['is_active' => true, 'current_company_id' => $this->other->id]);
        $stranger->companies()->attach($this->other->id, ['is_active' => true]);

        $this->post(route('service.loaner.store'), ['name' => 'Loaner X', 'branch_id' => $away->id])->assertSessionHasErrors(['branch_id']);
        $this->post(route('service.technician.store'), ['user_id' => $stranger->id])->assertSessionHasErrors(['user_id']);

        $this->assertSame(0, Loaner::query()->withoutGlobalScopes()->count(), '⛔ অন্য কোম্পানির শাখায় লোনার বসল।');
        $this->assertSame(0, Technician::query()->withoutGlobalScopes()->count(), '⛔ অন্য কোম্পানির মানুষ টেকনিশিয়ান হলেন।');
    }

    public function test_a_viewer_can_neither_open_nor_send_the_forms(): void
    {
        $viewer = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['service.view', 'service.job.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $viewer->givePermissionTo(['service.view', 'service.job.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer->fresh());

        foreach (['loaner', 'price', 'technician'] as $what) {
            $this->get(route("service.{$what}.create"))->assertForbidden();
        }
        $this->post(route('service.loaner.store'), ['name' => 'Loaner V'])->assertForbidden();
        $this->post(route('service.price.store'), ['name' => 'Screen', 'labour_price' => '500'])->assertForbidden();
        $this->assertSame(0, Loaner::query()->count() + PriceItem::query()->count());
    }
}
