<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Jobs\SendCompanyWebhook;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * Beauty digital D7: the salon's own software books through API v1 with the company key (scope 'beauty'). No key = 401,
 * a key without the scope = 403, Beauty off = 404. Times come from the engine (a time not offered = 422); a booking needs an
 * Idempotency-Key (428 without), a repeat gives the same booking, the same key with another body = 409. A clinical service
 * comes in only as a request. Each step goes out as the company's signed webhook (the one Core sender).
 */
final class ASalonsOwnSoftwareBooksThroughTheApiAndHearsSignedWebhooksTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Service $cut;

    private Service $peel;

    private CarbonImmutable $day;

    private string $plain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['abos.platform.enabled' => true]);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $this->company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
        $this->cut = Service::query()->forceCreate(['company_id' => $this->company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $this->peel = Service::query()->forceCreate(['company_id' => $this->company->id, 'code' => 'PEEL', 'name_en' => 'Chemical peel', 'duration_min' => 30, 'price' => '3000',
            'online_bookable' => true, 'clinical' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $this->company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $this->company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '16:00']);

        [, $this->plain] = CompanyApiKey::issue((int) $this->company->id, 'Salon app', ['beauty'], null);
        CompanyContext::clear();
    }

    public function test_the_key_its_scope_and_beauty_on_are_the_doors(): void
    {
        $this->getJson('/api/v1/beauty/branches')->assertStatus(401);
        [, $readOnly] = CompanyApiKey::issue((int) $this->company->id, 'Reader', ['read'], null);
        $this->getJson('/api/v1/beauty/branches', $this->as($readOnly))->assertStatus(403);

        $this->getJson('/api/v1/beauty/branches', $this->as($this->plain))->assertOk()
            ->assertJsonPath('data.0.id', $this->branch->public_id)->assertJsonPath('data.0.brand', 'glow');
        $this->getJson('/api/v1/beauty/services?branch='.$this->branch->public_id, $this->as($this->plain))->assertOk()
            ->assertJsonFragment(['id' => $this->cut->public_id, 'price' => '1000.00', 'request_only' => false])
            ->assertJsonFragment(['id' => $this->peel->public_id, 'request_only' => true]);
        $this->getJson('/api/v1/beauty/services?branch=00000000-0000-4000-8000-000000000000', $this->as($this->plain))->assertNotFound();

        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', false);
        CompanyContext::clear();
        $this->getJson('/api/v1/beauty/branches', $this->as($this->plain))->assertNotFound();
    }

    public function test_a_booking_is_made_once_by_its_key_and_its_steps_go_out_as_signed_webhooks(): void
    {
        Bus::fake([SendCompanyWebhook::class]);
        CompanyWebhook::query()->create(['company_id' => $this->company->id, 'url' => 'https://hooks.example.com/salon', 'secret' => 'shh',
            'events' => ['beauty.booking.created', 'beauty.booking.confirmed', 'beauty.booking.cancelled'], 'is_active' => true]);
        foreach (['beauty.booking.created', 'beauty.booking.cancelled', 'beauty.web_order.paid'] as $event) {
            $this->assertContains($event, CompanyWebhook::EVENTS);
        }

        $starts = $this->getJson('/api/v1/beauty/availability?'.http_build_query(['branch' => $this->branch->public_id, 'services' => [$this->cut->public_id],
            'day' => $this->day->toDateString()]), $this->as($this->plain))->assertOk()->json('data');
        $this->assertNotEmpty($starts);

        $body = ['branch' => $this->branch->public_id, 'services' => [$this->cut->public_id], 'starts_at' => $starts[0], 'name' => 'Rumana', 'phone' => '01719800061'];
        $this->postJson('/api/v1/beauty/bookings', $body, $this->as($this->plain))->assertStatus(428);

        $first = $this->postJson('/api/v1/beauty/bookings', $body, $this->as($this->plain, 'salon-app-0001'))->assertCreated()
            ->assertJsonPath('data.state', 'confirmed')->assertJsonPath('data.channel', 'api')->json('data');
        $again = $this->postJson('/api/v1/beauty/bookings', $body, $this->as($this->plain, 'salon-app-0001'))->assertCreated()
            ->assertHeader('Idempotent-Replay', 'true')->json('data');
        $this->assertSame($first['id'], $again['id']);
        $this->assertSame(1, Appointment::query()->withoutGlobalScopes()->where('channel', 'api')->count(), 'booked once');
        $this->postJson('/api/v1/beauty/bookings', [...$body, 'name' => 'Other'], $this->as($this->plain, 'salon-app-0001'))->assertStatus(409);

        // the same time again (another key) is taken
        $this->postJson('/api/v1/beauty/bookings', [...$body, 'phone' => '01719800062'], $this->as($this->plain, 'salon-app-0002'))->assertStatus(422);

        $this->getJson('/api/v1/beauty/bookings/'.$first['id'], $this->as($this->plain))->assertOk()->assertJsonPath('data.services.0', $this->cut->public_id);
        $this->postJson('/api/v1/beauty/bookings/'.$first['id'].'/cancel', ['reason' => 'client asked'], $this->as($this->plain, 'salon-app-0003'))
            ->assertOk()->assertJsonPath('data.state', 'cancelled');

        Bus::assertDispatched(SendCompanyWebhook::class, fn (SendCompanyWebhook $job) => $job->event === 'beauty.booking.created' && $job->data['id'] === $first['id']);
        Bus::assertDispatched(SendCompanyWebhook::class, fn (SendCompanyWebhook $job) => $job->event === 'beauty.booking.cancelled' && $job->data['state'] === 'cancelled');
        Bus::assertNotDispatched(SendCompanyWebhook::class, fn (SendCompanyWebhook $job) => array_key_exists('phone', $job->data));
    }

    public function test_a_clinical_service_comes_in_only_as_a_request_and_another_companys_booking_is_not_found(): void
    {
        $starts = $this->getJson('/api/v1/beauty/availability?'.http_build_query(['branch' => $this->branch->public_id, 'services' => [$this->peel->public_id],
            'day' => $this->day->toDateString()]), $this->as($this->plain))->assertOk()->json('data');
        $this->postJson('/api/v1/beauty/bookings', ['branch' => $this->branch->public_id, 'services' => [$this->peel->public_id], 'starts_at' => $starts[0],
            'name' => 'Rumana', 'phone' => '01719800063'], $this->as($this->plain, 'salon-app-0101'))->assertCreated()->assertJsonPath('data.state', 'requested');

        // a time the engine does not offer
        $this->postJson('/api/v1/beauty/bookings', ['branch' => $this->branch->public_id, 'services' => [$this->cut->public_id],
            'starts_at' => $this->day->setTime(3, 7)->toIso8601String(), 'name' => 'Rumana', 'phone' => '01719800063'], $this->as($this->plain, 'salon-app-0102'))
            ->assertStatus(422)->assertJsonValidationErrors('starts_at');

        // another company's key does not see this booking
        $other = Company::query()->where('id', '!=', $this->company->id)->where('is_active', true)->firstOrFail();
        [, $theirs] = CompanyApiKey::issue((int) $other->id, 'Theirs', ['beauty'], null);
        $id = (string) Appointment::query()->withoutGlobalScopes()->where('channel', 'api')->value('public_id');
        CompanyContext::set((int) $other->id);
        app(SettingsService::class)->set('beauty.enabled', true);
        CompanyContext::clear();
        $this->getJson('/api/v1/beauty/bookings/'.$id, $this->as($theirs))->assertNotFound();
    }

    /** @return array<string, string> */
    private function as(string $token, ?string $idempotencyKey = null): array
    {
        return ['Authorization' => 'Bearer '.$token] + ($idempotencyKey !== null ? ['Idempotency-Key' => $idempotencyKey] : []);
    }
}
