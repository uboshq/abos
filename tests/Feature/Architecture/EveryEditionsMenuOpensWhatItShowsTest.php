<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Licence\LicenceReader;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ প্রতিটা সংস্করণে মেনু যা দেখায়, দরজা তা খোলে (মালিক, ১৬ ডিসেম্বর ২০২৬: "শুধু কমার্স চালু রেখে প্রতিটা সারি খোলে
 * কিনা দেখা, আর কোনো পর্দা থেকে বন্ধ মডিউলের ঠিকানায় যাওয়া যায় না")।
 *
 * ⓘ config-এর প্রতিটা সংস্করণ ধরে লাইসেন্স লেখা হয়, তারপর মেনুর প্রতিটা দেখানো সারির রুট দরজায় জিজ্ঞেস করা হয়।
 * ⛔ সারি দেখায় অথচ দরজা ৪০৪ দেয় — দুই উত্তর; আর লাইসেন্সের বাইরের মডিউলের রুট দেখায় অথচ সেটা কারো ধার নয় — ফাঁক।
 * ⓘ নতুন সংস্করণ যোগ হলে এই টেস্ট নিজেই সেটা ধরে, আলাদা করে লিখতে হয় না।
 */
final class EveryEditionsMenuOpensWhatItShowsTest extends TestCase
{
    use RefreshDatabase;

    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        // ⓘ কমার্স ডিফল্টে বন্ধ (CO, 16 Dec 2026) — চালু না করলে তার ধার-নেওয়া সারি এই টেস্টে কখনো পরখ হত না
        app(SettingsService::class)->set('commerce.enabled', true);

        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        config(['abos.licence.public_key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'abos.licence.enforced' => true]);
    }

    protected function tearDown(): void
    {
        File::delete(storage_path('app/'.LicenceReader::PATH));

        parent::tearDown();
    }

    public function test_every_shown_row_of_every_edition_opens_and_nothing_outside_it_is_shown(): void
    {
        $registry = app(ModuleRegistry::class);
        $switches = app(MenuSwitches::class);
        $settings = app(SettingsService::class);
        $door = app(RefuseSwitchedOffScreens::class);
        $editions = array_filter((array) config('abos.licence.editions'), fn ($modules) => $modules !== null);
        $this->assertArrayHasKey('commerce', $editions, 'শুধু কমার্স সংস্করণ নেই');

        foreach ($editions as $edition => $modules) {
            $this->writeLicence(['edition' => $edition]);
            $shown = 0;

            foreach ($registry->all() as $module) {
                if (! $switches->moduleIsOn($settings, $module)) {
                    continue;
                }

                foreach ($module->menu as $group => $rows) {
                    foreach ($rows as $row) {
                        $route = (string) ($row['route'] ?? '');
                        if ($route === '' || ! Route::has($route) || ! $switches->itemIsOn($settings, $module, (string) $group, $row)) {
                            continue;
                        }
                        $shown++;

                        $this->assertFalse($door->refuses($route, (array) ($row['route_params'] ?? [])),
                            "{$edition}: {$module->code}-এর মেনুর সারি {$route} দেখায়, কিন্তু দরজা বন্ধ");

                        $owner = strtok($route, '.');
                        $this->assertTrue($module->essential || in_array($owner, $modules, true) || ($row['from'] ?? null) === $owner
                            || $registry->get((string) $owner) === null,
                            "⛔ {$edition}: লাইসেন্সের বাইরের {$owner}-এর পর্দা {$route} মেনুতে, অথচ ধারের সারি নয়");
                    }
                }
            }

            $this->assertGreaterThan(0, $shown, "{$edition}: মেনু একদম খালি");
        }
    }

    /**
     * ⓘ ধার-নেওয়া সারির `opens` — প্রতিটা নাম সত্যিকারের অন্তত একটা রুট ধরে; নইলে টাইপোটা নীরবে দরজা বন্ধ রাখত
     *    (16 Dec 2026, কমার্সের মেনু: পণ্যের তালিকা খোলে কিন্তু "নতুন পণ্য" আটকে যেত)।
     */
    public function test_every_door_a_borrowed_row_says_it_opens_is_a_real_route(): void
    {
        $names = array_keys(Route::getRoutes()->getRoutesByName());
        $checked = 0;

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $rows) {
                foreach ($rows as $row) {
                    foreach ((array) ($row['opens'] ?? []) as $pattern) {
                        $checked++;
                        $this->assertNotSame([], array_values(array_filter($names, fn (string $n) => \Illuminate\Support\Str::is($pattern, $n))),
                            "⛔ {$module->code}: '{$row['route']}' সারির opens '{$pattern}' কোনো রুট ধরে না");
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $checked, 'কোনো opens-ই নেই — কমার্সের মেনু কি বদলেছে?');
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
