<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Contracts\SalesOffers;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Promotion\Services\BillPointRule;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Promotion\Services\PointsProgram;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ রিওয়ার্ড পয়েন্টের প্রোগ্রাম (CO/মালিক, ২০ ডিসেম্বর ২০২৬; Smile.io / Square Loyalty / Lightspeed-এর মতো):
 *
 *   ⓵ সব নিয়ম শুরুতে বন্ধ — বোনাস, ক্যাম্পেইন, SMS কিছুই নিজে থেকে নয়
 *   ⓶ ক্যাম্পেইনের গুণ কেবল তারিখের ভেতরে
 *   ⓷ প্রথম বিলে স্বাগতম আর রেফারেল বোনাস — একবারই
 *   ⓸ বিল ফেরত হলে ফেরতের ভাগে পয়েন্ট কাটা — একটা ফেরতে একবারই
 *   ⓹ রাতের কাজ: জন্মদিনের বোনাস বছরে একবার, মেয়াদের আগাম SMS দিনে একবার, মেয়াদ ফুরানো পয়েন্ট বন্ধ
 *   ⓺ পয়েন্ট প্রোগ্রামের পাতা খোলে, বসায়; সেটিংসের পাতা ঘরগুলো আর নেয় না
 */
final class ThePointsProgramKeepsItsOwnRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Customer $buyer;

    private Customer $friend;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $settings = app(SettingsService::class);
        $settings->set('promotion.points_auto', true);
        $settings->set('promotion.points_per_amount', 100);

        $walkIn = (int) $settings->get('sales.walkin_customer_id', 0);
        [$this->buyer, $this->friend] = Customer::query()->whereKeyNot($walkIn)->orderBy('id')->take(2)->get()->all();
    }

    public function test_nothing_extra_happens_until_the_owner_sets_it(): void
    {
        $program = app(PointsProgram::class);

        $this->assertSame('1', $program->campaignMultiplier());
        $this->assertSame([], $program->excludedCategories());

        app(SalesOffers::class)->earnBillPoints((int) $this->buyer->id, '5000', '5000', '0', 'sales_invoice', 88001);

        $this->assertSame(1, LoyaltyEntry::query()->where('customer_id', $this->buyer->id)->count(), '⛔ সেটিং ছাড়াই বোনাস বসল');
        $this->assertSame(['expired' => 0, 'birthday' => 0, 'warned' => 0], $program->nightly());
    }

    public function test_a_campaign_multiplies_points_only_between_its_dates(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('promotion.points_campaign_multiplier', 2);
        $settings->set('promotion.points_campaign_from', Carbon::now()->subDay()->toDateString());
        $settings->set('promotion.points_campaign_to', Carbon::now()->addDay()->toDateString());

        $this->assertSame('100', app(BillPointRule::class)->pointsFor('5000', '5000', '0'));

        $settings->set('promotion.points_campaign_to', Carbon::now()->subDay()->toDateString());
        $this->assertSame('50', app(BillPointRule::class)->pointsFor('5000', '5000', '0'), '⛔ শেষ হওয়া ক্যাম্পেইনেও দ্বিগুণ');
    }

    public function test_the_first_bill_brings_the_welcome_and_the_referral_bonus_once(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('promotion.points_join_bonus', 25);
        $settings->set('promotion.points_referral_bonus', 40);
        $this->friend->forceFill(['referred_by_id' => $this->buyer->id])->save();

        $offers = app(SalesOffers::class);
        $ledger = app(LoyaltyLedger::class);

        $offers->earnBillPoints((int) $this->friend->id, '1000', '1000', '0', 'sales_invoice', 88101);
        $offers->earnBillPoints((int) $this->friend->id, '1000', '1000', '0', 'sales_invoice', 88101);
        $offers->earnBillPoints((int) $this->friend->id, '1000', '1000', '0', 'sales_invoice', 88102);

        $this->assertSame(0, bccomp($ledger->balance((int) $this->friend->id), '45', 4), '⛔ ১০ + ১০ + স্বাগতম ২৫ হওয়ার কথা');
        $this->assertSame(0, bccomp($ledger->balance((int) $this->buyer->id), '40', 4), '⛔ রেফারারের বোনাস একবার ৪০');
    }

    public function test_a_return_takes_back_its_share_of_the_bill_points_once(): void
    {
        $offers = app(SalesOffers::class);
        $ledger = app(LoyaltyLedger::class);

        $offers->earnBillPoints((int) $this->buyer->id, '10000', '10000', '0', 'sales_invoice', 88201);
        $this->assertSame(0, bccomp($ledger->balance((int) $this->buyer->id), '100', 4));

        $this->assertSame('30', $offers->takeBackBillPoints((int) $this->buyer->id, '0.3', 'sales_invoice', 88201, 5001));
        $offers->takeBackBillPoints((int) $this->buyer->id, '0.3', 'sales_invoice', 88201, 5001);

        $this->assertSame(0, bccomp($ledger->balance((int) $this->buyer->id), '70', 4), '⛔ একই ফেরতে দুইবার কাটা, বা কাটেইনি');

        // ⓘ বাকিটা আরেকটা ফেরতে — মোট কাটা অর্জনের বেশি নয়
        $offers->takeBackBillPoints((int) $this->buyer->id, '0.7', 'sales_invoice', 88201, 5002);
        $this->assertSame(0, bccomp($ledger->balance((int) $this->buyer->id), '0', 4));
    }

    public function test_the_morning_job_gives_birthdays_once_a_year_and_warns_before_expiry_once_a_day(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('promotion.points_birthday_bonus', 50);
        $settings->set('promotion.points_expiry_warn_days', 7);
        $settings->set('promotion.loyalty_valid_days', 30);

        $today = Carbon::now();
        $this->buyer->forceFill(['birth_date' => $today->copy()->subYears(30)->toDateString(), 'phone' => '01719-000111', 'is_active' => true])->save();

        $program = app(PointsProgram::class);
        $this->assertSame(1, $program->birthdayBonuses($today));
        $this->assertSame(0, $program->birthdayBonuses($today), '⛔ একই বছরে দুইবার জন্মদিনের বোনাস');

        // ⓘ ২৩ দিন আগে পাওয়া পয়েন্ট — মেয়াদ ৩০ দিন, তাই ৭ দিন পরে শেষ দিন
        Carbon::setTestNow($today->copy()->subDays(23));
        app(LoyaltyLedger::class)->earnForBill((int) $this->buyer->id, '80', 'sales_invoice', 88301);
        Carbon::setTestNow($today);

        $this->assertSame(1, $program->warnExpiring($today));
        $this->assertSame(0, $program->warnExpiring($today), '⛔ একই দিনে দুইবার SMS');
        $sms = SmsOutbox::query()->where('source', PointsProgram::WARN_SOURCE)->firstOrFail();
        $this->assertStringContainsString('80', (string) $sms->body);

        Carbon::setTestNow($today->copy()->addDays(8));
        $this->assertGreaterThan(0, app(LoyaltyLedger::class)->expireDue());
        Carbon::setTestNow();
    }

    public function test_the_points_page_opens_saves_and_owns_its_settings(): void
    {
        $this->owner->givePermissionTo(Permission::findOrCreate('promotion.loyalty', 'web'));
        // ⓘ its own category — DemoSeeder seeds no product categories (only demo:business does; rt22b: firstOrFail found none)
        $category = ProductCategory::query()->create(['code' => 'TPTS-CAT', 'name_en' => 'Points Test Cat', 'name_bn' => 'Points Test Cat', 'is_active' => true]);

        $this->get(route('promotion.points.edit'))->assertOk()
            ->assertSee('data-points-program', false)->assertSee('data-points-section="campaign"', false);

        $this->put(route('promotion.points.update'), [
            'categories_sent' => '1',
            'settings' => [
                'promotion.points_auto' => '1',
                'promotion.points_join_bonus' => '20',
                'promotion.points_campaign_from' => 'not a date',
                'promotion.points_excluded_categories' => [(string) $category->id, '999999'],
            ],
        ])->assertRedirect(route('promotion.points.edit'));

        $settings = app(SettingsService::class);
        $this->assertSame(20, (int) $settings->get('promotion.points_join_bonus'));
        $this->assertSame('', (string) $settings->get('promotion.points_campaign_from'));
        $this->assertSame([(int) $category->id], app(PointsProgram::class)->excludedCategories(), '⛔ অন্য কোম্পানির/ভুয়া ক্যাটাগরি বসল');

        // ⓘ টিক তুলে দিলে তালিকা খালি
        $this->put(route('promotion.points.update'), ['categories_sent' => '1', 'settings' => ['promotion.points_auto' => '1']]);
        $this->assertSame([], app(PointsProgram::class)->excludedCategories());

        // ⛔ সেটিংসের পাতা এই ঘর আর নেয় না
        $this->assertArrayHasKey('owned_by', $settings->definitions()['promotion.points_join_bonus']);
    }
}
