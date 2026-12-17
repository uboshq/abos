<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Models\CompanyWebhook;
use App\Jobs\SendCompanyWebhook;
use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ২২ — অর্ডারের খবর বাইরে কেবল https-এ, আর সাধারণ (public) ঠিকানায় ([[CompanyWebhook::pinnedAddress()]])।
 * ⛔ http নয়; loopback, private, link-local (মেঘের metadata), CGNAT (Tailscale), IPv6 loopback/ULA, IPv4-mapped নয়;
 *    লগইন-সহ ঠিকানা নয়; ফেরানো হলে কিছুই পাঠানো হয় না, খাতায় কারণ থাকে।
 */
final class AWebhookGoesOnlyToAPublicHttpsAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_https_to_a_public_address_is_pinned(): void
    {
        foreach ([
            'http://8.8.8.8/hook', 'https://127.0.0.1/hook', 'https://10.0.0.5/hook', 'https://192.168.1.10/hook',
            'https://169.254.169.254/latest', 'https://100.88.188.27/hook', 'https://[::1]/hook', 'https://[fd00::1]/hook',
            'https://[::ffff:127.0.0.1]/hook', 'https://0.0.0.0/hook', 'https://localhost/hook', 'https://shop.local/hook',
            'https://user:pw@8.8.8.8/hook', 'ftp://8.8.8.8/hook', 'not a url',
        ] as $url) {
            $this->assertNull(CompanyWebhook::pinnedAddress($url), $url);
        }

        $this->assertSame(['host' => '8.8.8.8', 'port' => 443, 'ip' => '8.8.8.8'], CompanyWebhook::pinnedAddress('https://8.8.8.8/hook'));
        $this->assertSame(['host' => '8.8.4.4', 'port' => 8443, 'ip' => '8.8.4.4'], CompanyWebhook::pinnedAddress('https://8.8.4.4:8443/x'));
        $this->assertTrue(CompanyWebhook::isPrivateHost('100.88.188.27'));
        $this->assertTrue(CompanyWebhook::isPrivateHost('::1'));
    }

    public function test_a_hook_to_a_private_address_sends_nothing_and_says_why(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        Http::fake();

        $hook = CompanyWebhook::query()->create(['company_id' => $company->id, 'url' => 'https://127.0.0.1/hook', 'secret' => 'abc',
            'events' => ['online_order.placed'], 'is_active' => true]);

        (new SendCompanyWebhook((int) $hook->id, 'online_order.placed', ['id' => 'x']))->handle();

        Http::assertNothingSent();
        $row = DB::table('company_webhook_sends')->where('company_webhook_id', $hook->id)->sole();
        $this->assertNull($row->status);
        $this->assertStringStartsWith('refused:', (string) $row->error);
    }

    public function test_a_hook_to_a_public_address_is_signed_and_logged(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        Http::fake(['8.8.8.8/*' => Http::response('', 200)]);

        $hook = CompanyWebhook::query()->create(['company_id' => $company->id, 'url' => 'https://8.8.8.8/hook', 'secret' => 'abc',
            'events' => ['online_order.placed'], 'is_active' => true]);

        (new SendCompanyWebhook((int) $hook->id, 'online_order.placed', ['id' => 'x']))->handle();

        Http::assertSent(fn ($request) => $request->url() === 'https://8.8.8.8/hook'
            && hash_equals('sha256='.hash_hmac('sha256', $request->body(), 'abc'), $request->header('X-Managio-Signature')[0] ?? ''));
        $this->assertSame(200, (int) DB::table('company_webhook_sends')->where('company_webhook_id', $hook->id)->value('status'));
    }
}
