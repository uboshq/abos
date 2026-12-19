<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ বিউটি — ডেস্ক আর চেকআউটে "পে-লিংক পাঠাও" (abos-64): পেছনের কাজ Commerce D3-এর `beauty.pay_link.send`।
 *
 * দাবি:
 * - গ্রাহক আছে এমন বুকিংয়ে ডেস্কের সারিতে বোতাম; নিশ্চিত বুকিংয়ে "জমা" আগে বাছা, সেবা চলাকালে "বাকি টাকা"।
 * - গ্রাহক ছাড়া বুকিংয়ে বোতাম নেই (ফোন নেই, SMS যাবে না)।
 * - চেকআউটের বুকিং-পাতায় আলাদা ফর্মে বোতাম (বিলের ফর্মের ভেতরে নয়)।
 */
final class TheDeskSendsAPayLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_desk_and_the_checkout_show_the_pay_link_button(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $customer = Customer::query()->whereNotNull('phone')->firstOrFail();
        $at = Carbon::today()->setTime(12, 0);
        $make = fn (?int $customerId, string $state) => Appointment::query()->forceCreate([
            'company_id' => $company->id, 'branch_id' => $branch, 'channel' => 'desk', 'state' => $state,
            'customer_id' => $customerId, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(),
        ]);
        $withCustomer = $make((int) $customer->id, BookingFlow::CONFIRMED);
        $walkIn = $make(null, BookingFlow::CONFIRMED);

        $page = $this->get(route('beauty.today'))->assertOk();
        $page->assertSee('data-pay-link="'.$withCustomer->id.'"', false);
        $page->assertSee(route('beauty.pay_link.send', $withCustomer->id), false);
        $page->assertDontSee('data-pay-link="'.$walkIn->id.'"', false);
        $page->assertSee('value="deposit" selected', false);

        $withCustomer->forceFill(['state' => BookingFlow::IN_SERVICE])->save();
        $this->get(route('beauty.checkout.booking', $withCustomer->public_id))->assertOk()
            ->assertSee('data-checkout-pay-link', false)->assertSee('data-pay-link="'.$withCustomer->id.'"', false);
    }
}
