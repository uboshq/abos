<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\ConsentRecorder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Jobs\SendSocialEvent;
use App\Modules\Commerce\Models\SocialChannel;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D6 কনসেন্ট (30 Dec 2026):
 *  - সম্মতির খাতা (CRM) না থাকলে অফারের টিকই দেখায় না; থাকলে শুরুতে খালি, টিক দিলে তবেই "হ্যাঁ" লেখা।
 *  - দোকান "আগে জিজ্ঞেস" চালু রাখলে: উত্তর না দেওয়া বা "না" বললে ক্লিকের চিহ্ন থাকে না, Meta/TikTok-এ কিছু যায় না; "হ্যাঁ"-র পরে যায়।
 */
final class TheBuyerSaysYesOrNoToOffersAndAdMeasurementTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBK', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBK', 'name_en' => 'Web Consent', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_no_ledger_no_offer_boxes(): void
    {
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee('name="offers_sms"', false);
    }

    /** ⭐ abos-64 — অতিথি (ফোন পুরনো গ্রাহকের সাথে মিললেও) কারও নামে "হ্যাঁ" বসায় না; লগইন করা ক্রেতা নিজের নামে, প্রমাণে অর্ডার আর IP */
    public function test_only_a_logged_in_buyers_own_tick_is_recorded_as_yes(): void
    {
        $book = $this->fakeLedger();
        $known = $this->branchCustomers((int) CompanyContext::branchId(), 1)[0];
        $known->forceFill(['phone' => '01719900031'])->save();

        // ⓘ অতিথি — বাক্সই নেই, আর পাঠালেও লেখা হয় না
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee('name="offers_sms"', false);
        $this->checkout('01719900031', ['offers_sms' => '1']);
        $this->assertCount(0, $book->said, 'অতিথির টিক ফোন মিলিয়ে পুরনো গ্রাহকের নামে বসল');

        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719900031'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719900031', 'code' => $m[1]])->assertRedirect();

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('name="offers_sms"', false);
        $this->checkout('01719900031', ['offers_sms' => '1']);
        $this->checkout('01719900031', []);

        $this->assertCount(1, $book->said);
        $this->assertSame([(int) $known->id, 'sms', true], [$book->said[0][0], $book->said[0][1], $book->said[0][2]]);
        $this->assertStringContainsString('WEBK', $book->said[0][3]);
        $this->assertStringContainsString(' order ', $book->said[0][3]);
        $this->assertStringContainsString(' ip ', $book->said[0][3]);
    }

    /** ⭐ abos-64 — নতুন দোকান ডিফল্টে জিজ্ঞেস করে */
    public function test_a_new_shop_asks_before_measuring_ads(): void
    {
        $this->assertTrue((bool) $this->shop->fresh()->ads_consent);
        $this->assertTrue((bool) (new Storefront)->ads_consent);
    }

    public function test_when_the_shop_asks_first_nothing_goes_to_ads_until_yes(): void
    {
        $this->shop->update(['ads_consent' => true]);
        SocialChannel::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $this->shop->id, 'kind' => 'meta',
            'pixel_id' => '1', 'access_token' => 'K', 'is_active' => true]);
        $page = route('commerce.storefront.show', $this->shop->public_id);

        $this->get($page.'?utm_source=facebook&fbclid=ABC')->assertOk()->assertSee('name="answer"', false);
        $this->post(route('commerce.storefront.ads_consent', $this->shop->public_id), ['answer' => 'no'])->assertRedirect();
        $this->get($page.'?utm_source=facebook&fbclid=ABC')->assertOk()->assertDontSee('name="answer"', false);
        $this->checkout('01719900041', []);
        Queue::assertNotPushed(SendSocialEvent::class);

        $this->post(route('commerce.storefront.ads_consent', $this->shop->public_id), ['answer' => 'yes'])->assertRedirect();
        $this->get($page.'?utm_source=facebook&fbclid=XYZ')->assertOk();
        $this->checkout('01719900042', []);
        Queue::assertPushed(SendSocialEvent::class, 1);
    }

    /** @param array<string, string> $extra */
    private function checkout(string $phone, array $extra): void
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Consent Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'], ...$extra,
        ])->assertSessionHasNoErrors();
    }

    private function fakeLedger(): object
    {
        $book = new class implements ConsentRecorder
        {
            /** @var list<array{int, string, bool, string}> */
            public array $said = [];

            public function canRecord(): bool
            {
                return true;
            }

            public function record(int $customerId, string $channel, bool $yes, string $proof, bool $byStaff = false): void
            {
                $this->said[] = [$customerId, $channel, $yes, $proof];
            }
        };
        $this->app->instance(ConsentRecorder::class, $book);

        return $book;
    }
}
