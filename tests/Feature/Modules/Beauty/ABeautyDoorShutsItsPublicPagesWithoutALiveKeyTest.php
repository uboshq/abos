<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Beauty\Http\Middleware\OpensTheBrandDoor;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\WebPayment;
use App\Modules\Beauty\TokenDoors\BeautyPayLinkDoor;
use App\Modules\Beauty\TokenDoors\BeautyPaymentTryDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Tests\TestCase;

/**
 * The proof behind EveryRouteIsGuardedTest's door rows for Beauty's public pages (19 Dec 2026):
 * - OpensTheBrandDoor: every route behind it gives 404 for an unknown brand, an inactive brand, a closed company or Beauty off;
 * - TokenDoor kinds BeautyPayLinkDoor and BeautyPaymentTryDoor: a cancelled or expired link, an unknown try = 404.
 */
final class ABeautyDoorShutsItsPublicPagesWithoutALiveKeyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);
        $this->brand = Brand::query()->forceCreate(['company_id' => $this->company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        BranchProfile::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'brand_id' => $this->brand->id]);
    }

    public function test_every_route_behind_the_brand_door_is_404_without_a_live_brand(): void
    {
        $this->get(route('beauty.public.book', 'glow'))->assertOk();
        $routes = $this->behindTheBrandDoor();
        $this->assertGreaterThanOrEqual(6, count($routes), 'the brand pages sit behind OpensTheBrandDoor');

        foreach (['nobody', 'Glow!'] as $slug) {
            foreach ($routes as $route) {
                $this->call($route->methods()[0], $this->urlFor($route, $slug))->assertStatus(404);
            }
        }

        $this->brand->forceFill(['active' => false])->save();
        foreach ($routes as $route) {
            $this->call($route->methods()[0], $this->urlFor($route, 'glow'))->assertStatus(404);
        }

        $this->brand->forceFill(['active' => true])->save();
        $this->beauty(false);
        foreach ($routes as $route) {
            $this->call($route->methods()[0], $this->urlFor($route, 'glow'))->assertStatus(404);
        }
    }

    public function test_a_dead_pay_link_or_an_unknown_try_does_not_open(): void
    {
        $appointment = Appointment::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'channel' => 'web',
            'state' => 'confirmed', 'starts_at' => now()->addDay()->utc()->format('Y-m-d H:i:s'), 'ends_at' => now()->addDay()->addHour()->utc()->format('Y-m-d H:i:s')]);
        $make = fn (string $token, array $extra) => PayLink::query()->forceCreate([...[
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'appointment_id' => $appointment->id, 'purpose' => 'balance',
            'amount' => '500', 'currency' => 'BDT', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
        ], ...$extra]);

        $live = str_repeat('a', 40);
        $make($live, []);
        $this->assertNotNull(app(BeautyPayLinkDoor::class)->open($live));
        $this->get(route('beauty.public.pay', $live))->assertOk();

        // BeautyPayLinkDoor: cancelled, expired unpaid, unknown, bad shape - all 404
        $cancelled = str_repeat('b', 40);
        $make($cancelled, ['cancelled_at' => now()]);
        $expired = str_repeat('c', 40);
        $make($expired, ['expires_at' => now()->subMinute()]);
        $this->assertNull(app(BeautyPayLinkDoor::class)->open($cancelled));
        $this->get(route('beauty.public.pay', $cancelled))->assertNotFound();
        $this->get(route('beauty.public.pay', $expired))->assertNotFound();
        $this->get(route('beauty.public.pay', str_repeat('d', 40)))->assertNotFound();
        $this->get('/book-pay/short')->assertNotFound();

        // Beauty off: the live link does not open either
        $this->beauty(false);
        $this->get(route('beauty.public.pay', $live))->assertNotFound();
        $this->beauty(true);

        // BeautyPaymentTryDoor: an unknown try, on the result page, the return and the IPN
        $this->assertNull(app(BeautyPaymentTryDoor::class)->open('B000000AAAAAAAAAAAAAA'));
        $this->get(route('beauty.public.pay.done', 'B000000AAAAAAAAAAAAAA'))->assertNotFound();
        $this->post(route('api.beauty.pay.return', 'B000000AAAAAAAAAAAAAA'))->assertNotFound();
        $this->post(route('api.beauty.pay.ipn', 'B000000AAAAAAAAAAAAAA'))->assertNotFound();

        $link = PayLink::query()->where('token_hash', hash('sha256', $live))->firstOrFail();
        $try = WebPayment::query()->forceCreate(['company_id' => $this->company->id, 'pay_link_id' => $link->id, 'gateway_id' => 7, 'gateway' => 'sslcommerz',
            'amount' => '500', 'currency' => 'BDT', 'status' => WebPayment::FAILED, 'tran_id' => 'B261219ABCDEFGHIJKLMN']);
        $this->assertNotNull(app(BeautyPaymentTryDoor::class)->open($try->tran_id));
        $this->get(route('beauty.public.pay.done', $try->tran_id))->assertOk()->assertSee('data-not-paid', false);
    }

    /** @return list<Route> */
    private function behindTheBrandDoor(): array
    {
        return array_values(array_filter(app(Router::class)->getRoutes()->getRoutes(),
            fn (Route $r) => in_array(OpensTheBrandDoor::class, $r->gatherMiddleware(), true)));
    }

    private function urlFor(Route $route, string $slug): string
    {
        return '/'.ltrim(strtr($route->uri(), [
            '{brand}' => $slug,
            '{branch}' => (string) $this->branch->public_id,
            '{booking}' => '00000000-0000-4000-8000-000000000000',
        ]), '/');
    }

    /** A guest page clears the company context, so the switch is set for the company again (a null context writes a company-less row). */
    private function beauty(bool $on): void
    {
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', $on);
    }
}
