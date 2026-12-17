<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Models\Doctor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ফার্মেসির ডাক্তারের তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬; [[DoctorController]], [[Doctor::forCounter()]])।
 *
 * ⓘ যা ধরে: তালিকা খোলে আর খোঁজে (নাম/ফোন/BMDC), বন্ধগুলো টিক দিলে তবেই; নতুন আর বদল;
 *   কাউন্টার থেকে quick — নতুন ডাক্তার JSON-এ, একই BMDC (ফাঁকা/ছোট হাতে লিখলেও) আবার দিলে আগেরটাই, দ্বিতীয় সারি নয়;
 *   নাম ছাড়া ৪২২; চাবি ছাড়া ৪০৩; অন্য কোম্পানির ডাক্তার তালিকায়, কাউন্টারে বা বদলের পাতায় আসে না।
 */
final class ThePharmacyKeepsItsDoctorsTest extends TestCase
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
        $this->actingAs($this->owner);
    }

    public function test_the_list_searches_hides_the_inactive_and_saves(): void
    {
        $this->post(route('sales.doctor.store'), ['name' => 'Dr. Ayesha Rahman', 'designation' => 'MBBS, FCPS (Medicine)',
            'specialty' => 'Medicine', 'bmdc_no' => 'a 12345', 'phone' => '01711000000', 'chamber' => 'Popular, Dhanmondi'])
            ->assertRedirect(route('sales.doctor.index'));
        $ayesha = Doctor::query()->where('name', 'Dr. Ayesha Rahman')->firstOrFail();
        $this->assertSame('A12345', $ayesha->bmdc_no, 'BMDC এক ছাঁচে — ফাঁকা বাদ, বড় হাতে।');
        $this->assertSame('Dr. Ayesha Rahman, MBBS, FCPS (Medicine)', $ayesha->label());

        $old = Doctor::query()->create(['company_id' => $this->company->id, 'name' => 'Dr. Retired Karim', 'is_active' => false]);

        $this->get(route('sales.doctor.index'))->assertOk()->assertSee('Dr. Ayesha Rahman')->assertDontSee('Dr. Retired Karim');
        $this->get(route('sales.doctor.index', ['inactive' => 1]))->assertOk()->assertSee('Dr. Retired Karim');
        $this->get(route('sales.doctor.index', ['q' => 'A12345']))->assertOk()->assertSee('Dr. Ayesha Rahman');
        $this->get(route('sales.doctor.index', ['q' => '01711']))->assertOk()->assertSee('Dr. Ayesha Rahman');
        $this->get(route('sales.doctor.create'))->assertOk();
        $this->get(route('sales.doctor.edit', $ayesha->id))->assertOk()->assertSee('Popular, Dhanmondi');

        $this->post(route('sales.doctor.store'), ['name' => 'Someone else', 'bmdc_no' => 'A12345'])->assertSessionHasErrors('bmdc_no');
        $this->put(route('sales.doctor.update', $old->id), ['name' => 'Dr. Retired Karim', 'is_active' => '1'])->assertRedirect();
        $this->assertTrue($old->fresh()->is_active);

        $this->assertSame(['Dr. Ayesha Rahman', 'Dr. Retired Karim'], array_column(Doctor::forCounter(), 'name'));
        $this->assertStringContainsString('a12345', Doctor::forCounter()[0]['find']);
    }

    public function test_the_counter_adds_a_doctor_once_per_bmdc(): void
    {
        $first = $this->postJson(route('sales.doctor.quick'), ['name' => 'Dr. Hasan', 'designation' => 'MBBS', 'bmdc_no' => 'B-777', 'phone' => '01800000000'])
            ->assertCreated()->assertJsonPath('label', 'Dr. Hasan, MBBS')->assertJsonPath('designation', 'MBBS');
        $again = $this->postJson(route('sales.doctor.quick'), ['name' => 'Hasan (typed again)', 'bmdc_no' => 'b-777'])->assertOk();

        $this->assertSame($first->json('id'), $again->json('id'), 'একই BMDC — আগের ডাক্তারই।');
        $this->assertSame(1, Doctor::query()->where('bmdc_no', 'B-777')->count());

        $this->postJson(route('sales.doctor.quick'), ['designation' => 'MBBS'])->assertStatus(422)->assertJsonValidationErrors('name');

        $nobody = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $nobody->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($nobody)->postJson(route('sales.doctor.quick'), ['name' => 'Dr. Sneak'])->assertForbidden();
        $this->actingAs($nobody)->get(route('sales.doctor.index'))->assertForbidden();
        $this->assertSame(0, Doctor::query()->where('name', 'Dr. Sneak')->count());
    }

    public function test_another_companys_doctor_stays_in_its_own_company(): void
    {
        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        $theirs = CompanyContext::forCompany($other->id, fn () => Doctor::query()->create(['company_id' => $other->id, 'name' => 'Dr. Other Shop', 'bmdc_no' => 'Z999', 'is_active' => true]));

        $this->get(route('sales.doctor.index'))->assertOk()->assertDontSee('Dr. Other Shop');
        $this->get(route('sales.doctor.edit', $theirs->id))->assertNotFound();
        $this->assertNotContains('Dr. Other Shop', array_column(Doctor::forCounter(), 'name'));

        // ⓘ একই BMDC এই কোম্পানিতে নতুন ডাক্তার — অন্য কোম্পানির সারি ফেরত আসে না
        $mine = $this->postJson(route('sales.doctor.quick'), ['name' => 'Dr. Same Number', 'bmdc_no' => 'Z999'])->assertCreated();
        $this->assertNotSame($theirs->id, $mine->json('id'));
    }
}
