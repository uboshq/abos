<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Event;
use App\Modules\Crm\Models\EventRegistration;
use App\Modules\Crm\Services\Events;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ ইভেন্ট আর ওয়েবিনার (CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬)।
 *
 * - নাম লেখালে লিড (একই ফোনের খোলা লিড থাকলে সেটাই), কোড; একই ফোন দুবার নয়; আসন ভরলে আর নয়; বাতিলে আসন ফেরে।
 * - দরজায় কোডে উপস্থিত, একবারই; শেষে বাকিরা no_show।
 * - অনলাইন লিংক খোলা পাতায় নয়, কেবল নিজের পাতায়।
 */
final class AnEventPeopleSignUpForTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $t0 = CarbonImmutable::parse('2026-12-20 09:00:00');
        CarbonImmutable::setTestNow($t0);
        \Illuminate\Support\Carbon::setTestNow($t0);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function event(?int $seats = 2): Event
    {
        return app(Events::class)->create($this->company->id, $this->branch, ['title' => 'Dealer meet', 'starts_at' => '2026-12-22 15:00',
            'ends_at' => '2026-12-22 17:00', 'place' => 'Hall 2', 'online_link' => 'https://meet.example/abc', 'seats' => $seats], $this->owner->id);
    }

    public function test_signing_up_makes_a_lead_and_a_code_once_per_phone_within_the_seats(): void
    {
        $event = $this->event(2);
        $events = app(Events::class);
        [$a, $cancelA] = $events->register($event, ['name' => 'Rahim', 'phone' => '01711000101']);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $a->code);
        $this->assertNotNull(Lead::query()->withoutGlobalScopes()->find($a->lead_id));

        try {
            $events->register($event, ['name' => 'Rahim again', 'phone' => '01711000101']);
            $this->fail('Same phone twice.');
        } catch (InvalidArgumentException) {
        }

        $events->register($event, ['name' => 'Karim', 'phone' => '01711000102']);
        $this->assertSame(0, $events->seatsLeft($event->fresh()));
        try {
            $events->register($event, ['name' => 'Late', 'phone' => '01711000103']);
            $this->fail('Over the seats.');
        } catch (LogicException) {
        }

        $events->cancel($events->findByCancelToken($cancelA));
        $this->assertSame(1, $events->seatsLeft($event->fresh()));
        [$back] = $events->register($event, ['name' => 'Rahim', 'phone' => '01711000101']);
        $this->assertSame($a->id, $back->id, 'ⓘ বাতিল করে আবার — একই সারি');
        $this->assertSame('registered', $back->fresh()->status);
    }

    public function test_the_door_code_checks_in_once_and_the_rest_become_no_shows_after_the_end(): void
    {
        $event = $this->event(null);
        $events = app(Events::class);
        [$a] = $events->register($event, ['name' => 'Rahim', 'phone' => '01711000201']);
        $events->register($event, ['name' => 'Karim', 'phone' => '01711000202']);

        $this->post(route('crm.event.checkin', $event->id), ['code' => strtolower($a->code)])->assertSessionHasNoErrors();
        $this->assertSame('attended', $a->fresh()->status);
        $this->post(route('crm.event.checkin', $event->id), ['code' => $a->code])->assertSessionHasErrors('code');

        $this->post(route('crm.event.noshows', $event->id))->assertSessionHasErrors('code');
        $after = CarbonImmutable::parse('2026-12-22 18:00');
        CarbonImmutable::setTestNow($after);
        \Illuminate\Support\Carbon::setTestNow($after);
        $this->post(route('crm.event.noshows', $event->id))->assertSessionHasNoErrors();
        $this->assertSame(['registered' => 0, 'attended' => 1, 'no_show' => 1, 'cancelled' => 0], $events->counts($event));
    }

    public function test_the_open_page_hides_the_online_link_until_one_signs_up(): void
    {
        $event = $this->event(5);
        $token = Event::query()->whereKey($event->id)->value('token');
        auth()->logout();

        $this->get(route('crm.event.public', $token))->assertOk()->assertSee('Hall 2')->assertDontSee('https://meet.example/abc');
        $this->post(route('crm.event.register', $token), ['name' => 'Rina', 'phone' => '01711000301'])->assertRedirect();
        $reg = EventRegistration::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $mine = $this->post(route('crm.event.register', $token), ['name' => 'Rina', 'phone' => '01711000301']);
        $mine->assertSessionHasErrors('phone');

        $redirect = $this->post(route('crm.event.register', $token), ['name' => 'Mina', 'phone' => '01711000302']);
        $this->get((string) $redirect->headers->get('Location'))->assertOk()->assertSee('https://meet.example/abc')
            ->assertSee(EventRegistration::query()->withoutGlobalScopes()->latest('id')->value('code'));
        $this->assertSame('Rina', $reg->name);
    }
}
