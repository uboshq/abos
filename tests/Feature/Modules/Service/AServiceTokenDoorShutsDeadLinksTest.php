<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\TokenDoors\BookingLinkDoor;
use App\Modules\Service\TokenDoors\JobLinkDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের দুই টোকেন-দরজার প্রমাণ (CO-র কাজ "খ"; [[EveryRouteIsGuardedTest::test_every_token_door_kind_is_proved()]]).
 *
 * ⓘ যা ধরে: চালু লিংক খোলে; আকার ভুল, অচেনা চাবি, মুছে যাওয়া কার্ড, বন্ধ শাখা, অন্য কোম্পানির ঠিকানা — সব 404,
 *   আর দরজার পেছনের প্রতিটা পথে (দেখা আর লেখা দুইই)।
 */
final class AServiceTokenDoorShutsDeadLinksTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->code = strtolower((string) $this->company->code);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.booking.enabled', true);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_a_job_link_door_opens_only_for_a_live_card(): void
    {
        $this->assertNotSame('', app(JobLinkDoor::class)->reason());
        $job = $this->job();
        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertOk();

        $this->get('/repair/not-a-uuid')->assertNotFound();
        $unknown = '00000000-0000-4000-8000-000000000000';
        foreach ($this->jobPaths($unknown) as [$method, $url]) {
            $this->call($method, $url)->assertStatus(404);
        }

        $job->delete();
        foreach ($this->jobPaths((string) $job->public_id) as [$method, $url]) {
            $this->call($method, $url)->assertStatus(404);
        }
    }

    public function test_a_job_link_of_a_closed_branch_is_shut(): void
    {
        $job = $this->job();
        Branch::query()->withoutGlobalScopes()->whereKey($job->branch_id)->update(['is_active' => false]);

        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertStatus(404);
    }

    public function test_a_booking_link_door_opens_only_for_a_live_key(): void
    {
        $this->assertNotSame('', app(BookingLinkDoor::class)->reason());
        $booking = $this->booking();
        $this->get(route('service.book.mine', ['company' => $this->code, 'token' => $booking->manage_token]))->assertOk();

        foreach (['short', str_repeat('a', 39).'!', str_repeat('z', 40)] as $token) {
            $this->get('/repair/book/'.$this->code.'/my/'.$token)->assertNotFound();
            $this->post('/repair/book/'.$this->code.'/my/'.$token.'/change', ['preferred_on' => now()->addDays(3)->toDateString(), 'preferred_slot' => 'evening'])->assertStatus(404);
            $this->post('/repair/book/'.$this->code.'/my/'.$token.'/cancel')->assertStatus(404);
        }

        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $this->get(route('service.book.mine', ['company' => strtolower((string) $other->code), 'token' => $booking->manage_token]))->assertStatus(404);
        $this->assertSame(Booking::NEW, $booking->fresh()->state);
    }

    public function test_a_booking_link_of_a_closed_branch_is_shut(): void
    {
        $booking = $this->booking();
        $this->assertNotNull($booking->branch_id);
        Branch::query()->withoutGlobalScopes()->whereKey($booking->branch_id)->update(['is_active' => false]);

        $this->get(route('service.book.mine', ['company' => $this->code, 'token' => $booking->manage_token]))->assertStatus(404);
        $this->post(route('service.book.cancel', ['company' => $this->code, 'token' => $booking->manage_token]))->assertStatus(404);
        $this->assertSame(Booking::NEW, $booking->fresh()->state);
    }

    /** @return list<array{0: string, 1: string}> */
    private function jobPaths(string $code): array
    {
        return [['GET', '/repair/'.$code], ['POST', '/repair/'.$code.'/consent'], ['POST', '/repair/'.$code.'/rate'],
            ['POST', '/repair/'.$code.'/pickup'], ['GET', '/repair/'.$code.'/photo/1']];
    }

    private function job(): JobCard
    {
        return JobCard::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-D-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'customer_name' => 'Rahim', 'customer_phone' => '01711000190',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'stage_since' => now()]);
    }

    private function booking(): Booking
    {
        $this->post(route('service.book.store', ['company' => $this->code]), [
            'name' => 'Rahim', 'phone' => '01711000191', 'problem' => 'No charging', 'preferred_on' => now()->addDays(2)->toDateString(), 'preferred_slot' => 'morning',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Booking::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    }
}
