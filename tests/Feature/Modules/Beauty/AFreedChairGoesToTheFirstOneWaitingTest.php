<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Waitlist\WaitlistEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\WaitlistEntry;
use App\Modules\Beauty\Models\WaitlistOffer;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ বিউটি B2 — অপেক্ষার তালিকা (abos-64): বাতিল বা না-আসা বুকিংয়ের ঘর প্রথম মিলে-যাওয়া জনের কাছে SMS-এ যায়।
 *
 * দাবি:
 * - বাতিল হলে ([[BookingFlow::move()]] → SlotFreed) প্রথম মিলে-যাওয়া জন (পুরোনোটা আগে) একটা SMS পান, source "beauty_waitlist"; অবস্থা "notified"।
 * - অন্য কর্মী চাওয়া জন বা পরিসরের বাইরের জন মেলেন না।
 * - একই ঘরের খবর একজনকে একবারই: আবার ডাকলে পরের জন পান, প্রথমজন আর নয়।
 * - ডেস্কের "বুক করুন" BookingEngine দিয়ে বুকিং বানায়, সারি "booked" হয়ে বুকিংয়ের id ধরে।
 * - ডেস্ক থেকে যোগ: ফোন থেকে গ্রাহক, শাখার সময় → UTC; উল্টো পরিসর ফেরত।
 */
final class AFreedChairGoesToTheFirstOneWaitingTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        DB::table('bw_branch_profiles')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->branchId, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT',
            'opens' => json_encode(array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['10:00', '20:00']])),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pro(string $name): Professional
    {
        $pro = Professional::query()->create(['display_name' => $name, 'home_branch_id' => $this->branchId]);
        DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'branch_id' => $this->branchId,
            'date' => '2028-03-06', 'start' => '10:00', 'end' => '20:00', 'breaks' => json_encode([]),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        return $pro;
    }

    /** @return list<int> গ্রাহকের id, ফোনসহ */
    private function customers(int $n): array
    {
        return Customer::query()->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->limit($n)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_the_freed_chair_goes_once_to_the_first_matching_person(): void
    {
        $rumana = $this->pro('Rumana');
        $tania = $this->pro('Tania');
        $cut = Service::query()->create(['code' => 'CUT', 'name_en' => 'Cut', 'duration_min' => 30, 'price' => '1000']);
        [$c1, $c2, $c3] = array_pad($this->customers(3), 3, null);
        $this->assertNotNull($c3, 'ডেমোতে ফোনসহ তিনজন গ্রাহক');

        $booking = app(BookingEngine::class)->book(new BookingRequest($this->companyId, $this->branchId, null, 'desk',
            CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'), [['service_id' => $cut->id, 'professional_id' => $rumana->id]]), 'w-1');

        $engine = app(WaitlistEngine::class);
        $from = CarbonImmutable::parse('2028-03-06 04:00:00', 'UTC');
        $to = CarbonImmutable::parse('2028-03-06 08:00:00', 'UTC');
        $wantsTania = $engine->add($this->branchId, $c1, $cut->id, $tania->id, $from, $to, null);
        $first = $engine->add($this->branchId, $c2, $cut->id, null, $from, $to, null);
        $tooLate = $engine->add($this->branchId, $c3, $cut->id, null, CarbonImmutable::parse('2028-03-06 06:00:00', 'UTC'), $to, null);
        $second = $engine->add($this->branchId, $c3, $cut->id, $rumana->id, $from, $to, null);

        // ⛔ ডিফল্টে স্বয়ংক্রিয় SMS বন্ধ (মালিকের নিয়ম) — দোকান চালু করলে তবেই
        $this->assertFalse(app(\App\Modules\Beauty\Waitlist\BeautyWaitlistStore::class)->announce(
            ['id' => $first, 'customer_id' => $c2, 'service_id' => $cut->id], ['branch_id' => $this->branchId, 'from' => $from, 'booking_id' => $booking]));
        $this->assertSame(0, SmsOutbox::query()->where('source', 'beauty_waitlist')->count());
        app(\App\Core\Services\SettingsService::class)->set('beauty.waitlist_sms', true);

        app(BookingFlow::class)->move($booking, BookingFlow::CANCELLED, null, 'client called');

        $this->assertSame(WaitlistEngine::NOTIFIED, WaitlistEntry::query()->find($first)->state, 'যেকোনো কর্মী চাওয়া প্রথম জন');
        $this->assertSame(WaitlistEngine::WAITING, WaitlistEntry::query()->find($wantsTania)->state, 'অন্য কর্মী চাইলে মেলে না');
        $this->assertSame(WaitlistEngine::WAITING, WaitlistEntry::query()->find($tooLate)->state, 'পরিসরের বাইরে');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'beauty_waitlist')->count());
        $this->assertSame($first, (int) SmsOutbox::query()->where('source', 'beauty_waitlist')->value('source_id'));

        $this->assertSame($second, $engine->slotFreed($booking), 'একই ঘর আবার — পরের জন');
        $this->assertNull($engine->slotFreed($booking), 'আর কেউ বাকি নেই; প্রথমজন দ্বিতীয়বার নয়');
        $this->assertSame(1, WaitlistOffer::query()->where('waitlist_id', $first)->count());
        $this->assertSame(2, SmsOutbox::query()->where('source', 'beauty_waitlist')->count());

        $entry = WaitlistEntry::query()->findOrFail($first);
        $this->get(route('beauty.waitlist.index'))->assertOk()->assertSee('data-waitlist-actions="'.$entry->public_id.'"', false);
        $this->post(route('beauty.waitlist.book', $entry->public_id), ['starts_at' => '2028-03-06 11:00', 'professional_id' => $rumana->id])->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame(WaitlistEngine::BOOKED, $entry->state);
        $this->assertNotNull(Appointment::query()->find($entry->appointment_id));
        $this->assertSame($c2, (int) Appointment::query()->find($entry->appointment_id)->customer_id);
    }

    public function test_the_desk_adds_by_phone_in_branch_time_and_refuses_a_backwards_range(): void
    {
        $cut = Service::query()->create(['code' => 'CUT', 'name_en' => 'Cut', 'duration_min' => 30, 'price' => '1000']);
        $form = ['phone' => '01711000999', 'name' => 'Nipa', 'service_id' => $cut->id, 'date' => '2028-03-06', 'from' => '10:00', 'to' => '14:00'];

        $this->post(route('beauty.waitlist.store'), [...$form, 'from' => '15:00'])->assertSessionHasErrors('wanted_to');
        $this->post(route('beauty.waitlist.store'), $form)->assertSessionHasNoErrors();

        $row = WaitlistEntry::query()->firstOrFail();
        $this->assertNotNull($row->customer_id);
        $this->assertSame('2028-03-06 04:00:00', (string) $row->getRawOriginal('wanted_from'), 'ঢাকা ১০টা = UTC ৪টা');
        $this->assertSame(WaitlistEngine::WAITING, $row->state);

        $this->post(route('beauty.waitlist.cancel', $row->public_id))->assertSessionHasNoErrors();
        $this->assertSame(WaitlistEngine::CANCELLED, $row->fresh()->state);
    }

    /** 🟠 CO (19 ডিসেম্বর): অন্য শাখার অপেক্ষার সারি — বুক বা বাদ 404, যেমন বিল আর টোকেনে ([[BranchWall]]) */
    public function test_another_branchs_waitlist_row_is_404_to_a_desk_kept_to_its_own_branch(): void
    {
        $other = (int) \App\Models\Branch::query()->withoutGlobalScopes()->where('company_id', $this->companyId)->whereKeyNot($this->branchId)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $other, 'ডেমোতে দ্বিতীয় শাখা');
        $cut = Service::query()->create(['code' => 'CUT', 'name_en' => 'Cut', 'duration_min' => 30, 'price' => '1000']);
        [$c1, $c2] = array_pad($this->customers(2), 2, null);
        $this->assertNotNull($c2);
        $engine = app(WaitlistEngine::class);
        $from = CarbonImmutable::parse('2028-03-06 04:00:00', 'UTC');
        $to = CarbonImmutable::parse('2028-03-06 08:00:00', 'UTC');
        $theirs = WaitlistEntry::query()->findOrFail($engine->add($this->branchId, $c1, $cut->id, null, $from, $to, null));
        WaitlistEntry::query()->whereKey($theirs->id)->update(['branch_id' => $other]);
        $mine = WaitlistEntry::query()->findOrFail($engine->add($this->branchId, $c2, $cut->id, null, $from, $to, null));

        // ⓘ ব্যবহারকারীর company_id নেই (company_user পিভট) — ডেস্কের মানুষ নিজে বানানো
        $desk = User::factory()->create(['current_company_id' => $this->companyId]);
        $desk->companies()->attach($this->companyId, ['is_active' => true]);
        $desk->syncRoles([]);
        foreach (['beauty.view', 'beauty.appointment.view', 'beauty.appointment.create'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $desk->syncPermissions(['beauty.view', 'beauty.appointment.view', 'beauty.appointment.create']);
        \App\Models\UserDataScope::query()->create(['company_id' => $this->companyId, 'user_id' => $desk->id,
            'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $this->branchId]);
        app(\App\Core\Services\DataScope::class)->forget();
        $this->actingAs($desk->fresh());

        $this->post(route('beauty.waitlist.book', $theirs->public_id), ['starts_at' => '2028-03-06 11:00'])->assertNotFound();
        $this->post(route('beauty.waitlist.cancel', $theirs->public_id))->assertNotFound();
        $this->assertSame(WaitlistEngine::WAITING, $theirs->fresh()->state, 'অন্য শাখার সারি যেমন ছিল');
        $this->assertNull($theirs->fresh()->appointment_id);

        $this->post(route('beauty.waitlist.cancel', $mine->public_id))->assertSessionHasNoErrors();
        $this->assertSame(WaitlistEngine::CANCELLED, $mine->fresh()->state, 'নিজের শাখার সারি — চলে');
    }
}
