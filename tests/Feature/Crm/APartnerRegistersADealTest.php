<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\DealRegistration;
use App\Modules\Crm\Models\Partner;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনার পোর্টাল আর ডিল রেজিস্ট্রেশন ([[PartnerDesk]], [[PartnerPortalController]], [[PartnerController]])।
 *
 * - কর্মী আমন্ত্রণ দেন; লিংক একবারই দেখানো, ডাটাবেজে কেবল sha256।
 * - পার্টনার নিজে পাসওয়ার্ড বসান, ঢোকেন, ডিল রেজিস্টার করেন; অনুমোদনে লিড খোলে আর ৯০ দিনের সুরক্ষা।
 * - একই ফোনে দ্বিতীয় পার্টনারের জমায় পতাকা, আর সুরক্ষার মধ্যে তাঁর অনুমোদন হয় না।
 * - নতুন লিংক দিলে খোলা সেশন বাইরে; বন্ধ পার্টনার বা স্থগিত কোম্পানির দরজা ৪০৪।
 */
final class APartnerRegistersADealTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set($this->company->id, $this->branch); // ⓘ পারমিশনের টিম = কোম্পানি — না বসালে model_has_permissions.company_id null
        Permission::findOrCreate('crm.partners.manage', 'web');
        $this->owner->givePermissionTo('crm.partners.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->asStaff();
    }

    private function asStaff(): void
    {
        CompanyContext::set($this->company->id, $this->branch);
        $this->actingAs($this->owner->fresh());
    }

    /** কর্মী আমন্ত্রণ দেন — ফেরত লিংকের চাবি */
    private function invite(string $name, string $email): string
    {
        $this->asStaff();
        $this->post(route('crm.partners.store'), ['name' => $name, 'email' => $email, 'branch_id' => $this->branch, 'owner_user_id' => $this->owner->id])
            ->assertSessionHasNoErrors()->assertSessionHas('door_link');
        $link = (string) session('door_link');
        $this->assertMatchesRegularExpression('~/crm/partner/([A-Za-z0-9]{40})$~', $link);

        return substr($link, -40);
    }

    /** পার্টনার হিসেবে: কর্মীর লগইন ছাড়া, কোম্পানি লিংক থেকে */
    private function asGuest(): void
    {
        auth()->logout();
        CompanyContext::clear();
    }

    private function enter(string $door): void
    {
        $this->asGuest();
        $this->get(route('crm.partner.door', $door))->assertOk()->assertSee(__('crm::partners.set_password'));
        $this->post(route('crm.partner.password', $door), ['password' => 'a-long-pass-9', 'password_confirmation' => 'a-long-pass-9'])
            ->assertRedirect(route('crm.partner.home', $door));
    }

    public function test_a_partner_registers_and_an_approval_opens_a_protected_lead(): void
    {
        $door = $this->invite('Rahim Traders', 'rahim@partner.test');
        $this->assertSame(hash('sha256', $door), Partner::query()->withoutGlobalScopes()->value('door_hash'));
        $this->assertDatabaseMissing('crm_partners', ['door_hash' => $door]);

        $this->enter($door);
        $this->post(route('crm.partner.register', $door), ['prospect' => 'Karim Store', 'phone' => '01711-445566', 'expected_value' => '250000.50'])
            ->assertRedirect(route('crm.partner.home', $door));
        /* ⓘ দু'বার চাপলেও একটাই */
        $this->post(route('crm.partner.register', $door), ['prospect' => 'Karim Store', 'phone' => '+8801711445566']);
        $this->assertSame(1, DealRegistration::query()->withoutGlobalScopes()->count());
        $this->get(route('crm.partner.home', $door))->assertOk()->assertSee('Karim Store')->assertSee(__('crm::partners.status.pending'));

        $reg = DealRegistration::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->branch, (int) $reg->branch_id);
        $this->assertNull($reg->lead_id);

        $this->asStaff();
        $this->get(route('crm.partners.registrations', ['status' => 'pending']))->assertOk()->assertSee('Karim Store');
        $this->post(route('crm.partners.approve', $reg->id), ['note' => 'Go ahead'])->assertSessionHasNoErrors();

        $reg->refresh();
        $this->assertSame(DealRegistration::APPROVED, $reg->status);
        $this->assertNotNull($reg->lead_id);
        $this->assertSame(today()->addDays(DealRegistration::PROTECTED_DAYS)->toDateString(), $reg->protected_until?->toDateString());
        $lead = DB::table('sal_leads')->where('id', $reg->lead_id)->first();
        $this->assertSame('Karim Store', $lead->name);
        $this->assertSame('referral', $lead->source);
        $this->assertSame((int) $this->owner->id, (int) $lead->owner_user_id);

        /* ⓘ একবারই */
        $this->post(route('crm.partners.approve', $reg->id))->assertSessionHasErrors('note');
    }

    public function test_a_second_partner_on_the_same_phone_is_flagged_and_cannot_be_approved_while_protected(): void
    {
        $first = $this->invite('First Partner', 'first@partner.test');
        $second = $this->invite('Second Partner', 'second@partner.test');

        $this->enter($first);
        $this->post(route('crm.partner.register', $first), ['prospect' => 'Shared Buyer', 'phone' => '01811223344']);
        $this->asStaff();
        $this->post(route('crm.partners.approve', DealRegistration::query()->withoutGlobalScopes()->firstOrFail()->id))->assertSessionHasNoErrors();

        $this->enter($second);
        $this->post(route('crm.partner.register', $second), ['prospect' => 'Shared Buyer Ltd', 'phone' => '+880 1811-223344']);
        $late = DealRegistration::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('partner', $late->clash);
        /* ⓘ পার্টনার কোন মিল তা দেখেন না */
        $this->get(route('crm.partner.home', $second))->assertOk()->assertDontSee(__('crm::partners.clashes.partner'));

        $this->asStaff();
        $this->post(route('crm.partners.approve', $late->id))->assertSessionHasErrors('note');
        $this->assertSame(DealRegistration::PENDING, $late->fresh()?->status);
        $this->post(route('crm.partners.reject', $late->id), ['note' => 'Already registered by another partner'])->assertSessionHasNoErrors();
        $this->assertSame(DealRegistration::REJECTED, $late->fresh()?->status);
    }

    public function test_a_wrong_password_a_new_link_and_a_turned_off_partner_keep_the_door_shut(): void
    {
        $door = $this->invite('Door Partner', 'door@partner.test');
        $this->enter($door);

        /* ⓘ পাসওয়ার্ড বসানো একবারই */
        $this->post(route('crm.partner.password', $door), ['password' => 'another-pass-1', 'password_confirmation' => 'another-pass-1'])
            ->assertSessionHasErrors('password');

        $this->post(route('crm.partner.logout', $door))->assertRedirect(route('crm.partner.door', $door));
        $this->post(route('crm.partner.login', $door), ['password' => 'not-the-pass'])->assertSessionHasErrors('password');
        $this->post(route('crm.partner.login', $door), ['password' => 'a-long-pass-9'])->assertRedirect(route('crm.partner.home', $door));

        /* ⓘ নতুন লিংক: আগের লিংক ৪০৪, আর খোলা সেশন নতুন লিংকেও চলে না */
        $partner = Partner::query()->withoutGlobalScopes()->firstOrFail();
        $this->asStaff();
        $this->post(route('crm.partners.door', $partner->id))->assertSessionHas('door_link');
        $fresh = substr((string) session('door_link'), -40);
        $this->asGuest();
        $this->get(route('crm.partner.home', $door))->assertNotFound();
        $this->get(route('crm.partner.home', $fresh))->assertRedirect(route('crm.partner.door', $fresh));

        /* ⓘ বন্ধ পার্টনার ৪০৪ */
        $this->asStaff();
        $this->post(route('crm.partners.toggle', $partner->id))->assertSessionHasNoErrors();
        $this->asGuest();
        $this->get(route('crm.partner.door', $fresh))->assertNotFound();
    }

    public function test_a_suspended_company_shuts_the_partner_door(): void
    {
        $door = $this->invite('Paused Partner', 'paused@partner.test');
        Company::query()->withoutGlobalScopes()->whereKey($this->company->id)->update(['is_active' => false, 'platform_status' => 'suspended']);
        $this->asGuest();

        $this->get(route('crm.partner.door', $door))->assertNotFound();
        $this->get(route('crm.partner.door', str_repeat('a', 40)))->assertNotFound();
    }
}
