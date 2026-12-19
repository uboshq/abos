<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Skill;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ বিউটি — ওয়াক-ইনের পালা (পরিকল্পনা §13 সারি 25, §11-এর শর্ত; CO 19 ডিসেম্বর 2026), আসল ডাটাবেসে।
 *
 * দাবি:
 * - তালিকা থেকে সেবা বাছলে পালা কেবল সেই সেবার দক্ষ কর্মীকে দেয় (বুকিংয়ের একই দক্ষতা-নিয়ম)।
 * - ডেস্ক না-পারা কর্মী বাছলে "না" — ভুলটা সেই টোকেনের সারিতেই, টোকেন অপেক্ষায় থাকে।
 * - এক গড় সেবার মধ্যে যাঁর বুকিং, পালা তাঁকে ছাড়িয়ে যায়; গ্রাহকের চাওয়া কাজ পালায় গোনা হয় না।
 * - পর্দায় পালার বোর্ড।
 */
final class AWalkInGoesOnlyToAStylistWhoCanDoItTest extends TestCase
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
        $this->branchId = (int) $company->defaultBranch()?->id;
        CompanyContext::set($this->companyId, $this->branchId);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        // ⓘ ঢাকার দুপুর 12টা = 06:00 UTC; শাখা 10টা থেকে 8টা
        $this->travelTo(CarbonImmutable::parse('2028-03-06 06:00:00', 'UTC'));
        DB::table('bw_branch_profiles')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->branchId, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT',
            'opens' => json_encode(array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['10:00', '20:00']])),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<int, int> $skills */
    private function pro(string $name, array $skills = []): Professional
    {
        $pro = Professional::query()->create(['display_name' => $name, 'home_branch_id' => $this->branchId]);
        foreach ($skills as $skillId => $level) {
            DB::table('bw_professional_skills')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'skill_id' => $skillId,
                'level' => $level, 'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'branch_id' => $this->branchId,
            'date' => '2028-03-06', 'start' => '10:00', 'end' => '20:00', 'breaks' => json_encode([]),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        return $pro;
    }

    private function laserService(): array
    {
        $laser = Skill::query()->create(['name' => 'Laser']);
        $service = Service::query()->create(['code' => 'LASER', 'name_en' => 'Laser', 'duration_min' => 30, 'price' => '1000']);
        DB::table('bw_service_skills')->insert(['company_id' => $this->companyId, 'service_id' => $service->id, 'skill_id' => $laser->id,
            'min_level' => 2, 'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        return [$laser, $service];
    }

    public function test_a_picked_service_goes_only_to_someone_skilled_and_the_desk_cannot_seat_the_unskilled(): void
    {
        [$laser, $service] = $this->laserService();
        $junior = $this->pro('Junior');
        $doctor = $this->pro('Dr Sabrina', [$laser->id => 3]);

        $this->post(route('beauty.queue.store'), ['name' => 'Rubina', 'service_ids' => [$service->id]])->assertSessionHasNoErrors();
        $t = QueueTicket::query()->latest('id')->firstOrFail();
        $this->assertSame([(int) $service->id], array_map('intval', $t->service_ids));
        $this->assertFalse($t->requested);
        $this->assertSame('Laser', $t->servicesText(), 'নাম টোকেনেও — টিভি আর পর্দা আগের মতো');

        $this->post(route('beauty.queue.serve', $t->public_id), ['professional_id' => $junior->id])->assertSessionHasErrors('seat_'.$t->id);
        $this->assertSame(QueueTicket::WAITING, $t->fresh()->state);

        $this->post(route('beauty.queue.serve', $t->public_id))->assertSessionHasNoErrors();
        $this->assertSame((int) $doctor->id, (int) $t->fresh()->professional_id, 'পালায় Junior আগে (id ছোট), কিন্তু লেজার পারেন না');
    }

    public function test_a_booking_soon_passes_the_turn_on_and_a_requested_job_is_not_a_turn(): void
    {
        $first = $this->pro('Rumana');
        $second = $this->pro('Tania');
        $cut = Service::query()->create(['code' => 'CUT', 'name_en' => 'Cut', 'duration_min' => 30, 'price' => '500']);

        // ⓘ Rumana-র বুকিং 06:10 UTC-তে — গড় সেবা (20 মি.) এর ভেতরে, তাই ওয়াক-ইন Tania পান
        app(BookingEngine::class)->book(new BookingRequest($this->companyId, $this->branchId, null, 'desk',
            CarbonImmutable::parse('2028-03-06 06:10:00', 'UTC'), [['service_id' => $cut->id, 'professional_id' => $first->id]]), 'turn-soon');
        $desk = app(QueueEngine::class);
        $this->assertSame((int) $second->id, $desk->nextProfessional($this->branchId));
        $this->get(route('beauty.queue.index'))->assertOk()->assertSee('data-queue-turns', false)
            ->assertSee(__('beauty::foh.queue.turn_booked'));

        // ⓘ গ্রাহক Tania-কে চাইলেন — কাজ হয়, কিন্তু পালায় গোনা হয় না
        $this->post(route('beauty.queue.store'), ['name' => 'Asked', 'professional_id' => $second->id])->assertSessionHasNoErrors();
        $asked = QueueTicket::query()->latest('id')->firstOrFail();
        $this->assertTrue($asked->requested);
        $this->post(route('beauty.queue.serve', $asked->public_id))->assertSessionHasNoErrors();
        $this->post(route('beauty.queue.finish', $asked->public_id))->assertSessionHasNoErrors();

        $board = collect($desk->turns($this->branchId))->keyBy('professional_id');
        $this->assertSame([0, 1], [$board[$second->id]['turns'], $board[$second->id]['requests']]);
        $this->assertTrue($board[$first->id]['booked_soon']);
    }
}
