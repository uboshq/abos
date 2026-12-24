<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Licence\LicenceReader;
use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\PhoneModules;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⭐ "শুধু সেলস ইন্টেলিজেন্স" সংস্করণ — পরিকল্পনা §১১ ধাপ ১ (মালিক, ২৮ নভেম্বর ২০২৬); নমুনা v4: "লাইসেন্সে শুধু সেলস ইন্টেলিজেন্স
 * নিলে অ্যাপে শুধু এই অংশ দেখায়" (৫ ডিসেম্বর ২০২৬)।
 *
 * দাবি:
 * - কাগজে যে মডিউল নেই, তা মেনুতে নেই, ঠিকানায় খোলে না, ফোনেও নেই — কোম্পানির সুইচ চালু থাকলেও।
 * - কাগজের মডিউল আর অপরিহার্য প্রশাসন খোলা।
 * - পুরনো কাগজ (সংস্করণ লেখা নেই) = পুরো ABOS; তালা ঘুমিয়ে থাকলে কিছুই বদলায় না।
 * - অজানা সংস্করণ "সব" নয় — আর কাগজ বানানোর সময়ই থামে।
 */
final class TheSalesIntelOnlyLicenceOpensOnlyItsOwnPartTest extends TestCase
{
    use RefreshDatabase;

    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        config(['abos.licence.public_key' => base64_encode(sodium_crypto_sign_publickey($pair))]);

        $settings = app(SettingsService::class);
        foreach (['sales', 'sales_intel'] as $code) {
            $settings->set(PhoneModules::key($code), true);
        }
    }

    protected function tearDown(): void
    {
        File::delete(storage_path('app/'.LicenceReader::PATH));

        parent::tearDown();
    }

    public function test_the_sales_intel_edition_closes_every_other_module_on_the_web_and_the_phone(): void
    {
        config(['abos.licence.enforced' => true]);
        $this->writeLicence(['edition' => 'sales_intel']);

        $this->assertFalse($this->menuShows('sales'), 'বিক্রি মেনুতে রয়ে গেল');
        $this->assertFalse($this->menuShows('accounts'));
        $this->assertTrue($this->menuShows('sales_intel'));
        $this->assertTrue($this->menuShows('approval'), 'এন্ট্রির অনুমোদন বন্ধ হয়ে গেল');
        $this->assertTrue($this->menuShows('system_admin'), '⛔ প্রশাসন বন্ধ — লাইসেন্স বদলানোর পথও বন্ধ');

        $door = app(RefuseSwitchedOffScreens::class);
        $this->assertTrue($door->refuses('sales.pos.index'), 'বিক্রির ঠিকানা খুলে গেল');
        $this->assertTrue($door->refuses('sales.pos.open'), 'কাউন্টার খোলার ঠিকানা খুলে গেল');
        $this->assertFalse($door->refuses('sales_intel.distributors.index'));

        $phone = app(PhoneModules::class);
        $this->assertFalse($phone->isOn('sales'), 'ফোনে বিক্রি রয়ে গেল');
        $this->assertTrue($phone->isOn('sales_intel'));
        $this->assertNotContains('sales', $phone->onCodes());

        // ⓘ ঠিকানা দিয়েও — দরজা ৪০৪ দেয়, পর্দা খোলে না
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->get(route('sales.pos.index'))->assertNotFound();
        // ⭐ এক কাউন্টার (২৪ ডিসেম্বর ২০২৬) — আসল দরজা `counter=1`, আর শিফট খোলার পাতা; দুটোই বন্ধ
        $this->actingAs($owner)->get(route('sales.pos.index', ['counter' => 1]))->assertNotFound();
        $this->actingAs($owner)->get(route('sales.pos.open', ['counter' => 1]))->assertNotFound();
    }

    public function test_an_old_paper_without_an_edition_is_the_full_abos_and_a_sleeping_lock_changes_nothing(): void
    {
        config(['abos.licence.enforced' => true]);
        $this->writeLicence([]);
        $this->assertTrue($this->menuShows('sales'));
        $this->assertTrue(app(PhoneModules::class)->isOn('sales'));

        $this->writeLicence(['edition' => 'sales_intel']);
        $this->assertTrue(app(RefuseSwitchedOffScreens::class)->refuses('sales.invoice.index'), 'জাগা তালাও চালানের দরজা খোলা রাখল');
        config(['abos.licence.enforced' => false]);
        $this->assertTrue($this->menuShows('sales'), 'ঘুমন্ত তালা মডিউল বন্ধ করল');
        // ⓘ চালানের তালিকা — নিজের কোনো সুইচ নেই। POS নয়: sales.screen_pos নিজেই ডিফল্ট বন্ধ, তাই তালা ছাড়াও দরজা তাকে আটকায় (Mac, ৮ ডিসেম্বর ২০২৬)
        $this->assertFalse(app(RefuseSwitchedOffScreens::class)->refuses('sales.invoice.index'), 'ঘুমন্ত তালা দরজা বন্ধ করল');
    }

    public function test_a_paper_may_name_its_modules_and_an_unknown_edition_opens_nothing(): void
    {
        config(['abos.licence.enforced' => true]);
        $this->writeLicence(['modules' => ['sales_intel', 'inventory']]);
        $this->assertTrue($this->menuShows('inventory'));
        $this->assertFalse($this->menuShows('sales'));

        $this->writeLicence(['edition' => 'everything']);
        $this->assertFalse(app(LicensedModules::class)->covers('sales'), '⛔ বানান-ভুলের সংস্করণে পুরো ABOS খুলে গেল');
        $this->assertTrue(app(LicensedModules::class)->covers('system_admin', true));

        $this->assertSame(1, Artisan::call('abos:issue-licence', [
            '--buyer' => 'ক', '--issued-to' => 'x', '--expires' => '2027-12-31', '--edition' => 'everything',
        ]), 'অজানা সংস্করণে কাগজ বানানো গেল');
    }

    private function menuShows(string $code): bool
    {
        $module = app(ModuleRegistry::class)->get($code);
        $this->assertNotNull($module, $code);

        return app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module);
    }

    /** @param  array<string, mixed>  $extra */
    private function writeLicence(array $extra): void
    {
        $claims = json_encode($extra + ['buyer' => 'পরীক্ষার ক্রেতা', 'issued_to' => 'test.abos', 'companies' => 0],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        File::put(storage_path('app/'.LicenceReader::PATH), json_encode([
            'claims' => $claims,
            'signature' => base64_encode(sodium_crypto_sign_detached((string) $claims, $this->secretKey)),
        ]));

        app(LicenceReader::class)->forget();
    }
}
