<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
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
use Tests\TestCase;

/**
 * Beauty plan row 34: the times page shows the branch's own cancel window (the number the customer portal enforces) and,
 * when a web deposit is asked, its percent; a hold without the tick is refused and books nothing; with the tick the
 * booking keeps the moment it was accepted.
 */
final class ACustomerAcceptsTheBranchTermsBeforeAWebBookingIsHeldTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private BranchProfile $profile;

    private Service $cut;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        $this->profile = BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30, 'cancel_window_min' => 1440]);

        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '13:00']);
    }

    public function test_the_page_shows_the_branch_window_and_the_deposit_when_one_is_asked(): void
    {
        $html = $this->times();
        $this->assertStringContainsString('data-policy', $html);
        $this->assertStringContainsString(e(trans_choice('beauty::booking.policy.window_hours', 24, ['n' => 24])), $html, 'the branch window, 1440 min = 24 h');
        $this->assertStringContainsString('name="policy"', $html);
        $this->assertStringNotContainsString(e(__('beauty::booking.policy.deposit', ['p' => '20'])), $html, 'no deposit asked, none shown');

        $this->profile->forceFill(['cancel_window_min' => 90])->save();
        app(SettingsService::class)->set('beauty.web_deposit_percent', '20');
        // a deposit is asked only with a gateway (PayLinks::asksDeposit) - the gateway is faked, its drivers have their own tests
        $this->app->instance(OnlinePaymentGateways::class, new class implements OnlinePaymentGateways
        {
            public function choices(): array
            {
                return [['id' => 7, 'gateway' => 'sslcommerz']];
            }

            public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
            {
                return ['redirect' => 'https://gateway.test/pay', 'session_ref' => 'S'];
            }

            public function verify(int $gatewayId, array $attempt, array $input): array
            {
                return ['ok' => false, 'gateway_ref' => null, 'amount' => null, 'currency' => '', 'reason' => 'not_valid', 'raw' => []];
            }

            public function moneyAccount(int $gatewayId): ?array
            {
                return null;
            }
        });
        $html = $this->times();
        $this->assertStringContainsString(e(__('beauty::booking.policy.window_minutes', ['n' => 90])), $html);
        $this->assertStringContainsString(e(__('beauty::booking.policy.deposit', ['p' => '20'])), $html);

        // row 20 - "new guests only": the terms say a guest served here before pays none
        app(SettingsService::class)->set('beauty.web_deposit_new_only', true);
        $this->assertStringContainsString(e(__('beauty::booking.policy.deposit_new', ['p' => '20'])), $this->times());
    }

    public function test_a_hold_without_the_tick_is_refused_and_with_it_the_moment_is_kept(): void
    {
        $starts = $this->firstStart($this->times());

        $this->hold($starts, [])->assertSessionHasErrors('policy');
        $this->assertSame(0, Appointment::query()->count(), 'nothing is held without the tick');

        $this->travelTo(CarbonImmutable::now()->startOfMinute());
        $this->hold($starts, ['policy' => '1'])->assertRedirect();
        $booking = Appointment::query()->sole();
        $this->assertNotNull($booking->policy_accepted_at);
        $this->assertSame(now()->toDateTimeString(), CarbonImmutable::parse($booking->policy_accepted_at)->toDateTimeString());
    }

    private function times(): string
    {
        return (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id,
            's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))->assertOk()->getContent();
    }

    private function firstStart(string $html): string
    {
        $this->assertSame(1, preg_match('/name="starts" value="([^"]+)"/', $html, $m), 'no free time offered');

        return html_entity_decode($m[1]);
    }

    /** @param array<string, string> $extra */
    private function hold(string $starts, array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => $starts, 'name' => 'Sadia', 'phone' => '01719800011', ...$extra,
        ]);
    }
}
