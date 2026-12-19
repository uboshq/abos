<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Journey\SpaJourney;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\AppointmentLineStaff;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\ResourceType;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\SlotHold;
use App\Modules\Beauty\Support\BranchClock;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ স্পা-দিনের যাত্রাপথ (পরিকল্পনা §13-94): এক বুকিংয়ের লাইনগুলো সময় ধরে — কোন রুমে (লাইনের রিসোর্স-ধরা), কে করবেন
 *   (কর্মী আর সহকারী), শেষ/চলছে/বাকি; ডেস্কের "এখন কোথায়" চলতি আর পরের ধাপ দেখায়; কেবল পড়া — বুকিংয়ে কিছু বদলায় না।
 */
final class ASpaDayWalksTheGuestFromRoomToRoomTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->branch = (int) CompanyContext::branchId();
    }

    /** @return array{0: Appointment, 1: CarbonImmutable} তিন ধাপের স্পা-দিন, শাখার আজ দুপুর ১২টা ঘিরে */
    private function spaDay(): array
    {
        $noon = CarbonImmutable::parse(BranchClock::today($this->branch)->toDateString().' 12:00', BranchClock::zone($this->branch))->utc();
        $rooms = ResourceType::query()->create(['name' => 'Spa room', 'kind' => 'room']);
        $massageRoom = Resource::query()->create(['branch_id' => $this->branch, 'type_id' => $rooms->id, 'name' => 'Lotus room']);
        $steamRoom = Resource::query()->create(['branch_id' => $this->branch, 'type_id' => $rooms->id, 'name' => 'Steam 1']);
        $rina = Professional::query()->create(['display_name' => 'Rina', 'engagement' => 'staff', 'home_branch_id' => $this->branch]);
        $mitu = Professional::query()->create(['display_name' => 'Mitu', 'engagement' => 'staff', 'home_branch_id' => $this->branch]);

        $a = Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $noon->subMinutes(90)->format('Y-m-d H:i:s'), 'ends_at' => $noon->addMinutes(90)->format('Y-m-d H:i:s')]);
        $plan = [['Massage', -90, -30, $massageRoom, $rina], ['Steam', -30, 30, $steamRoom, null], ['Facial', 30, 90, $massageRoom, $mitu]];
        foreach ($plan as [$name, $from, $to, $room, $pro]) {
            $service = Service::query()->create(['code' => 'SPA-'.strtoupper($name), 'name_en' => $name, 'duration_min' => $to - $from, 'price' => '1000']);
            $line = AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $a->id, 'service_id' => $service->id,
                'professional_id' => $pro?->id, 'starts_at' => $noon->addMinutes($from)->format('Y-m-d H:i:s'), 'ends_at' => $noon->addMinutes($to)->format('Y-m-d H:i:s'), 'price' => '1000']);
            for ($m = $from; $m < $to; $m += 15) {
                SlotHold::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'holder' => 'resource', 'holder_id' => $room->id,
                    'slot_minute' => $noon->addMinutes($m)->format('Y-m-d H:i:s'), 'appointment_line_id' => $line->id]);
            }
            if ($name === 'Facial') {
                AppointmentLineStaff::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_line_id' => $line->id,
                    'professional_id' => $rina->id, 'role' => 'assist', 'share_percent' => '30']);
            }
        }

        return [$a, $noon];
    }

    public function test_the_steps_follow_the_lines_with_room_people_and_where_the_guest_is(): void
    {
        [$a, $noon] = $this->spaDay();
        $steps = app(SpaJourney::class)->steps($a, $noon);

        $this->assertSame(['Massage', 'Steam', 'Facial'], array_column($steps, 'service'));
        $this->assertSame([['Lotus room'], ['Steam 1'], ['Lotus room']], array_column($steps, 'rooms'));
        $this->assertSame([['Rina'], [], ['Mitu', 'Rina']], array_column($steps, 'people'));
        $this->assertSame(['done', 'now', 'next'], array_column($steps, 'state'));
        $this->assertSame('11:30', $steps[1]['starts']->format('H:i'), '⛔ সময় শাখার ঘড়িতে নয়।');

        $desk = app(SpaJourney::class)->today($this->branch, $noon);
        $this->assertCount(1, $desk);
        $this->assertSame(['Steam', 'Facial'], [$desk[0]['current']['service'], $desk[0]['next']['service']]);

        $before = AppointmentLine::query()->where('appointment_id', $a->id)->get(['starts_at', 'ends_at', 'professional_id'])->toArray();
        $this->get(route('beauty.journey.show', ['appointment' => $a->public_id]))->assertOk()
            ->assertSee('data-journey="'.$a->public_id.'"', false)->assertSee('Lotus room')->assertSee('Steam 1')->assertSee('Mitu');
        $this->get(route('beauty.journey.desk'))->assertOk()->assertSee('data-journey-desk', false);
        $this->assertSame($before, AppointmentLine::query()->where('appointment_id', $a->id)->get(['starts_at', 'ends_at', 'professional_id'])->toArray(), '⛔ পাতা বুকিং বদলাল।');
        $this->assertSame(BookingFlow::IN_SERVICE, $a->fresh()->state);
    }

    public function test_a_finished_booking_shows_every_step_done_and_a_single_service_is_not_a_journey(): void
    {
        [$a, $noon] = $this->spaDay();
        $a->forceFill(['state' => BookingFlow::COMPLETED])->save();
        $this->assertSame(['done', 'done', 'done'], array_column(app(SpaJourney::class)->steps($a->fresh(), $noon), 'state'));

        $single = Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::CONFIRMED, 'starts_at' => $noon->format('Y-m-d H:i:s'), 'ends_at' => $noon->addHour()->format('Y-m-d H:i:s')]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $single->id,
            'service_id' => Service::query()->value('id'), 'starts_at' => $noon->format('Y-m-d H:i:s'), 'ends_at' => $noon->addHour()->format('Y-m-d H:i:s'), 'price' => '0']);
        $ids = array_map(fn ($j) => $j['appointment']->id, app(SpaJourney::class)->today($this->branch, $noon));
        $this->assertNotContains($single->id, $ids);
    }
}
