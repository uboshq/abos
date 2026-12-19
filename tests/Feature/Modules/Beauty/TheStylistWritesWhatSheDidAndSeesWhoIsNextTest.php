<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ বিউটি B3 (abos-64) — সেবার পরের নোট আর আগে/পরের ছবি ([[\App\Core\Engines\VisitRecord\VisitRecordEngine]]), আর কর্মীর ফোনের "আমার দিন"।
 *
 * দাবি:
 * - নিজের লাইনে কর্মী নোট লেখেন; অন্যের লাইনে (বুকিং বদলের চাবি ছাড়া) ৪০৩।
 * - ছবির সম্মতি নেই → ছবি ফেরত, কিছু জমা হয় না; সম্মতি দিলে ছবি private disk-এ (AttachmentEngine), আর কেবল নিজের রুটে খোলে।
 * - নোট আর ছবি অতিথির পাতার সময়রেখায়।
 * - "আমার দিন": পরের গ্রাহকের আগের নোট, অ্যালার্জির লাল দাগ — চাবি ছাড়া লেখা নেই; শুরু আর শেষ BookingFlow দিয়ে; শেষ হলেও রিসেপশনে বিল হয়।
 */
final class TheStylistWritesWhatSheDidAndSeesWhoIsNextTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    private User $owner;

    private User $stylist;

    private Professional $tania;

    private Professional $rumana;

    private Service $service;

    private Customer $guest;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        // ⓘ কর্মী — নিজের চাবি কেবল দেখা আর নিজের কমিশন; বুকিং বদলের চাবি নেই, গোপন অংশের চাবিও নেই
        $this->stylist = User::query()->whereHas('companies', fn ($q) => $q->whereKey($this->companyId))->whereKeyNot($this->owner->id)->orderBy('id')->firstOrFail();
        $this->stylist->syncRoles([]);
        $keys = ['beauty.view', 'beauty.appointment.view', 'beauty.commission.view_own'];
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->stylist->syncPermissions($keys);
        $this->assertFalse($this->stylist->fresh()->can('beauty.appointment.update'));
        $this->tania = Professional::query()->create(['display_name' => 'Tania', 'home_branch_id' => $this->branchId, 'user_id' => $this->stylist->id]);
        $this->rumana = Professional::query()->create(['display_name' => 'Rumana', 'home_branch_id' => $this->branchId]);
        $this->service = Service::query()->create(['code' => 'FACIAL', 'name_en' => 'Facial', 'duration_min' => 60, 'price' => '2500']);
        $this->guest = Customer::query()->orderBy('id')->firstOrFail();
    }

    private function booking(string $state, Professional $pro, CarbonImmutable $at): AppointmentLine
    {
        $a = Appointment::query()->forceCreate(['company_id' => $this->companyId, 'branch_id' => $this->branchId, 'channel' => 'desk',
            'customer_id' => $this->guest->id, 'state' => $state, 'starts_at' => $at->utc(), 'ends_at' => $at->utc()->addHour()]);

        return AppointmentLine::query()->forceCreate(['company_id' => $this->companyId, 'appointment_id' => $a->id, 'service_id' => $this->service->id,
            'professional_id' => $pro->id, 'starts_at' => $at->utc(), 'ends_at' => $at->utc()->addHour(), 'price' => '2500']);
    }

    public function test_the_stylist_notes_her_own_line_and_a_photo_needs_the_guests_consent(): void
    {
        $mine = $this->booking(BookingFlow::IN_SERVICE, $this->tania, CarbonImmutable::now('Asia/Dhaka')->startOfHour());
        $other = $this->booking(BookingFlow::IN_SERVICE, $this->rumana, CarbonImmutable::now('Asia/Dhaka')->startOfHour());

        $this->actingAs($this->stylist);
        $this->post(route('beauty.visit.note', $mine->public_id), ['note' => 'Sensitive skin, used the mild mask'])->assertSessionHasNoErrors();
        $this->assertSame('Sensitive skin, used the mild mask', $mine->fresh()->after_note);
        $this->post(route('beauty.visit.note', $other->public_id), ['note' => 'x'])->assertForbidden();

        $photo = fn () => UploadedFile::fake()->image('after.jpg', 400, 400);
        $this->post(route('beauty.visit.photo', $mine->public_id), ['side' => 'after', 'photo' => $photo()])->assertSessionHasErrors('photo');
        $this->assertSame(0, Attachment::query()->where('source_module', 'beauty')->count(), 'সম্মতি ছাড়া কিছুই জমা নয়');

        app(CustomerProfiles::class)->consent((int) $this->guest->id, 'photo', true, 'reception', $this->branchId, (int) $this->owner->id);
        $this->post(route('beauty.visit.photo', $mine->public_id), ['side' => 'after', 'photo' => $photo()])->assertSessionHasNoErrors();
        $kept = Attachment::query()->where('source_module', 'beauty')->where('source_entity', 'line_after')->where('source_entity_id', $mine->id)->firstOrFail();
        Storage::disk('local')->assertExists($kept->stored_path);
        $this->get(route('beauty.visit.photo.show', $kept->public_id))->assertOk()->assertHeader('Cache-Control');

        $this->actingAs($this->owner);
        $this->get(route('beauty.customer.show', $this->guest->public_id))->assertOk()
            ->assertSee('Sensitive skin, used the mild mask')->assertSee(route('beauty.visit.photo.show', $kept->public_id), false);
    }

    public function test_my_day_shows_the_next_guest_with_a_locked_allergy_and_runs_start_and_finish(): void
    {
        $past = $this->booking(BookingFlow::COMPLETED, $this->tania, CarbonImmutable::now('Asia/Dhaka')->subDays(20)->setTime(11, 0));
        $past->forceFill(['after_note' => 'Patch test fine, 20 min mask'])->save();
        CustomerProfile::query()->forceCreate(['company_id' => $this->companyId, 'customer_id' => $this->guest->id, 'allergies' => 'Latex']);
        $now = $this->booking(BookingFlow::ARRIVED, $this->tania, CarbonImmutable::now('Asia/Dhaka')->startOfHour());

        $this->actingAs($this->stylist);
        $page = $this->get(route('beauty.my_day'))->assertOk();
        $page->assertSee('data-my-next', false)->assertSee('Patch test fine, 20 min mask')->assertSee('data-my-allergy', false);
        $page->assertDontSee('Latex')->assertDontSee('data-my-allergy-text', false);

        $this->post(route('beauty.my_day.start', $now->appointment_id))->assertSessionHasNoErrors();
        $this->assertSame(BookingFlow::IN_SERVICE, Appointment::query()->find($now->appointment_id)->state);
        $this->post(route('beauty.my_day.finish', $now->appointment_id))->assertSessionHasNoErrors();
        $this->assertSame(BookingFlow::COMPLETED, Appointment::query()->find($now->appointment_id)->state);

        $this->actingAs($this->owner);
        $this->get(route('beauty.my_day'))->assertOk()->assertSee('data-not-a-professional', false);
        $this->get(route('beauty.today'))->assertOk()->assertSee(route('beauty.checkout.booking', Appointment::query()->findOrFail($now->appointment_id)->public_id), false);
    }

    /**
     * 🟠 Tab3-এর review (১৯ ডিসেম্বর): বুকিংয়ে শাখার scope নেই — বিল, নোট আর ছবির পথে শাখার দেয়াল; সংখ্যার id নয়, public_id;
     * সম্মতি তুলে নিলে পুরনো ছবিও আর খোলে না, অতিথির পাতাতেও নয়।
     */
    public function test_another_branchs_booking_and_photos_are_404_and_a_withdrawn_consent_hides_old_photos(): void
    {
        $other = (int) \App\Models\Branch::query()->withoutGlobalScopes()->where('company_id', $this->companyId)->whereKeyNot($this->branchId)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $other, 'ডেমোতে দ্বিতীয় শাখা');
        $theirs = $this->booking(BookingFlow::IN_SERVICE, $this->tania, CarbonImmutable::now('Asia/Dhaka')->startOfHour());
        Appointment::query()->whereKey($theirs->appointment_id)->update(['branch_id' => $other]);
        $mine = $this->booking(BookingFlow::IN_SERVICE, $this->tania, CarbonImmutable::now('Asia/Dhaka')->startOfHour());

        \App\Models\UserDataScope::query()->create(['company_id' => $this->companyId, 'user_id' => $this->stylist->id,
            'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $this->branchId]);
        Permission::findOrCreate('beauty.checkout', 'web');
        $this->stylist->givePermissionTo('beauty.checkout');
        app(\App\Core\Services\DataScope::class)->forget();

        // ⓘ মালিক (সব শাখা) অন্য শাখার লাইনে ছবি রাখেন — সম্মতিসহ
        app(CustomerProfiles::class)->consent((int) $this->guest->id, 'photo', true, 'reception', $this->branchId, (int) $this->owner->id);
        $this->post(route('beauty.visit.photo', $theirs->public_id), ['side' => 'before', 'photo' => UploadedFile::fake()->image('b.jpg', 300, 300)])->assertSessionHasNoErrors();
        $kept = Attachment::query()->where('source_module', 'beauty')->where('source_entity_id', $theirs->id)->firstOrFail();
        $this->get(route('beauty.visit.photo.show', $kept->public_id))->assertOk();
        $this->get('/beauty/visit/photo/'.$kept->id)->assertNotFound(); // সংখ্যার id আর খোলে না

        $this->actingAs($this->stylist->fresh());
        $theirBooking = Appointment::query()->findOrFail($theirs->appointment_id);
        $this->get(route('beauty.checkout.booking', $theirBooking->public_id))->assertNotFound();
        $this->post(route('beauty.checkout.booking.store', $theirBooking->public_id), ['warehouse_id' => 1])->assertNotFound();
        $this->get('/beauty/checkout/booking/'.$theirBooking->id)->assertNotFound();
        $this->post(route('beauty.visit.note', $theirs->public_id), ['note' => 'x'])->assertNotFound();
        $this->get(route('beauty.visit.photo.show', $kept->public_id))->assertNotFound();
        $this->get(route('beauty.checkout.booking', Appointment::query()->findOrFail($mine->appointment_id)->public_id))->assertOk();

        // ⓘ সম্মতি তুলে নেওয়া — মালিকও আর দেখেন না, পাতাতেও নেই
        $this->actingAs($this->owner);
        app(CustomerProfiles::class)->consent((int) $this->guest->id, 'photo', false, 'reception', $this->branchId, (int) $this->owner->id);
        $this->get(route('beauty.visit.photo.show', $kept->public_id))->assertNotFound();
        $this->get(route('beauty.customer.show', $this->guest->public_id))->assertOk()->assertDontSee(route('beauty.visit.photo.show', $kept->public_id), false);
    }

    public function test_the_stylist_cannot_finish_a_booking_shared_with_another_stylist(): void
    {
        $line = $this->booking(BookingFlow::IN_SERVICE, $this->tania, CarbonImmutable::now('Asia/Dhaka')->startOfHour());
        AppointmentLine::query()->forceCreate(['company_id' => $this->companyId, 'appointment_id' => $line->appointment_id, 'service_id' => $this->service->id,
            'professional_id' => $this->rumana->id, 'starts_at' => $line->starts_at, 'ends_at' => $line->ends_at, 'price' => '2500']);

        $this->actingAs($this->stylist);
        $this->get(route('beauty.my_day'))->assertOk()->assertDontSee('data-my-finish', false);
        $this->post(route('beauty.my_day.finish', $line->appointment_id))->assertForbidden();
    }
}
