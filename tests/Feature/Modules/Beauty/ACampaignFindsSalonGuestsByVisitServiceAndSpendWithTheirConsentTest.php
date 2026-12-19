<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\BeautySegmentRules;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\Segments;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনার সারি ৭১ — CRM-এর ভাগে বিউটির নিয়ম ([[BeautySegmentRules]], [[Segments]]):
 * - শেষ N দিনে এসেছেন, N দিন আসেননি (আগে এসেছিলেন), এই সেবা নিয়েছেন, জীবনভর খরচ অন্তত X (রিপোর্টের একই অঙ্ক);
 * - অজানা নিয়ম বা ভুল মান নয়; বিউটি বন্ধ হলে নিয়ম নেই আর কেউ মেলে না;
 * - প্রচারণা: বিউটির নিয়মের ভাগে কেবল বিউটির সম্মতিতে "হ্যাঁ" বলা অতিথি — কিছু না বলা বা "না" হলে "no_consent"।
 */
final class ACampaignFindsSalonGuestsByVisitServiceAndSpendWithTheirConsentTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private int $branch;

    private User $owner;

    private Service $cut;

    private Service $colour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('beauty.enabled', true);

        foreach (['cut' => ['CUT-SEG', '800'], 'colour' => ['COL-SEG', '2500']] as $name => [$code, $price]) {
            $product = Product::query()->create(['code' => 'BW-'.$code, 'name_en' => $code, 'is_service' => true, 'sale_price' => $price,
                'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
            $this->{$name} = Service::query()->forceCreate(['company_id' => $company->id, 'code' => $code, 'name_en' => $code,
                'duration_min' => 60, 'price' => $price, 'product_id' => $product->id]);
        }
    }

    private function guest(string $phone, string $name): Customer
    {
        return Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone($this->company, $phone, $name, $this->branch));
    }

    private function served(Customer $guest, Service $service, int $daysAgo, bool $billed = false): void
    {
        $at = CarbonImmutable::today()->subDays($daysAgo)->setTime(11, 0)->utc();
        $booking = Appointment::query()->forceCreate(['company_id' => $this->company, 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => $billed ? BookingFlow::IN_SERVICE : BookingFlow::COMPLETED, 'customer_id' => $guest->id, 'starts_at' => $at, 'ends_at' => $at->addMinutes(60)]);
        AppointmentLine::query()->forceCreate(['company_id' => $this->company, 'appointment_id' => $booking->id, 'service_id' => $service->id,
            'starts_at' => $at, 'ends_at' => $at->addMinutes(60), 'price' => (string) $service->price]);
        if ($billed) {
            $bill = app(BeautyCheckout::class)->billBooking((int) $booking->id, (int) Warehouse::query()->where('is_default', true)->value('id'));
            DB::table('sal_invoices')->where('id', $bill['invoice']->id)->update(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null]);
        }
    }

    /** @return list<int> */
    private function members(Segment $segment): array
    {
        return app(Segments::class)->customers($segment)->orderBy('customers.id')->pluck('customers.id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array{0: Customer, 1: Customer, 2: Customer} */
    private function threeGuests(): array
    {
        $rima = $this->guest('01719000811', 'Rima SEG');   // ১০ দিন আগে কাট (বিল ৮০০)
        $lina = $this->guest('01719000812', 'Lina SEG');   // ১০০ দিন আগে রং
        $tania = $this->guest('01719000813', 'Tania SEG'); // কখনো আসেননি, ৩০০০-এর ওয়ালেট কিনেছেন
        $this->served($rima, $this->cut, 10, true);
        $this->served($lina, $this->colour, 100);
        PrepaidSale::query()->forceCreate(['company_id' => $this->company, 'branch_id' => $this->branch, 'kind' => 'wallet', 'holding_id' => 1,
            'customer_id' => $tania->id, 'net' => '3000', 'vat' => '0', 'total' => '3000', 'source_type' => 'bw_desk_receipt', 'source_id' => 1,
            'idempotency_key' => 'seg-1']);

        return [$rima, $lina, $tania];
    }

    public function test_the_salon_rules_find_guests_by_last_visit_service_and_spend(): void
    {
        [$rima, $lina, $tania] = $this->threeGuests();
        $segments = app(Segments::class);
        $this->assertArrayHasKey(BeautySegmentRules::VISITED, $segments->contributedRules($this->company));
        $this->assertSame((string) $this->cut->id, (string) array_search('CUT-SEG', $segments->contributedRules($this->company)[BeautySegmentRules::SERVICE]['options'], true));

        $mine = fn (Segment $s): array => array_values(array_intersect($this->members($s), [$rima->id, $lina->id, $tania->id]));

        $this->assertSame([$rima->id], $mine($segments->save($this->company, 'Came lately', 'dynamic', [['rule' => BeautySegmentRules::VISITED, 'value' => 30]])));
        $this->assertSame([$lina->id], $mine($segments->save($this->company, 'Lapsed', 'dynamic', [['rule' => BeautySegmentRules::LAPSED, 'value' => 60]])),
            'came before but not for 60 days; who never came is not "lapsed"');
        $this->assertSame([$lina->id], $mine($segments->save($this->company, 'Colour', 'dynamic', [['rule' => BeautySegmentRules::SERVICE, 'value' => $this->colour->id]])));
        $this->assertSame([$tania->id], $mine($segments->save($this->company, 'Big', 'dynamic', [['rule' => BeautySegmentRules::SPENT, 'value' => '2000']])),
            'the wallet counts; Rima\'s 800 bill does not reach 2000');
        $this->assertSame([$rima->id, $tania->id], $mine($segments->save($this->company, 'Some', 'dynamic', [['rule' => BeautySegmentRules::SPENT, 'value' => '500']])));

        foreach ([[BeautySegmentRules::SPENT, '-5'], [BeautySegmentRules::SERVICE, 999999], [BeautySegmentRules::VISITED, 0]] as [$rule, $value]) {
            try {
                $segments->save($this->company, 'Bad', 'dynamic', [['rule' => $rule, 'value' => $value]]);
                $this->fail('a bad value: '.$rule);
            } catch (InvalidArgumentException) {
            }
        }

        // ⓘ ফর্ম থেকেও — নিয়মটা পাতায় আছে, আর রাখা যায়
        $this->get(route('crm.segment.create'))->assertOk()->assertSee('rules['.BeautySegmentRules::VISITED.']', false);
        $this->post(route('crm.segment.store'), ['name' => 'From the form', 'kind' => 'dynamic', 'rules' => [BeautySegmentRules::VISITED => '30']])->assertSessionHasNoErrors();
        $this->assertSame([['rule' => BeautySegmentRules::VISITED, 'value' => 30]], Segment::query()->where('name', 'From the form')->sole()->rules);

        // ⓘ বিউটি বন্ধ — নিয়ম নেই, পুরনো ভাগে কেউ নেই
        $came = Segment::query()->where('name', 'Came lately')->sole();
        app(SettingsService::class)->set('beauty.enabled', false);
        $this->assertSame([], $segments->contributedRules($this->company));
        $this->assertSame([], $this->members($came));
    }

    public function test_a_campaign_to_a_salon_segment_reaches_only_guests_who_said_yes_in_the_salon(): void
    {
        [$rima, $lina, $tania] = $this->threeGuests();
        $this->served($tania, $this->cut, 5);
        $this->served($lina, $this->cut, 3);
        // ⓘ Rima হ্যাঁ, Lina না, Tania কিছু বলেননি
        $profiles = app(CustomerProfiles::class);
        $profiles->consent($rima->id, 'sms', true, 'reception', $this->branch, $this->owner->id);
        $profiles->consent($lina->id, 'sms', false, 'reception', $this->branch, $this->owner->id);

        $segments = app(Segments::class);
        $segment = $segments->save($this->company, 'Came this month', 'dynamic', [['rule' => BeautySegmentRules::VISITED, 'value' => 30], ['rule' => 'branch', 'value' => $this->branch]]);
        $campaigns = app(Campaigns::class);
        $campaign = $campaigns->draft($this->company, ['branch_id' => $this->branch, 'segment_id' => $segment->id, 'name' => 'Salon week', 'body' => 'Come back'], $this->owner->id);
        $campaigns->submit($campaign, null, $this->owner->id);
        $campaigns->send($campaign->fresh());

        $status = fn (Customer $c): ?string => CampaignSend::query()->where('campaign_id', $campaign->id)->where('customer_id', $c->id)->value('skip_reason')
            ?? CampaignSend::query()->where('campaign_id', $campaign->id)->where('customer_id', $c->id)->value('status');
        $this->assertSame('queued', $status($rima));
        $this->assertSame('no_consent', $status($lina), 'said no in the salon');
        $this->assertSame('no_consent', $status($tania), 'said nothing — in the salon that means no advertising');
        $this->assertTrue(ProfileConsent::query()->where('customer_id', $rima->id)->exists());
    }
}
