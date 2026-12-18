<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Customer;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Support\PartyKinds;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্রাহক আর সরবরাহকারী নিজের মেনুতে, ধরন ধরে তালিকা — মালিক, ১৬ ডিসেম্বর ২০২৬ ([[PartyKinds]])।
 *
 * - গ্রাহক › B2C (সাধারণ গ্রাহক) / B2B (প্রাতিষ্ঠানিক গ্রাহক, পাইকারি ক্রেতা, খুচরা বিক্রেতা, পাইকারি বিক্রেতা, পরিবেশক)
 * - সরবরাহকারী › প্রিন্সিপাল, সরাসরি সরবরাহকারী, ব্যক্তি বিক্রেতা, সেবাদাতা, পরিবহনকারী
 * - কোম্পানিতে বন্ধ ধরনের সারি মেনুতে নেই; তালিকা একটাই, `?kind=` ছাঁকনিতে
 * - নতুন কোম্পানির ডিফল্ট ব্যবসার ধরন মেনে; ডিফল্ট প্রতিটা দিকে আলাদা
 */
final class TheCustomersAndSuppliersAreListedByKindTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        app()->setLocale('bn');
        $this->actingAs($this->owner);
        PartyKinds::forget();
    }

    public function test_every_kind_has_its_name_and_group(): void
    {
        foreach (PartyKinds::CUSTOMER as $code => [$en, $bn, $segment]) {
            $type = PartyType::query()->where('code', $code)->first();
            $this->assertNotNull($type, "⛔ গ্রাহকের ধরন {$code} নেই");
            $this->assertSame([$en, $bn, $segment, PartyType::CUSTOMER], [$type->name_en, $type->name_bn, $type->segment, $type->applies_to]);
        }
        foreach (PartyKinds::SUPPLIER as $code => [$en, $bn]) {
            $type = PartyType::query()->where('code', $code)->first();
            $this->assertNotNull($type, "⛔ সরবরাহকারীর ধরন {$code} নেই");
            $this->assertSame([$en, $bn, PartyType::SUPPLIER], [$type->name_en, $type->name_bn, $type->applies_to]);
        }
        $this->assertSame(0, PartyType::query()->where('name_bn', 'ভোক্তা')->count(), '⛔ পর্দায় এখনো "ভোক্তা"');
    }

    public function test_the_menu_lists_each_switched_on_kind_and_hides_a_switched_off_one(): void
    {
        $urls = $this->urls('customer');
        foreach (array_keys(PartyKinds::CUSTOMER) as $code) {
            $this->assertContains(route('customer.index', ['kind' => $code]), $urls, "⛔ গ্রাহক › {$code}-এর তালিকা মেনুতে নেই");
        }
        $supplierUrls = $this->urls('supplier');
        $this->assertContains(route('supplier.index', ['kind' => 'VENDOR']), $supplierUrls);
        foreach (['GENERAL', 'INDIV', 'SERVICE', 'TRANSPORT'] as $code) {
            $this->assertContains(route('supplier.service.index', ['kind' => $code]), $supplierUrls, "⛔ সরবরাহকারী › {$code}-এর তালিকা মেনুতে নেই");
        }

        PartyType::query()->where('code', 'CORP')->firstOrFail()->forceFill(['is_active' => false])->save();
        $this->assertNotContains(route('customer.index', ['kind' => 'CORP']), $this->urls('customer'), '⛔ বন্ধ ধরনের সারি মেনুতে রয়ে গেল');
        $this->assertContains(route('customer.index', ['kind' => 'DISTRIB']), $this->urls('customer'));
    }

    public function test_the_kind_filter_keeps_only_that_kinds_customers(): void
    {
        [$first, $second] = Customer::query()->orderBy('id')->take(2)->get()->all();
        $consumer = PartyType::query()->where('code', 'CONSUMER')->firstOrFail();
        $distributor = PartyType::query()->where('code', 'DISTRIB')->firstOrFail();
        $first->forceFill(['party_type_id' => $consumer->id])->save();
        $second->forceFill(['party_type_id' => $distributor->id])->save();

        $html = (string) $this->get(route('customer.index', ['kind' => 'CONSUMER']))->assertOk()->getContent();
        $this->assertStringContainsString(e($first->name()), $html, '⛔ সাধারণ গ্রাহকের তালিকায় তার গ্রাহক নেই');
        $this->assertStringNotContainsString(e($second->name()), $html, '⛔ সাধারণ গ্রাহকের তালিকায় পরিবেশক');

        $this->get(route('supplier.index', ['kind' => 'VENDOR']))->assertOk();
        $this->get(route('supplier.service.index', ['kind' => 'TRANSPORT']))->assertOk();
    }

    public function test_a_new_company_gets_the_defaults_of_its_business_type(): void
    {
        PartyKinds::presetFor($this->company, 'gadget_shop');
        $this->assertDefaults('CONSUMER', 'GENERAL');

        PartyKinds::presetFor($this->company, 'distributor');
        $this->assertDefaults('DISTRIB', 'VENDOR');
    }

    public function test_the_default_is_kept_per_side(): void
    {
        PartyType::query()->where('code', 'GENERAL')->firstOrFail()->makeDefault();
        PartyType::query()->where('code', 'CONSUMER')->firstOrFail()->makeDefault();

        $this->assertSame(['CONSUMER', 'GENERAL'], PartyType::query()->where('is_default', true)->orderBy('code')->pluck('code')->all(),
            '⛔ একদিকের ডিফল্ট বসালে অন্যদিকেরটা উঠে গেল');
    }

    private function assertDefaults(string $customer, string $supplier): void
    {
        $this->assertSame([$customer, $supplier], PartyType::query()->where('is_default', true)->orderByRaw('applies_to = ?', [PartyType::SUPPLIER])->pluck('code')->all());

        $on = PartyType::query()->whereIn('code', [...array_keys(PartyKinds::CUSTOMER), ...array_keys(PartyKinds::SUPPLIER)])->where('is_active', true)->orderBy('code')->pluck('code')->all();
        $expected = [$customer, $supplier];
        sort($expected);
        $this->assertSame($expected, $on, '⛔ নতুন কোম্পানিতে ডিফল্ট ছাড়া অন্য ধরনও চালু');
    }

    /** @return list<string> */
    private function urls(string $module): array
    {
        $entry = collect(app(MenuBuilder::class)->forUser($this->owner->fresh()))->firstWhere('code', $module);
        $this->assertNotNull($entry, "⛔ মেনুতে {$module} নেই");

        // ⓘ ১৬ ডিসেম্বর ২০২৬ থেকে দুই মডিউলের মেনুতে থাকা পাতার ঠিকানায় `_via=<মডিউল>` বসে ([[MenuBuilder::keepTheHost()]]; গ্রাহকের
        //   তালিকা বিক্রয়ের মেনুতেও) — তুলনার আগে কেবল ঐ একটা প্যারামিটার বাদ, আর কিছু নয়
        return collect($entry['groups'])->flatten(1)->pluck('url')->filter()
            ->map(fn (string $url): string => (string) preg_replace('/[?&]_via=[a-z_]+$/', '', $url))->values()->all();
    }
}
