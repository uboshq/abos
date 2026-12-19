<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Beauty\Booking\ClassSeats;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\ClassSession;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty plan row 10 online (CO 19 Dec 2026): the branch page lists the coming classes with the seats left; a guest gives
 * name and phone, proves the code, and gets a seat - given only by ClassSeats::seat (its own lock and count), so a full class
 * refuses; with a web deposit the seat waits "requested" with a pay link, and when the link runs out unpaid the seat is free
 * again; "new guests only" lets a guest served before take the seat without a deposit.
 */
final class AGuestTakesAClassSeatOnlineWithThePhoneCodeTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{id: int, gateway: string}> */
    public static array $choices = [];

    private Branch $branch;

    private ClassSession $class;

    protected function setUp(): void
    {
        parent::setUp();
        self::$choices = [];
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['07:00', '21:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
        $yoga = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'YOGA', 'name_en' => 'Morning yoga', 'duration_min' => 60, 'price' => '500']);
        $teacher = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Rina', 'home_branch_id' => $this->branch->id]);
        $day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $teacher->id, 'branch_id' => $this->branch->id,
            'date' => $day->toDateString(), 'start' => '07:00', 'end' => '12:00']);
        $this->class = app(ClassSeats::class)->schedule((int) $company->id, (int) $this->branch->id, (int) $yoga->id, (int) $teacher->id,
            CarbonImmutable::parse($day->toDateString().' 08:00', 'Asia/Dhaka')->utc(), 2, null, 'yoga-1');

        $this->app->instance(OnlinePaymentGateways::class, new class implements OnlinePaymentGateways
        {
            public function choices(): array
            {
                return AGuestTakesAClassSeatOnlineWithThePhoneCodeTest::$choices;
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
    }

    public function test_the_branch_lists_the_class_and_the_code_gives_the_seat_until_it_is_full(): void
    {
        $this->get(route('beauty.public.book.branch', ['glow', $this->branch->public_id]))->assertOk()
            ->assertSee('data-class-row="'.$this->class->public_id.'"', false);
        $this->get($this->page())->assertOk()->assertSee('data-seats-left="2"', false)->assertSee('data-class-ask', false);

        $seat = $this->take('01719800061');
        $this->assertSame((int) $this->class->id, (int) $seat->class_session_id);
        $this->assertSame('confirmed', $seat->state);
        $this->assertNotNull($seat->customer_id);
        $this->get(route('beauty.public.book.booking', ['glow', $this->branch->public_id, $seat->public_id]))->assertOk()->assertSee('data-confirmed', false);

        // a wrong code gives nothing
        $this->flushSession();
        $this->ask('01719800062');
        $this->post($this->page().'/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post($this->page().'/code', ['code' => $this->code()])->assertRedirect();
        $this->assertSame(2, Appointment::query()->where('class_session_id', $this->class->id)->count());

        // full: the page says so and asks nothing
        $this->flushSession();
        $this->get($this->page())->assertOk()->assertSee('data-seats-left="0"', false)->assertDontSee('data-class-ask', false);
        $this->post($this->page(), ['name' => 'Late', 'phone' => '01719800063', 'policy' => '1'])->assertSessionHasErrors('phone');
    }

    public function test_a_deposit_holds_the_seat_and_an_unpaid_link_frees_it_and_a_known_guest_pays_none(): void
    {
        self::$choices = [['id' => 7, 'gateway' => 'sslcommerz']];
        app(SettingsService::class)->set('beauty.web_deposit_percent', '20');

        $seat = $this->take('01719800071');
        $this->assertSame('requested', $seat->state, 'a deposit is owed: held, not confirmed');
        $this->assertSame(0, bccomp('100', (string) $seat->deposit_due, 2), '20% of 500');
        $this->get(route('beauty.public.book.booking', ['glow', $this->branch->public_id, $seat->public_id]))->assertOk()->assertSee('data-pay-deposit', false);

        // the link runs out unpaid: the seat is free again when the seats are next shown
        $this->travel(2)->hours();
        $this->get($this->page())->assertOk()->assertSee('data-seats-left="2"', false);
        $this->assertSame('cancelled', $seat->fresh()?->state);
        $this->travelBack();

        // "new guests only": a guest served here before takes the seat with no deposit
        app(SettingsService::class)->set('beauty.web_deposit_new_only', true);
        $before = Appointment::query()->forceCreate(['company_id' => $seat->company_id, 'branch_id' => $this->branch->id, 'customer_id' => $seat->customer_id,
            'channel' => 'desk', 'state' => 'completed', 'starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHour()]);
        $this->assertNotNull($before->id);
        $this->flushSession();
        $again = $this->take('01719800071');
        $this->assertSame('confirmed', $again->state);
        $this->assertSame(0, bccomp('0', (string) $again->deposit_due, 2));
    }

    private function page(): string
    {
        return route('beauty.public.class', ['glow', $this->branch->public_id, $this->class->public_id]);
    }

    private function ask(string $phone): void
    {
        $this->post($this->page(), ['name' => 'Sadia', 'phone' => $phone, 'policy' => '1'])->assertRedirect($this->page());
    }

    private function take(string $phone): Appointment
    {
        $this->ask($phone);
        $this->get($this->page())->assertOk()->assertSee('data-class-code', false);
        $this->post($this->page().'/code', ['code' => $this->code()])->assertRedirect();

        return Appointment::query()->where('class_session_id', $this->class->id)->latest('id')->firstOrFail();
    }

    private function code(): string
    {
        $body = (string) SmsOutbox::query()->where('source', 'beauty_class_code')->where('source_id', $this->class->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $m), 'the code SMS went out');

        return $m[1];
    }
}
