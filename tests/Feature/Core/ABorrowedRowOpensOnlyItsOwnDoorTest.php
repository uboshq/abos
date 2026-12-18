<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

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
use Tests\TestCase;

/**
 * ⭐ ধার দেওয়া দরজা — শুধু কমার্স বা শুধু CRM সংস্করণ (মালিক, ১৬ ডিসেম্বর ২০২৬)।
 *
 * কমার্স কিনলে অন্য মডিউলের কিছু পর্দা কমার্সের মেনুতে অতিথি সারি হয়ে আসে, অথচ সেই মডিউল লাইসেন্সে থাকে না।
 * আগে মেনু সারিটা দেখাত আর দরজা ৪০৪ দিত।
 *
 * এখানে Managio-র রিটেইল ম্যানেজমেন্টকে নমুনা ধরা হয়েছে। লাইসেন্সে শুধু 'pos' থাকলে:
 * - গ্রাহকের তালিকা (অতিথি সারি) খোলে;
 * - গ্রাহক মডিউলের বাকি পর্দা বন্ধ থাকে;
 * - ধার-নেওয়া মডিউলটা বন্ধ করলে ধারও বন্ধ হয়।
 */
final class ABorrowedRowOpensOnlyItsOwnDoorTest extends TestCase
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
    }

    protected function tearDown(): void
    {
        File::delete(storage_path('app/'.LicenceReader::PATH));

        parent::tearDown();
    }

    public function test_a_guest_row_opens_its_own_door_and_no_other(): void
    {
        config(['abos.edition' => 'managio', 'abos.licence.enforced' => true]);
        $this->writeLicence(['modules' => ['pos']]);
        $door = $this->door();

        // ⓘ ১৬ ডিসেম্বর ২০২৬ (64646f794, মালিক): গ্রাহকের তালিকা রিটেইল ম্যানেজমেন্ট ছেড়ে নিজের মডিউলে গেছে — ধারের সারি এখন
        //   "বাকিতে বিক্রি" (গ্রাহকের পাওনার বয়স, `'from' => 'customer'`); তালিকাটা ধারের বাইরে, তাই বন্ধ (fc20)
        $this->assertFalse($door->refuses('customer.report.show', ['slug' => 'ageing']), 'রিটেইল ম্যানেজমেন্টের বাকিতে-বিক্রির সারি ৪০৪ দিল');
        $this->assertTrue($door->refuses('customer.index'), '⛔ ধারের বাইরে গ্রাহকের তালিকাও খুলে গেল');
        $this->assertTrue($door->refuses('customer.binding.index'), '⛔ ধারের বাইরে গ্রাহক মডিউলের পর্দাও খুলে গেল');
        $this->assertTrue($door->refuses('sales.invoice.index'), '⛔ লাইসেন্সের বাইরে বিক্রির পর্দা খুলে গেল');
    }

    public function test_the_loan_closes_when_the_borrower_is_switched_off_or_not_licensed(): void
    {
        config(['abos.edition' => 'managio', 'abos.licence.enforced' => true]);
        $this->writeLicence(['modules' => ['pos']]);
        app(SettingsService::class)->set(app(MenuSwitches::class)->forModule('pos'), false);
        $this->assertTrue($this->door()->refuses('customer.report.show', ['slug' => 'ageing']), '⛔ বন্ধ মডিউলের ধার খোলা রইল');

        app(SettingsService::class)->set(app(MenuSwitches::class)->forModule('pos'), true);
        $this->writeLicence(['modules' => ['sales_intel']]);
        $this->assertTrue($this->door()->refuses('customer.report.show', ['slug' => 'ageing']), '⛔ লাইসেন্সে না থাকা মডিউলের ধারে দরজা খুলল');
    }

    public function test_the_full_licence_answers_as_before(): void
    {
        config(['abos.edition' => 'managio', 'abos.licence.enforced' => true]);
        $this->writeLicence([]);

        $this->assertFalse($this->door()->refuses('customer.binding.index'));
    }

    /** ⓘ সংস্করণ বদলালে মেনু বদলায়, তাই রেজিস্ট্রি নতুন করে পড়া হয়। */
    private function door(): RefuseSwitchedOffScreens
    {
        return new RefuseSwitchedOffScreens(
            new ModuleRegistry(app_path('Modules'), 'App\\Modules'),
            app(SettingsService::class),
            app(MenuSwitches::class),
        );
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
