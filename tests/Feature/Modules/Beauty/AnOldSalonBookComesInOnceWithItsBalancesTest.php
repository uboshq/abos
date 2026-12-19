<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Models\LedgerEntry;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Imports\GuestImporter;
use App\Modules\Beauty\Imports\PackageBalanceImporter;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Pos\Imports\GiftCardOpeningImporter;
use App\Modules\Pos\Models\GiftCard;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ পুরনো সেলুনের খাতা আমদানি (পরিকল্পনা §৭-১৮; CO, ১৯ ডিসেম্বর ২০২৬) — Core-এর ইমপোর্টে, আগে দেখা আর ভুল সারির তালিকা:
 *
 * - অতিথি: প্রোফাইল, নিজের শাখা, জন্মদিন, অ্যালার্জি, SMS-সম্মতি (উৎস import); একই ফোন দ্বিতীয়বার নয় (এক মানুষ, এক প্রোফাইল);
 *   অ্যালার্জির ঘর গোপন চাবি ছাড়া থামে।
 * - প্যাকেজের বাকি: সেশন আর ভ্যাট বাদে নিট টাকা; খাতায় OB — ক্রেডিট ২১৫৭ / ডেবিট খোলা মূলধন; সব বা কিছুই না; একই ফাইল আবার
 *   দিলে কিছুই বসে না; সেশন নিলে নতুন ভ্যাট নয়, কেবল নিট আয়ে।
 * - গিফট কার্ড: পুরনো নম্বর আর পুরো মূল্য; ক্রেডিট ২১৫১ / ডেবিট খোলা মূলধন; একই ফাইল দুবার — একবারই।
 */
final class AnOldSalonBookComesInOnceWithItsBalancesTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        // ⓘ বন্ধ মডিউলের ইমপোর্ট লগইন করা মানুষের তালিকায় আসে না ([[ImportRunner::available()]]) — বিউটি চালু
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        foreach (['beauty.package.import', 'pos.gift_card.import', 'customer.create', 'beauty.view', 'beauty.consent.view_sensitive', 'beauty.appointment.update'] as $key) {
            Permission::findOrCreate($key, 'web');
            $owner->givePermissionTo($key);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($owner->fresh());

        $product = Product::query()->create([
            'code' => 'BW-FACIAL-IMP', 'name_en' => 'Facial IMP', 'is_service' => true, 'sale_price' => '1200',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true,
        ]);
        $this->service = Service::query()->forceCreate([
            'company_id' => $company->id, 'code' => 'FACIAL-IMP', 'name_en' => 'Facial IMP', 'duration_min' => 60, 'price' => '1200',
            'product_id' => $product->id,
        ]);
    }

    private function csv(string $body): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'abos-bw-import').'.csv';
        file_put_contents($path, $body);

        return new UploadedFile($path, 'import.csv', 'text/csv', null, true);
    }

    private function owed(string $code): string
    {
        $id = StandardChart::accountFor($code)->id;

        return bcsub((string) LedgerEntry::query()->where('account_id', $id)->sum('credit'), (string) LedgerEntry::query()->where('account_id', $id)->sum('debit'), 2);
    }

    public function test_guests_come_in_with_their_profile_and_a_phone_comes_in_once(): void
    {
        $runner = app(ImportRunner::class);
        $this->assertSame(GuestImporter::class, $runner->available()['beauty_guests'] ?? null);
        $file = "name,phone,email,birth_date,branch_code,preferences,allergies,sms_ok\n"
            ."Nadia Rahman,01712345671,nadia@example.com,14/02/1994,,Quiet chair,Henna,yes\n"
            ."Bad Date,01712345672,,31/02/1994,,,,\n";

        $checked = $runner->check('beauty_guests', $this->csv($file));
        $this->assertSame(1, $checked['ok']);
        $this->assertSame(1, $checked['bad'], 'a 31 February is shown before anything is written');

        $done = $runner->run('beauty_guests', $this->csv($file));
        $this->assertSame(1, $done['imported']);
        $nadia = Customer::query()->withoutGlobalScopes()->where('phone', '01712345671')->sole();
        $this->assertSame($this->branch, (int) $nadia->home_branch_id);
        $this->assertSame('1994-02-14', CarbonImmutable::parse($nadia->birth_date)->toDateString());
        $profile = CustomerProfile::query()->where('customer_id', $nadia->id)->sole();
        $this->assertSame('Henna', $profile->allergies);
        $this->assertSame('Quiet chair', $profile->preferences);
        $this->assertSame(ProfileConsent::IMPORT, ProfileConsent::query()->where('customer_id', $nadia->id)->value('source'));

        $again = $runner->run('beauty_guests', $this->csv($file));
        $this->assertSame(0, $again['imported'], 'the same file twice makes no second profile');
        $this->assertSame(1, Customer::query()->withoutGlobalScopes()->where('phone', '01712345671')->count());
    }

    public function test_allergies_need_the_private_key(): void
    {
        $clerk = User::factory()->create(['current_company_id' => (int) CompanyContext::id()]);
        $clerk->companies()->attach((int) CompanyContext::id(), ['is_active' => true]);
        foreach (['customer.create', 'beauty.view'] as $key) {
            $clerk->givePermissionTo($key);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($clerk->fresh());

        $errors = app(GuestImporter::class)->check(['name' => 'Rima', 'phone' => '01712345679', 'email' => '', 'birth_date' => '',
            'branch_code' => '', 'preferences' => '', 'allergies' => 'Latex', 'sms_ok' => '']);
        $this->assertContains(__('beauty::import.err.sensitive'), $errors);
    }

    public function test_package_balances_open_the_liability_once_and_a_session_adds_no_new_vat(): void
    {
        $guest = Customer::query()->orderBy('id')->firstOrFail();
        $guest->forceFill(['phone' => '01799900011'])->save();
        PackagePlan::query()->create(['name_en' => 'Facial x5 IMP', 'price' => '5000', 'lines' => [(string) $this->service->id => 5]]);
        $runner = app(ImportRunner::class);
        $this->assertSame(PackageBalanceImporter::class, $runner->available()['beauty_packages'] ?? null);

        $owedBefore = $this->owed(StandardChart::SERVICE_PACKAGES);
        $vatBefore = $this->owed(StandardChart::VAT_PAYABLE);
        $file = "ref,phone,plan,sessions_left,value_left_ex_vat,expires_on,branch_code\n"
            ."OLD-77,01799900011,Facial x5 IMP,3,3000,".CarbonImmutable::today()->addMonths(6)->format('d/m/Y').",\n";

        $done = $runner->run('beauty_packages', $this->csv($file));
        $this->assertSame(1, $done['imported'], json_encode($done));
        $package = Package::query()->where('import_ref', 'OLD-77')->sole();
        $this->assertSame(3, (int) $package->units_left);
        $this->assertSame('3000.00', bcadd((string) $package->price, '0', 2));
        $this->assertSame(bcadd($owedBefore, '3000', 2), $this->owed(StandardChart::SERVICE_PACKAGES), 'the old balance is owed on 2157');
        $this->assertTrue(LedgerEntry::query()->where('source_type', 'beauty_package:opening')->where('source_id', $package->id)->where('debit', '>', 0)->exists());

        $again = $runner->run('beauty_packages', $this->csv($file));
        $this->assertSame(0, $again['imported'], 'the same file twice books nothing twice');
        $this->assertSame(bcadd($owedBefore, '3000', 2), $this->owed(StandardChart::SERVICE_PACKAGES));

        /* ⛔ সব বা কিছুই না — একটা ভুল সারি থাকলে ঠিক সারিটাও বসে না */
        $mixed = "ref,phone,plan,sessions_left,value_left_ex_vat,expires_on,branch_code\n"
            ."OLD-78,01799900011,Facial x5 IMP,2,2000,,\n"
            ."OLD-79,01799900011,No Such Plan,2,2000,,\n";
        $this->assertSame(0, $runner->run('beauty_packages', $this->csv($mixed))['imported']);
        $this->assertFalse(Package::query()->where('import_ref', 'OLD-78')->exists());

        /* ⛔ ভ্যাট পুরনো দোকানে দেওয়া — সেশন নিলে কেবল নিট আয়, ভ্যাটের খাত নড়ে না */
        app(PrepaidEngine::class)->use(Holding::PACKAGE, (int) $package->id, (int) $guest->id, $this->branch, (int) $this->service->id, 'imp-use-1');
        $this->assertSame(bcadd($owedBefore, '2000', 2), $this->owed(StandardChart::SERVICE_PACKAGES), 'one session = 3000 / 3');
        $this->assertSame($vatBefore, $this->owed(StandardChart::VAT_PAYABLE), 'no new VAT on an imported package');
    }

    public function test_gift_cards_keep_their_number_and_full_value_and_come_in_once(): void
    {
        $runner = app(ImportRunner::class);
        $this->assertSame(GiftCardOpeningImporter::class, $runner->available()['pos_gift_cards'] ?? null);
        $owedBefore = $this->owed(StandardChart::GIFT_CARD_LIABILITY);
        $file = "code,balance,phone,expires_on,branch_code\nGC-OLD-1001,2500,,,\n";

        $this->assertSame(1, $runner->run('pos_gift_cards', $this->csv($file))['imported']);
        $card = GiftCard::query()->where('code', 'GC-OLD-1001')->sole();
        $this->assertSame('2500.00', bcadd((string) $card->balance, '0', 2));
        $this->assertSame(bcadd($owedBefore, '2500', 2), $this->owed(StandardChart::GIFT_CARD_LIABILITY));

        $this->assertSame(0, $runner->run('pos_gift_cards', $this->csv($file))['imported']);
        $this->assertSame(bcadd($owedBefore, '2500', 2), $this->owed(StandardChart::GIFT_CARD_LIABILITY), 'the same file twice books once');
    }
}
