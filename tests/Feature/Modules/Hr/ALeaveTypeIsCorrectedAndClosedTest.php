<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Hr;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\NoticeCategory;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveType;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ছুটির ধরন আর নোটিশের ধরন শুধরানো, বন্ধ আর আবার চালু করা যায় (২ জানুয়ারি ২০২৭) — আগে কেবল বানানো যেত।
 *
 * ভাঙার উপায়: [[LeaveController::updateType()]]-এর "আবেদন হয়ে গেলে" পাহারা সরালে বেতনসহ-র দাবি লাল;
 * [[LeaveController::ownType()]]-এর কোম্পানির শর্ত সরালে অন্য কোম্পানির দাবি লাল।
 */
final class ALeaveTypeIsCorrectedAndClosedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private LeaveType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->type = LeaveType::query()->create(['code' => 'FIXME', 'name_en' => 'Anual', 'days_per_year' => 5, 'is_paid' => true, 'is_active' => true]);
    }

    public function test_the_row_menu_opens_the_form_and_the_name_and_days_are_corrected(): void
    {
        $this->get(route('hr.leave_type.index'))->assertOk()
            ->assertSee(e(route('hr.leave_type.index', ['edit' => $this->type->id])), false)
            ->assertSee(e(route('hr.leave_type.state', $this->type->id)), false);
        $this->get(route('hr.leave_type.index', ['edit' => $this->type->id]))->assertOk()
            ->assertSee('value="Anual"', false)->assertSee(e(route('hr.leave_type.update', $this->type->id)), false);

        $this->put(route('hr.leave_type.update', $this->type->id), ['name_en' => 'Yearly outing', 'days_per_year' => '12', 'is_paid' => '1', 'code' => 'OTHER'])
            ->assertSessionHasNoErrors()->assertRedirect(route('hr.leave_type.index'));

        $this->type->refresh();
        $this->assertSame(['FIXME', 'Yearly outing', '12.0', true], [$this->type->code, $this->type->name_en, (string) $this->type->days_per_year, $this->type->is_paid]);
    }

    public function test_paid_or_unpaid_is_fixed_once_someone_has_applied(): void
    {
        $send = fn () => $this->put(route('hr.leave_type.update', $this->type->id), ['name_en' => 'Yearly outing', 'days_per_year' => '5']);

        $send()->assertSessionHasNoErrors();
        $this->assertFalse($this->type->refresh()->is_paid, 'আবেদন না থাকলে বদলানো যায়।');
        $this->type->forceFill(['is_paid' => true])->save();

        $worker = Employee::query()->create(['branch_id' => CompanyContext::branchId(), 'code' => 'EMP-LT', 'name_en' => 'Leave Taker', 'joining_date' => '2026-01-01']);
        $this->post(route('hr.leave.store'), ['employee_id' => $worker->id, 'leave_type_id' => $this->type->id,
            'from_date' => '2026-10-20', 'to_date' => '2026-10-20', 'days' => '1'])->assertSessionHasNoErrors();

        $send()->assertSessionHasErrors(['is_paid' => __('hr::validation.leave_type_paid_locked')]);
        $this->assertTrue($this->type->refresh()->is_paid, '⛔ আবেদন থাকা ধরন বিনা বেতনের হয়ে গেল — পুরনো বেতনের হিসাব উল্টে যেত।');
        $this->get(route('hr.leave_type.index', ['edit' => $this->type->id]))->assertOk()->assertSee(__('hr::validation.leave_type_paid_locked'));
    }

    public function test_a_type_is_closed_and_opened_and_another_companys_is_out_of_reach(): void
    {
        $this->post(route('hr.leave_type.state', $this->type->id))->assertSessionHas('saved', __('hr::message.leave_type_closed'));
        $this->assertFalse($this->type->refresh()->is_active);
        $this->post(route('hr.leave_type.state', $this->type->id));
        $this->assertTrue($this->type->refresh()->is_active);

        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $theirs = CompanyContext::forCompany($other->id, fn () => LeaveType::query()->create(['code' => 'THEIRS', 'name_en' => 'Theirs', 'days_per_year' => 5, 'is_paid' => true, 'is_active' => true]));
        $this->post(route('hr.leave_type.state', $theirs->id))->assertNotFound();
        $this->put(route('hr.leave_type.update', $theirs->id), ['name_en' => 'Mine now', 'days_per_year' => '1'])->assertNotFound();
    }

    public function test_a_notice_category_is_corrected_and_a_closed_one_is_not_offered(): void
    {
        $kind = NoticeCategory::query()->create(['company_id' => $this->company->id, 'code' => 'SAFE', 'name_en' => 'Saftey', 'is_active' => true]);

        $this->get(route('system_admin.notice.category.index', ['edit' => $kind->id]))->assertOk()->assertSee('value="Saftey"', false);
        $this->put(route('system_admin.notice.category.update', $kind->id), ['name_en' => 'Workplace safety', 'default_priority' => 'high', 'needs_approval' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Workplace safety', $kind->refresh()->name_en);
        $this->assertTrue($kind->needs_approval);

        $this->get(route('system_admin.notice.create'))->assertOk()->assertSee('SAFE - ');
        $this->post(route('system_admin.notice.category.state', $kind->id));
        $this->assertFalse($kind->refresh()->is_active);
        $this->get(route('system_admin.notice.create'))->assertOk()->assertDontSee('SAFE - ');
    }
}
