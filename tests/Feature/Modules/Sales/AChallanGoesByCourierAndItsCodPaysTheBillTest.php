<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Contracts\ParcelCouriers;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\ChallanParcel;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\ChallanParcels;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * The goods of an ordinary challan go by courier (owner, 2 Jan 2027; [[ChallanParcels]]), through the one courier engine.
 *
 * Claims: off by default; the amount to collect is what the chosen bill owes, never typed; a hook is only a call to ask the
 * courier's own server; delivery books one receipt against the bill; a lost answer never books the same goods twice;
 * a challan whose goods are out cannot be cancelled; the scheduled look finds a delivery whose hook was lost.
 */
final class AChallanGoesByCourierAndItsCodPaysTheBillTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private CourierAccount $steadfast;

    private string $step = 'in_review';

    private bool $silent = false;

    private int $next = 9000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set(ChallanParcels::SWITCH, true);

        $this->customer = app(CustomerService::class)->create(['name_en' => 'Courier Customer', 'credit_limit' => 0, 'credit_days' => 0]);
        $this->customer->forceFill(['credit_limit' => '1000000000'])->save();

        $method = PaymentMethod::query()->create(['code' => 'SFCOD', 'name_en' => 'Steadfast COD', 'kind' => 'mfs', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        // Steadfast has no test server: sandbox off, and nothing leaves the machine (Http::fake)
        $this->steadfast = CourierAccount::query()->create(['courier' => 'steadfast', 'payment_method_id' => $method->id, 'sandbox' => false,
            'is_active' => true, 'hook_token' => str_repeat('a', 40), 'credentials' => ['api_key' => 'k', 'secret_key' => 's']]);

        Http::preventStrayRequests();
        Http::fake([
            'portal.packzy.com/api/v1/create_order' => function () {
                if ($this->silent) {
                    throw new ConnectionException('no answer');
                }

                return Http::response(['status' => 200, 'consignment' => ['consignment_id' => ++$this->next, 'tracking_code' => 'T'.$this->next, 'invoice' => 'x', 'status' => 'in_review']]);
            },
            'portal.packzy.com/api/v1/status_by_cid/*' => fn () => Http::response(['status' => 200, 'delivery_status' => $this->step]),
            'portal.packzy.com/*' => Http::response([], 404),
        ]);
    }

    public function test_it_is_off_by_default_and_the_form_needs_the_switch_and_a_courier(): void
    {
        $challan = $this->challan();
        $page = route('sales.challan.show', $challan);
        $this->get($page)->assertOk()->assertSee('data-parcel-book', false);

        $this->steadfast->update(['is_active' => false]);
        $this->get($page)->assertOk()->assertDontSee('data-parcel-book', false);
        $this->steadfast->update(['is_active' => true]);

        app(SettingsService::class)->set(ChallanParcels::SWITCH, false);
        $this->get($page)->assertOk()->assertDontSee('data-parcel-book', false);
        $this->ship($challan)->assertSessionHasErrors('courier_id');
        $this->assertSame(0, ChallanParcel::query()->count());
        $settings = (require app_path('Modules/Sales/module.php'))['settings'];
        $this->assertFalse(collect($settings)->firstWhere('key', ChallanParcels::SWITCH)['default'], 'a company opts in');
    }

    public function test_the_cod_is_the_bills_due_and_a_proved_delivery_pays_the_bill_once(): void
    {
        $challan = $this->challan();
        $bill = $this->bill($challan);
        $due = $bill->dueAmount();

        $this->ship($challan, ['cod_invoice_id' => $bill->id, 'cod_amount' => '1'])->assertSessionHasNoErrors();
        $parcel = ChallanParcel::query()->sole();
        $this->assertSame(ChallanParcel::BOOKED, $parcel->status);
        $this->assertSame(0, bccomp($due, $parcel->cod_amount, 2), 'the amount comes from the bill');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'create_order') && bccomp((string) $r['cod_amount'], $due, 2) === 0);
        $this->ship($challan)->assertSessionHasErrors('courier_id');

        // the hook says delivered, the courier's server says on the way: the server is believed
        $this->step = 'pending';
        $this->hook($parcel);
        $this->assertSame('in_transit', $parcel->fresh()?->status);
        $this->assertNull($parcel->fresh()?->cod_voucher_id);

        $this->step = 'delivered';
        $this->hook($parcel);
        $this->hook($parcel);
        $this->inCompany();
        $after = $parcel->fresh();
        $this->assertSame(ChallanParcel::DELIVERED, $after?->status);
        $this->assertNotNull($after->cod_voucher_id, (string) $after->books_note);
        $this->assertSame(1, Voucher::query()->where('against_type', SalesInvoice::drillSourceType())->where('against_id', $bill->id)->count(), 'one receipt');
        $this->assertSame(0, bccomp(SalesInvoice::query()->findOrFail($bill->id)->dueAmount(), '0', 2), 'the bill is paid');

        // the last step stays
        $this->step = 'pending';
        $this->hook($parcel);
        $this->assertSame(ChallanParcel::DELIVERED, $parcel->fresh()?->status);
    }

    public function test_a_lost_answer_never_sends_the_same_goods_twice(): void
    {
        $challan = $this->challan();
        $this->silent = true;
        $this->ship($challan)->assertSessionHasErrors('courier_id');
        $lost = ChallanParcel::query()->sole();
        $this->assertSame(ChallanParcel::SENDING, $lost->status, 'the row was there before the courier was asked');

        // the courier cannot say: staff must look in the portal first
        $this->silent = false;
        $this->ship($challan)->assertSessionHasErrors('courier_id');
        $this->assertSame(1, ChallanParcel::query()->count());
        $this->get(route('sales.challan.show', $challan))->assertOk()->assertSee('data-parcel-unsure', false);

        $this->ship($challan, ['not_there' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(ChallanParcel::FAILED, $lost->fresh()?->status);
        $this->assertSame($challan->document_no.'-2', ChallanParcel::query()->latest('id')->value('our_ref'), 'a new number for a new parcel');

        // found in the portal instead: its number is written on the waiting parcel
        $other = $this->challan();
        $this->silent = true;
        $this->ship($other)->assertSessionHasErrors('courier_id');
        $waiting = ChallanParcel::query()->where('delivery_challan_id', $other->id)->sole();
        $this->post(route('sales.challan.parcel.record', [$other, $waiting->id]), ['tracking' => 'PORTAL-1'])->assertSessionHasNoErrors();
        $this->assertSame(ChallanParcel::BOOKED, $waiting->fresh()?->status);

        // a parcel is reached only through its own challan
        $this->post(route('sales.challan.parcel.check', [$challan, $waiting->id]))->assertNotFound();
    }

    public function test_a_challan_whose_goods_are_out_is_not_cancelled(): void
    {
        $challan = $this->challan();
        $this->ship($challan)->assertSessionHasNoErrors();

        try {
            app(DeliveryChallanService::class)->cancel($challan->fresh(), 'changed my mind');
            $this->fail('the challan was cancelled while the courier holds the goods');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(DocumentStatus::CONFIRMED, $challan->fresh()?->status);
        ChallanParcel::query()->sole()->update(['status' => ChallanParcel::RETURNED]);
        $this->assertSame(DocumentStatus::CANCELLED, app(DeliveryChallanService::class)->cancel($challan->fresh(), 'came back')->status);
    }

    public function test_a_partial_delivery_waits_for_the_amount_and_the_scheduled_look_finds_a_lost_hook(): void
    {
        $challan = $this->challan();
        $bill = $this->bill($challan);
        $before = $bill->dueAmount();
        $this->ship($challan, ['cod_invoice_id' => $bill->id])->assertSessionHasNoErrors();
        $parcel = ChallanParcel::query()->sole();

        $this->step = 'partial_delivered';
        $this->travel(4)->hours();
        $this->artisan('commerce:parcels-refresh')->assertSuccessful();
        $this->inCompany();
        $this->assertSame(ChallanParcel::PARTIAL, $parcel->fresh()?->status);
        $this->assertNull($parcel->fresh()?->cod_voucher_id, 'the courier does not say how much');

        $path = route('sales.challan.parcel.collected', [$challan, $parcel->id]);
        $this->post($path, ['collected' => bcadd($parcel->cod_amount, '1', 2)])->assertSessionHasErrors('collected');
        $this->post($path, ['collected' => '50'])->assertSessionHasNoErrors();
        $this->post($path, ['collected' => '50'])->assertSessionHasErrors('collected');
        $this->assertNotNull($parcel->fresh()?->cod_voucher_id, (string) $parcel->fresh()?->books_note);
        $this->assertSame(0, bccomp(bcsub($before, '50', 2), SalesInvoice::query()->findOrFail($bill->id)->dueAmount(), 2));
    }

    public function test_a_parcel_is_cancelled_only_when_the_courier_agrees_and_before_it_moves(): void
    {
        $challan = $this->challan();
        $this->ship($challan)->assertSessionHasNoErrors();
        $parcel = ChallanParcel::query()->sole();
        $path = route('sales.challan.parcel.cancel', [$challan, $parcel->id]);

        // Steadfast takes no cancel by API: staff do it in the portal, and our row does not claim otherwise
        $this->post($path)->assertSessionHasErrors('courier_id');
        $this->assertSame(ChallanParcel::BOOKED, $parcel->fresh()?->status);

        // a courier that agrees
        $real = app(ParcelCouriers::class);
        $agrees = Mockery::mock(ParcelCouriers::class);
        $agrees->shouldReceive('askToCancel')->once()->andReturn(true);
        $this->app->instance(ParcelCouriers::class, $agrees);
        $this->post($path)->assertSessionHasNoErrors();
        $this->assertSame(ChallanParcel::CANCELLED, $parcel->fresh()?->status);
        $this->app->instance(ParcelCouriers::class, $real);

        // already cancelled: the courier is not asked again
        $this->post($path)->assertSessionHasErrors('courier_id');

        $clerk = User::factory()->create(['current_company_id' => $this->company->id, 'current_branch_id' => null, 'is_active' => true]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($clerk)->post($path)->assertForbidden();
    }

    /** @param array<string, mixed> $more */
    private function ship(DeliveryChallan $challan, array $more = []): TestResponse
    {
        return $this->post(route('sales.challan.parcel.book', $challan), $more + [
            'courier_id' => $this->steadfast->id, 'parcel_name' => 'Karim', 'parcel_phone' => '01711000001',
            'parcel_address' => 'House 5, Road 2, Mymensingh', 'weight_grams' => 700,
        ]);
    }

    private function hook(ChallanParcel $parcel): void
    {
        $this->postJson(route('api.commerce.courier.hook', ['steadfast', str_repeat('a', 40)]),
            ['consignment_id' => $parcel->consignment_id, 'status' => 'delivered'], ['Authorization' => 'Bearer '.str_repeat('a', 40)])->assertOk();
        $this->inCompany();
    }

    private function challan(): DeliveryChallan
    {
        $service = app(DeliveryChallanService::class);

        return $service->confirm($service->create(
            ['customer_id' => $this->customer->id, 'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
                'trx_date' => now()->toDateString(), 'own_transport' => true, 'vehicle_no' => 'DHA-GA-11-2299'],
            [['product_id' => Product::query()->firstOrFail()->id, 'delivered_qty' => '2', 'rate' => '100']],
        ))->fresh();
    }

    private function bill(DeliveryChallan $challan): SalesInvoice
    {
        $line = $challan->lines()->firstOrFail();
        $service = app(SalesInvoiceService::class);

        return $service->confirm($service->create(
            ['customer_id' => $this->customer->id, 'warehouse_id' => $challan->warehouse_id, 'trx_date' => now()->toDateString(), 'delivery_challan_id' => $challan->id],
            [['product_id' => $line->product_id, 'delivery_challan_line_id' => $line->id, 'qty' => '2', 'rate' => '100']],
        ))->fresh();
    }

    private function inCompany(): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }
}
