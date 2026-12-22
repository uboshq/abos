<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Supplier;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * প্রিন্সিপাল আর সরবরাহকারী — মালিক, ৬ অক্টোবর ২০২৬: *"সাপ্লায়ারের নাম ভেন্ডর নিয়ে সমস্যা; ডিপো ব্যবসা, তাই প্রিন্সিপাল …
 * প্রিন্সিপাল শুধু ম্যানুফ্যাকচারারের জন্য রাখো, ডিপোর জন্য; আর সার্ভিস প্রোভাইডারে সাপ্লায়ার নিয়ে যাও"*।
 *
 * দাবি:
 *  · নতুন কোম্পানির ধরনের তালিকায় VENDOR = "Principal / প্রিন্সিপাল", আর GENERAL = "Supplier / সরবরাহকারী"।
 *  · প্রিন্সিপাল মূল সরবরাহকারীর তালিকায়, সাধারণ সরবরাহকারী সেবাদাতার তালিকায় — কেউ দুই জায়গায় নয়।
 *  · নতুন সরবরাহকারীর ফর্মে কেবল প্রিন্সিপাল, সেবাদাতার ফর্মে সাধারণ সরবরাহকারী (প্রিন্সিপাল নয়)।
 */
final class APrincipalIsTheFactoryAndASupplierIsAServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app()->setLocale('bn');
        // ⓘ ধরন এখন কোম্পানির ব্যবসার ধরন মেনে চালু হয় (e75fe8221) — এখানে প্রিন্সিপালের পাতা দেখা, তাই প্রিন্সিপাল চালু রাখা
        PartyType::query()->where('code', Supplier::VENDOR_CODE)->update(['is_active' => true]);
        \App\Modules\MasterData\Support\PartyKinds::forget();
    }

    public function test_a_principal_sits_in_the_main_list_and_a_plain_supplier_with_the_services(): void
    {
        $principal = PartyType::query()->where('code', Supplier::VENDOR_CODE)->firstOrFail();
        $general = PartyType::query()->where('code', 'GENERAL')->first();

        $this->assertSame(['Principal', 'প্রিন্সিপাল'], [$principal->name_en, $principal->name_bn], '⛔ VENDOR এখনো "Vendor" নামে।');
        $this->assertNotNull($general, '⛔ সাধারণ সরবরাহকারীর ধরন নেই।');
        // ⓘ মালিক ১৬ ডিসেম্বর: দোকানের ডিফল্ট সরবরাহকারীর নাম "সরাসরি সরবরাহকারী" (fe/party-menus)
        $this->assertSame(['Direct Supplier', 'সরাসরি সরবরাহকারী', PartyType::SUPPLIER], [$general->name_en, $general->name_bn, $general->applies_to]);

        $factory = Supplier::query()->create(['code' => 'PRN-T1', 'name_en' => 'Factory One', 'party_type_id' => $principal->id, 'is_active' => true]);
        $shop = Supplier::query()->create(['code' => 'GEN-T1', 'name_en' => 'Packet Shop', 'party_type_id' => $general->id, 'is_active' => true]);

        $this->assertTrue(Supplier::query()->onlySuppliers()->whereKey($factory->id)->exists());
        $this->assertFalse(Supplier::query()->onlyServiceProviders()->whereKey($factory->id)->exists());
        $this->assertTrue(Supplier::query()->onlyServiceProviders()->whereKey($shop->id)->exists(), '⛔ সাধারণ সরবরাহকারী সেবাদাতার তালিকায় নেই।');
        $this->assertFalse(Supplier::query()->onlySuppliers()->whereKey($shop->id)->exists(), '⛔ সাধারণ সরবরাহকারী প্রিন্সিপালের তালিকায়।');

        $mainPage = $this->get(route('supplier.create'))->assertOk();
        $main = $mainPage->viewData('partyTypes')->pluck('code')->all();
        // ⓘ owner, 20 Dec 2026: the manufacturer is a goods supplier too, so it sits next to the principal
        $this->assertSame([Supplier::MANUFACTURER_CODE, Supplier::VENDOR_CODE], $main, '⛔ the principal form offers a kind that is not a goods supplier');
        // ⓘ মালিক, ৬ অক্টোবর ২০২৬ (ছবিতে দাগ): মূল তালিকার মেনু, শিরোনাম আর নামের ঘর — "প্রিন্সিপাল"
        // ⓘ মালিক, ১৬ ডিসেম্বর ২০২৬ (66f20f634): মেনুর "প্রিন্সিপাল তালিকা" এখন ধরনের সারি "প্রিন্সিপাল" (supplier.index?kind=VENDOR) (fc20)
        $mainPage->assertSee('নতুন প্রিন্সিপাল')->assertSee('প্রিন্সিপালের নাম (ইংরেজি)')
            ->assertSee(e(route('supplier.index', ['kind' => Supplier::VENDOR_CODE])), false)
            ->assertDontSee('সরবরাহকারীর নাম (ইংরেজি)');

        $servicePage = $this->get(route('supplier.create', ['kind' => 'service']))->assertOk();
        $services = $servicePage->viewData('partyTypes')->pluck('code')->all();
        $this->assertContains('GENERAL', $services, '⛔ সেবাদাতার ফর্মে সাধারণ সরবরাহকারী নেই।');
        $this->assertNotContains(Supplier::VENDOR_CODE, $services);
        $servicePage->assertSee('সরবরাহকারীর নাম (ইংরেজি)')->assertDontSee('প্রিন্সিপালের নাম (ইংরেজি)');
    }
}
