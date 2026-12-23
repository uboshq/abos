<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Core\Services\PhoneModules;
use App\Http\Controllers\Api\AuthController;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ⭐ ERP-র সব মডিউল ফোনে, আর একই কোডের দুই অ্যাপ — ABOS আর Managio (মালিক, ২০ ডিসেম্বর ২০২৬; CO-র কাজ fe/app-all, ধাপ ক)।
 *
 * দাবি:
 *  - নতুন মডিউলগুলো (রিটেইল, রেস্তোরাঁ, সার্ভিস, বিউটি, কমার্স, CRM, সরবরাহকারী…) ফোনে ডিফল্টে চালু, কিন্তু নিজের দরজাতেই —
 *    এরা চালু থাকায় কোম্পানির বন্ধ রাখা বিক্রয়/মজুদ/হিসাবের ফোন-দরজা খোলে না।
 *  - মালিকের `/me` মেনুতে কোনো মরা সারি নেই: "শীঘ্রই" ছাড়া প্রতিটা সারির অ্যাপের ভিতরের ওয়েব-পথ আছে।
 *  - `/me` কোম্পানির নাম, লোগো আর সার্ভারের সংস্করণ বলে — অ্যাপ লগইনের পরে নিজের নাম-লোগো দেখায়, দোকান ধরে বিল্ড নয়।
 *  - সংস্করণের দরজা দুই রূপ চেনে: `X-App-Flavor: managio` হলে Managio-র ফাইল, নইলে ABOS-এর, আগের মতো; সর্বনিম্ন বিল্ডও রূপ ধরে।
 */
final class EveryModuleAndBothAppsReachThePhoneTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_ON_THE_PHONE = ['pos', 'restaurant', 'service', 'beauty', 'commerce', 'crm', 'supplier', 'master_data',
        'fixed_assets', 'governance', 'notification', 'sales_intel', 'mail', 'platform', 'backup',
        // ⓘ উৎপাদন — ২২ ডিসেম্বর ২০২৬-এর নতুন মডিউল, একই নিয়মে ফোনে (২৪ ডিসেম্বর ২০২৬)
        'production'];

    private const WRITE = '/api/v1/notifications/read-all';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Sanctum::actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail(), [AuthController::APP]);
    }

    public function test_every_module_is_on_the_phone_by_default_but_opens_only_its_own_doors(): void
    {
        foreach (self::NEW_ON_THE_PHONE as $code) {
            $this->assertContains($code, PhoneModules::ON_BY_DEFAULT, "⛔ {$code} ফোনে ডিফল্টে চালু নয়।");
        }
        // ⓘ নোটিশ আর সেলস ইন্টেলিজেন্সের নিজের ফোন-পর্দা আছে, তারা আগের মতো নির্ভরতা ধরে চলে
        foreach (array_diff(self::NEW_ON_THE_PHONE, ['notification', 'sales_intel']) as $code) {
            $this->assertContains($code, PhoneModules::OWN_DOORS_ONLY, "⛔ {$code} চালু থাকায় অন্য মডিউলের বন্ধ দরজা খুলবে।");
        }
    }

    public function test_the_owners_menu_has_no_dead_row(): void
    {
        $me = $this->getJson('/api/v1/me')->assertOk()->json();

        $this->assertTrue($me['webInsideApp'], 'ডেমোতে অ্যাপের ভিতরের ওয়েব বন্ধ — দাবিটা অন্য কিছু মাপছে।');
        $dead = [];
        foreach ($me['menu'] as $module) {
            foreach ($module['groups'] as $rows) {
                foreach ($rows as $row) {
                    if (! $row['planned'] && $row['web'] === null) {
                        $dead[] = $module['code'].' › '.$row['route'];
                    }
                }
            }
        }

        $this->assertSame([], $dead, '⛔ মরা সারি — ফোনে খোলার পথ নেই: '.implode(', ', $dead));
    }

    public function test_me_names_the_company_its_logo_and_the_edition(): void
    {
        $me = $this->getJson('/api/v1/me')->assertOk()->json();

        $this->assertArrayHasKey('logo_url', $me['company']);
        $this->assertNotSame('', (string) $me['company']['name']);
        $this->assertSame('abos', $me['edition']);

        config(['abos.edition' => 'managio']);
        $this->assertSame('managio', $this->getJson('/api/v1/me')->assertOk()->json('edition'));
        config(['abos.edition' => 'abos']);
    }

    public function test_the_version_door_knows_both_apps(): void
    {
        $this->release('android', code: 60, minimum: 45);
        $this->release('android_managio', code: 7, minimum: 5);

        $this->getJson('/api/v1/app/version')->assertOk()
            ->assertJsonPath('flavor', 'abos')->assertJsonPath('versionCode', 60)->assertJsonPath('url', 'https://erp.example.test/android.apk');
        $this->getJson('/api/v1/app/version', ['X-App-Flavor' => 'managio'])->assertOk()
            ->assertJsonPath('flavor', 'managio')->assertJsonPath('versionCode', 7)->assertJsonPath('url', 'https://erp.example.test/android_managio.apk');
        $this->getJson('/api/v1/app/version?flavor=managio')->assertOk()->assertJsonPath('versionCode', 7);
        // ⓘ অচেনা রূপ মানে ABOS — নতুন নাম দিয়ে কেউ দেয়াল এড়াতে পারে না
        $this->getJson('/api/v1/app/version', ['X-App-Flavor' => 'nexus'])->assertOk()->assertJsonPath('flavor', 'abos');

        // ⭐ Managio না বসানো — তার দরজা 503, ABOS-এরটা আগের মতো
        config(['mobile.android_managio.url' => '']);
        $this->getJson('/api/v1/app/version', ['X-App-Flavor' => 'managio'])->assertStatus(503);
        $this->getJson('/api/v1/app/version')->assertOk();
    }

    public function test_each_app_has_its_own_minimum_build(): void
    {
        $this->release('android', code: 60, minimum: 45);
        $this->release('android_managio', code: 7, minimum: 5);

        // ⓘ Managio-র বিল্ড ৬ — নিজের সর্বনিম্নের (৫) উপরে, ABOS-এর (৪৫) দেয়ালে আটকায় না
        $this->assertNotSame(426, $this->postJson(self::WRITE, [], ['X-App-Code' => '6', 'X-App-Flavor' => 'managio'])->status());
        $this->postJson(self::WRITE, [], ['X-App-Code' => '4', 'X-App-Flavor' => 'managio'])->assertStatus(426)->assertJsonPath('minimumCode', 5);
        // ⓘ রূপ না বললে ABOS — আগের মতো
        $this->postJson(self::WRITE, [], ['X-App-Code' => '6'])->assertStatus(426)->assertJsonPath('minimumCode', 45);
    }

    private function release(string $key, int $code, int $minimum): void
    {
        config(['mobile.'.$key => [
            'version_code' => (string) $code,
            'version_name' => '0.5.'.$code,
            'url' => 'https://erp.example.test/'.$key.'.apk',
            'apk_sha256' => str_repeat('a', 64),
            'size_bytes' => '1000',
            'minimum_code' => (string) $minimum,
            'note' => ['bn' => null, 'en' => null],
        ]]);
    }

    /**
     * ⭐ ফোনের SSO প্রতিটা অ্যাপে নিজের scheme-এ ফেরে — দুটোই ফোনে থাকলেও বাছার জানালা আসে না। অচেনা `app=` হলে ABOS।
     */
    public function test_single_sign_on_returns_to_the_app_that_started_it(): void
    {
        $this->get('/login/app-sso?app=managio&provider=nope')
            ->assertStatus(302)->assertHeader('Location', 'com.ubosbd.managio:/sso?error=bad_request');

        $this->get('/login/app-sso?provider=nope')
            ->assertStatus(302)->assertHeader('Location', 'com.abos.abosmobile:/sso?error=bad_request');

        $this->get('/login/app-sso?app=evil&provider=nope')
            ->assertStatus(302)->assertHeader('Location', 'com.abos.abosmobile:/sso?error=bad_request');
    }
}
