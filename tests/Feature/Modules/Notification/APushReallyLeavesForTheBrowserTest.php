<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Notification;

use App\Core\Notifications\Channels\WebPushChannel;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\NotificationChannel;
use App\Models\NotificationSubscription;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Minishlink\WebPush\VAPID;
use Tests\TestCase;

/**
 * ⭐ ব্রাউজারের পুশ সত্যিই বেরোয় — আসল লাইব্রেরি, আসল এনক্রিপশন, কেবল নেটের তারটা নকল।
 *
 * ⛔ আগের পরীক্ষাগুলো মাধ্যমটাই নকল বসাত, তাই লাইব্রেরির ডাকটা কোনোদিন চলেনি: ১১ নম্বর সংস্করণে তৃতীয় ঘর HTTP ক্লায়েন্ট,
 * কোড দিত `15` — প্রতিটা পুশ TypeError হয়ে "পরে আবার"-এ যেত (PHPStan-এর পুরনো তালিকা থেকে ধরা, ২৯ ডিসেম্বর ২০২৬)।
 */
final class APushReallyLeavesForTheBrowserTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private NotificationChannel $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $this->post(route('notification.channels.vapid'))->assertRedirect();
        $this->put(route('notification.channels.update', 'web_push'), ['enabled' => '1', 'sender_id' => 'mailto:owner@abos.test'])->assertRedirect();
        $this->config = NotificationChannel::query()->where('channel', 'web_push')->firstOrFail();

        // ⓘ ব্রাউজারের নিজের চাবি — P-256-এর আসল বিন্দু, নইলে এনক্রিপশনই চলে না
        $this->postJson(route('notifications.push.subscribe'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/this-browser',
            'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')],
        ])->assertOk();
    }

    public function test_the_push_leaves_encrypted_and_is_marked_sent(): void
    {
        $sent = [];
        $result = $this->channel([new Response(201)], $sent)->test($this->owner, $this->config);

        $this->assertTrue($result->ok(), '⛔ পুশ সেবা নিয়েছে, তবু পাঠানো হয়নি: '.(string) $result->error);
        $this->assertCount(1, $sent);
        $request = $sent[0]['request'];
        $this->assertSame('fcm.googleapis.com', $request->getUri()->getHost());
        $this->assertSame('aes128gcm', $request->getHeaderLine('Content-Encoding'));
        $this->assertStringNotContainsString((string) __('core.notify.channel_test_title'), (string) $request->getBody(), '⛔ লেখাটা খোলা গেছে।');
        $this->assertNotNull(NotificationSubscription::query()->firstOrFail()->last_used_at);
    }

    public function test_a_browser_that_left_is_revoked(): void
    {
        $sent = [];
        $result = $this->channel([new Response(410)], $sent)->test($this->owner, $this->config);

        $this->assertFalse($result->ok());
        $this->assertNotNull(NotificationSubscription::query()->firstOrFail()->revoked_at, '⛔ ব্রাউজার আর নেই, তবু সাবস্ক্রিপশন চালু।');
    }

    public function test_the_channel_the_app_makes_builds_its_own_client(): void
    {
        // ⓘ সাবস্ক্রিপশন ছাড়া মানুষ — নেটে যায় না, কেবল দেখা যে কনটেইনার মাধ্যমটা বানাতে পারে
        $nobody = User::factory()->create();
        $result = app(WebPushChannel::class)->test($nobody, $this->config);

        $this->assertStringContainsString('no browser subscription', (string) $result->error);
    }

    /**
     * @param  list<Response>  $answers
     * @param  array<int, mixed>  $sent
     */
    private function channel(array $answers, array &$sent): WebPushChannel
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($sent));

        return new WebPushChannel(new Client(['handler' => $stack]));
    }
}
