<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ বিউটির গ্রাহক-পাতা, web ([[CustomerController]]; নমুনা B0 ট্যাব ৬ আর ৮): তালিকা আর পাতা খোলে, গোপন অংশ চাবি ছাড়া
 * তালাবন্ধ দেখায়, রঙের ফর্মুলা পাতা থেকে নতুন লাইন হয়ে যোগ হয়, পরিবারের সদস্য ফোন দিয়ে আসে আর যায়।
 */
final class TheGuestPageShowsOneProfileAndAddsOnlyNewLinesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set((int) $company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('beauty.enabled', true);
    }

    private function guest(string $phone = '01719000881', string $name = 'Nusrat GPX-ALPHA'): Customer
    {
        $id = app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branchId);

        return Customer::query()->findOrFail($id);
    }

    public function test_the_list_finds_the_guest_and_her_page_opens(): void
    {
        $guest = $this->guest();

        $this->get(route('beauty.customer.index', ['q' => 'GPX-ALPHA']))->assertOk()
            ->assertSee('GPX-ALPHA')->assertSee(route('beauty.customer.show', $guest), false);

        $this->get(route('beauty.customer.show', $guest))->assertOk()
            ->assertSee('data-guest-head', false)->assertSee('data-guest-prepaid', false)
            ->assertSee('data-guest-sensitive', false)->assertSee('data-guest-timeline', false)
            ->assertSee('data-guest-formulas', false)->assertSee('data-guest-family', false)
            ->assertDontSee('data-guest-locked', false);
    }

    public function test_without_the_key_the_secret_part_is_locked_on_the_page(): void
    {
        $guest = $this->guest();
        app(BeautyProfileCard::class)->saveSensitive((int) $guest->id, 'Paraben GPX-SECRET', null, null, null, $this->owner);

        Permission::findOrCreate('beauty.view', 'web');
        // ⓘ ব্যবহারকারীর company_id নেই (company_user পিভট) — গোপন চাবি ছাড়া একজন নিজে বানানো
        $clerk = User::factory()->create(['current_company_id' => CompanyContext::id()]);
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->assertNotNull($clerk, 'a user without the sensitive key');
        $clerk->givePermissionTo('beauty.view');

        $this->actingAs($clerk)->get(route('beauty.customer.show', $guest))->assertOk()
            ->assertSee('data-guest-locked', false)->assertDontSee('GPX-SECRET');
        $this->actingAs($clerk)->post(route('beauty.customer.sensitive', $guest), ['allergies' => 'none'])->assertForbidden();
    }

    public function test_a_formula_from_the_page_is_a_new_line_and_the_old_one_stays(): void
    {
        $guest = $this->guest();
        $show = route('beauty.customer.show', $guest);

        $this->from($show)->post(route('beauty.customer.formula', $guest), ['shades' => '6.1 GPX-FIRST', 'shade_grams' => '30'])
            ->assertRedirect($show)->assertSessionHasNoErrors();
        $this->from($show)->post(route('beauty.customer.formula', $guest), ['shades' => '7.3 GPX-SECOND', 'developer_percent' => '6'])
            ->assertRedirect($show);

        $this->assertSame(2, ColourFormula::query()->where('customer_id', $guest->id)->count(), 'two lines, none overwritten');
        $this->get($show)->assertSee('GPX-FIRST')->assertSee('GPX-SECOND');
        $this->from($show)->post(route('beauty.customer.formula', $guest), [])->assertSessionHasErrors('shades');
    }

    public function test_a_family_member_comes_by_phone_and_leaves_both_ways(): void
    {
        $guest = $this->guest();
        $show = route('beauty.customer.show', $guest);

        $this->from($show)->post(route('beauty.customer.family', $guest), ['member_phone' => '01719000882', 'relation' => 'daughter', 'may_use' => '1'])
            ->assertRedirect($show)->assertSessionHasNoErrors();
        $member = Customer::query()->where('company_id', CompanyContext::id())->where('phone', 'like', '%1719000882')->firstOrFail();
        $this->assertTrue(FamilyMember::query()->where('member_customer_id', $member->id)->exists());
        $this->get($show)->assertSee('data-guest-member', false);

        $this->from($show)->delete(route('beauty.customer.unfamily', [$guest, $member]))->assertRedirect($show);
        $this->assertFalse(FamilyMember::query()->where('member_customer_id', $member->id)->exists());
    }

    public function test_a_consent_from_the_desk_is_recorded(): void
    {
        $guest = $this->guest();
        $show = route('beauty.customer.show', $guest);

        $this->from($show)->post(route('beauty.customer.consent', $guest), ['channel' => 'sms', 'granted' => '1'])->assertRedirect($show);
        $this->assertTrue(app(BeautyProfileCard::class)->card((int) $guest->id, $this->owner)['consents']['sms']);
    }
}
