<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\ImportRunner;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Imports\BookingImporter;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ পুরনো খাতার আগাম বুকিং (পরিকল্পনা §৭-১৮; ২০ ডিসেম্বর ২০২৬) — ডেস্কের একই বুকিং-ইঞ্জিন দিয়ে:
 *
 * - শাখার ঘড়িতে সময়, খাতায় UTC; কর্মী নাম ধরে; পুরনো নম্বর বুকিংয়ের চাবিতে — একই ফাইল আবার দিলে কিছু বাড়ে না।
 * - অতীতের দিন, অজানা সেবা, অজানা ফোন: কিছু লেখার আগেই থামে।
 * - সময় খালি না থাকলে (কর্মী আগেই বাঁধা) কেবল সেই সারি থামে, কারণসহ — বাকিরা বসে।
 */
final class AnOldSalonsFutureBookingsComeInThroughTheBookingEngineTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        foreach (['beauty.appointment.create', 'beauty.view'] as $key) {
            Permission::findOrCreate($key, 'web');
            $owner->givePermissionTo($key);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($owner->fresh());

        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $branch->id, 'opens' => json_encode($week), 'timezone' => 'Asia/Dhaka']);
        Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000']);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $branch->id]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(3)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '16:00']);
        Customer::query()->orderBy('id')->firstOrFail()->forceFill(['phone' => '01799900021'])->save();
    }

    private function csv(string $body): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'abos-bw-bookings').'.csv';
        file_put_contents($path, $body);

        return new UploadedFile($path, 'bookings.csv', 'text/csv', null, true);
    }

    public function test_future_bookings_come_in_once_on_the_branch_clock(): void
    {
        $runner = app(ImportRunner::class);
        $this->assertSame(BookingImporter::class, $runner->available()['beauty_bookings'] ?? null);
        $day = $this->day->format('d/m/Y');
        $past = CarbonImmutable::now('Asia/Dhaka')->subDays(2)->format('Y-m-d');
        $file = "ref,phone,services,date,time,professional,branch_code,note\n"
            ."OLD-1,01799900021,CUT,{$day},11:00,Nadia,,Bride's sister\n"
            ."OLD-2,01799900021,CUT,{$past},11:00,,,\n"
            ."OLD-3,01799900021,NOPE,{$day},12:00,,,\n"
            ."OLD-4,01700000000,CUT,{$day},13:00,,,\n";

        $checked = $runner->check('beauty_bookings', $this->csv($file));
        $this->assertSame(1, $checked['ok']);
        $this->assertSame(3, $checked['bad'], 'a past day, an unknown service and an unknown phone stop before anything is written');

        $done = $runner->run('beauty_bookings', $this->csv($file));
        $this->assertSame(1, $done['imported']);
        $booking = Appointment::query()->where('idempotency_key', 'import:OLD-1')->sole();
        $this->assertSame($this->day->setTime(11, 0)->utc()->format('Y-m-d H:i:s'), (string) $booking->getRawOriginal('starts_at'), '11:00 in Dhaka, kept in UTC');
        $this->assertSame('Nadia', Professional::query()->whereKey(AppointmentLine::query()->where('appointment_id', $booking->id)->value('professional_id'))->value('display_name'));
        $this->assertStringContainsString('OLD-1', (string) $booking->notes);

        $again = $runner->run('beauty_bookings', $this->csv($file));
        $this->assertSame(0, $again['imported'], 'the same file twice makes no second booking');
        $this->assertSame(1, Appointment::query()->where('idempotency_key', 'like', 'import:%')->count());
    }

    public function test_a_taken_time_stops_only_its_own_row(): void
    {
        $day = $this->day->format('Y-m-d');
        $file = "ref,phone,services,date,time,professional,branch_code,note\n"
            ."OLD-10,01799900021,CUT,{$day},11:00,Nadia,,\n"
            ."OLD-11,01799900021,CUT,{$day},11:15,Nadia,,\n"
            ."OLD-12,01799900021,CUT,{$day},14:00,Nadia,,\n";

        $done = app(ImportRunner::class)->run('beauty_bookings', $this->csv($file));
        $this->assertSame(2, $done['imported'], 'the 11:15 overlaps Nadia\'s 11:00; the other two come in');
        $this->assertCount(1, $done['failed']);
        $this->assertSame(__('beauty::import.err.slot'), $done['failed'][0]['error']);
    }
}
