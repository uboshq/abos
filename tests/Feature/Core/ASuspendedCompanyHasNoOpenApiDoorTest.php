<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ api-র অতিথি দরজায় ওয়েবের একই পাহারা ([[GuardsGuestApiRoutes]], ১৯ ডিসেম্বর ২০২৬, CO-র রিভিউ)।
 *
 * ⓘ যা ধরে: চালু কোম্পানির দরজা আগের মতোই উত্তর দেয় (প্রোভাইডারের ফেরত-খবর সই ছাড়া ৪০১, SMS ফোন ২০০); প্ল্যাটফর্মে
 *   স্থগিত বা বন্ধ হলে দুটোই ৪০৪ — যে দরজা `set()` দিয়ে কোম্পানি চেনে (ফেরত-খবর) আর যে নিজে দেখে (SMS ফোন) দুটোই;
 *   আবার চালু হলে আগের মতো।
 */
final class ASuspendedCompanyHasNoOpenApiDoorTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_a_suspended_or_closed_company_answers_no_guest_api_door(): void
    {
        $this->post(route('notification.sms_phones.store'), ['name' => 'Office phone', 'sim_number' => '01711000000', 'daily_limit' => 50])
            ->assertRedirect()->assertSessionHas('sms_phone_token');
        $token = (string) session('sms_phone_token')['token'];
        $callback = route('api.notification-callbacks', ['company' => $this->company->public_id, 'channel' => 'sms']);
        $take = fn () => $this->postJson(route('api.sms-gateway.take'), [], ['Authorization' => 'Bearer '.$token]);

        // ⓘ চালু — আগের মতো
        $this->postJson($callback, ['events' => []])->assertStatus(401);
        $take()->assertOk();

        foreach (['suspended', 'closed'] as $status) {
            Company::query()->whereKey($this->company->id)->update(['platform_status' => $status]);
            $this->postJson($callback, ['events' => []])->assertNotFound();
            $take()->assertNotFound();
        }

        // ⓘ আবার চালু — দরজা ফেরে
        Company::query()->whereKey($this->company->id)->update(['platform_status' => 'active']);
        $this->postJson($callback, ['events' => []])->assertStatus(401);
        $take()->assertOk();
    }
}
