<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\QuoteRequest;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Support\PartyKinds;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Services\SalesQuotationService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ E2 (1 Jan 2028) — দর চাওয়া: লগইন করা প্রাতিষ্ঠানিক ক্রেতা কার্টের পরিমাণে দর চান → বিক্রয়ের উদ্ধৃতি (খসড়া, পাইকারি দাম);
 *    দোকান না পাঠানো পর্যন্ত ক্রেতা দর দেখেন না; পাঠানো দরে রাজি হলে উদ্ধৃতি "গৃহীত"; অতিথি, সাধারণ ক্রেতা বা অন্যের দর — না।
 */
final class ATradeBuyerAsksForAQuoteAndAnswersTheSentPriceTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $trader;

    private Customer $retail;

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

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $shelf = PriceList::query()->create(['code' => 'TWEBB', 'name_en' => 'Web', 'is_active' => true]);
        $trade = PriceList::query()->create(['code' => 'TTRADE', 'name_en' => 'Trade', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $shelf->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        PriceListItem::query()->create(['price_list_id' => $trade->id, 'product_id' => $this->tea->id, 'price' => '150', 'valid_from' => now()->subDay()->toDateString()]);

        $this->shop = Storefront::query()->create(['code' => 'WEBB', 'name_en' => 'Web B2B', 'branch_id' => $branch->id, 'price_list_id' => $shelf->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT',
            'trade_open' => true, 'trade_price_list_id' => $trade->id, 'trade_min_order' => '1000']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $b2b = PartyType::query()->create(['code' => 'TWB', 'name_en' => 'Test Wholesale', 'name_bn' => 'পরীক্ষার পাইকারি', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2B, 'is_active' => true]);
        $b2c = PartyType::query()->create(['code' => 'TRT', 'name_en' => 'Test Retail', 'name_bn' => 'পরীক্ষার সাধারণ', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2C, 'is_active' => true]);

        [$this->trader, $this->retail] = $this->branchCustomers((int) $branch->id, 2);
        $this->trader->forceFill(['phone' => '01719100001', 'party_type_id' => $b2b->id, 'credit_limit' => '1000000000'])->save();
        $this->retail->forceFill(['phone' => '01719100002', 'party_type_id' => $b2c->id, 'credit_limit' => '1000000000'])->save();
    }

    public function test_only_a_logged_in_trade_buyer_can_ask(): void
    {
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '10']])->assertSessionHasErrors('qty');
        $this->logInAs('01719100002');
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '10']])->assertSessionHasErrors('qty');
        $this->assertSame(0, QuoteRequest::query()->count());

        $this->logInAs('01719100001');
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee(route('commerce.storefront.quote', $this->shop->public_id), false);
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '0']])->assertSessionHasErrors('qty');
    }

    public function test_the_ask_becomes_a_draft_quotation_at_trade_price_and_the_price_shows_only_once_sent(): void
    {
        $this->logInAs('01719100001');
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '40'], 'note' => 'Monthly stock'])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id));

        $ask = QuoteRequest::query()->with('quotation.lines')->sole();
        $quotation = $ask->quotation;
        $this->assertSame((int) $this->trader->id, (int) $quotation->customer_id);
        $this->assertSame(SalesQuotation::DRAFT, (string) $quotation->status);
        $this->assertSame(0, bccomp('150', (string) $quotation->lines->sole()->rate, 2), 'শুরুর দর পাইকারি নয়');
        $this->assertSame(0, bccomp('40', (string) $quotation->lines->sole()->qty, 4));

        // ⓘ খসড়ায় দর দেখা যায় না, উত্তরও দেওয়া যায় না
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee($quotation->document_no)->assertDontSee('6,000.00');
        $this->post(route('commerce.account.quote', [$this->shop->public_id, $ask->id, 'accept']))->assertSessionHasErrors('answer');

        // ⓘ কর্মী পাঠালেন (বিক্রয়ের নিজের ধাপ, এখানে সরাসরি)
        $quotation->forceFill(['status' => SalesQuotation::SENT, 'sent_at' => now()])->save();
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('6,000.00');
        $this->post(route('commerce.account.quote', [$this->shop->public_id, $ask->id, 'accept']))->assertSessionHasNoErrors();
        $this->assertSame(SalesQuotation::ACCEPTED, (string) $quotation->fresh()->status);

        // ⓘ কর্মীর তালিকায়
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail())
            ->get(route('commerce.quote.index'))->assertOk()->assertSee($quotation->document_no)->assertSee('Monthly stock');
    }

    public function test_a_buyer_cannot_answer_someone_elses_quote(): void
    {
        $this->logInAs('01719100001');
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '5']])->assertSessionHasNoErrors();
        $ask = QuoteRequest::query()->sole();
        $ask->quotation->forceFill(['status' => SalesQuotation::SENT, 'sent_at' => now()])->save();

        $this->logInAs('01719100002');
        $this->post(route('commerce.account.quote', [$this->shop->public_id, $ask->id, 'reject']))->assertNotFound();
        $this->assertSame(SalesQuotation::SENT, (string) $ask->quotation->fresh()->status);
    }

    /** ⭐ abos-64 — কর্মী নতুন সংস্করণ করলে ক্রেতা আগেরটা নয়, নতুনটার দর দেখেন আর তাতেই উত্তর দেন */
    public function test_after_a_revision_the_buyer_sees_and_answers_the_newest_sent_version(): void
    {
        $ask = $this->askedAndSent('40');
        $root = $ask->quotation;

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $revision = app(SalesQuotationService::class)->revise($root->fresh());
        auth()->logout();

        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee(__('commerce::quote.waiting'))->assertDontSee('6,000.00');
        $this->post(route('commerce.account.quote', [$this->shop->public_id, $ask->id, 'accept']))->assertSessionHasErrors('answer');

        $revision->forceFill(['status' => SalesQuotation::SENT, 'sent_at' => now(), 'total' => '5555'])->save();
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('5,555.00')->assertSee($revision->document_no);
        $this->post(route('commerce.account.quote', [$this->shop->public_id, $ask->id, 'accept']))->assertSessionHasNoErrors();
        $this->assertSame(SalesQuotation::ACCEPTED, (string) $revision->fresh()->status);
    }

    public function test_an_expired_quote_cannot_be_accepted(): void
    {
        $ask = $this->askedAndSent('10');
        $ask->quotation->forceFill(['valid_until' => now()->subDay()->toDateString()])->save();

        $this->post(route('commerce.account.quote', [$this->shop->public_id, $ask->id, 'accept']))->assertSessionHasErrors();
        $this->assertSame(SalesQuotation::SENT, (string) $ask->quotation->fresh()->status);
    }

    /** ⓘ একই ফোন, অন্য শাখার গ্রাহক — এই দোকানে লগইনই টেকে না, দর চাওয়াও নয় (প্রতি শাখায় আলাদা গ্রাহক) */
    public function test_a_trade_customer_of_another_branch_cannot_ask_here(): void
    {
        $this->logInAs('01719100001');
        $ntk = \App\Models\Branch::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('code', 'NTK')->firstOrFail();
        $this->trader->forceFill(['branch_id' => $ntk->id])->save();

        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '10']])->assertSessionHasErrors('qty');
        $this->assertSame(0, QuoteRequest::query()->count());
    }

    public function test_with_sales_quotations_off_there_is_no_button_and_no_route(): void
    {
        $this->logInAs('01719100001');
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_quotations', false);

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertDontSee(route('commerce.storefront.quote', $this->shop->public_id), false);
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '10']])->assertNotFound();
    }

    public function test_lines_merge_unlisted_products_drop_and_open_asks_are_capped(): void
    {
        $this->logInAs('01719100001');
        $unlisted = Product::query()->where('is_active', true)->whereKeyNot($this->tea->id)->orderBy('id')->firstOrFail();

        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$unlisted->id => '5']])->assertSessionHasErrors('qty');

        $this->post(route('commerce.storefront.quote', $this->shop->public_id), [
            'qty' => [$this->tea->id => '2', $unlisted->id => '9'], 'quick' => $this->tea->code.' 3',
        ])->assertSessionHasNoErrors();
        $line = QuoteRequest::query()->sole()->quotation->lines()->sole();
        $this->assertSame((int) $this->tea->id, (int) $line->product_id);
        $this->assertSame(0, bccomp('5', (string) $line->qty, 4), 'একই পণ্য এক লাইনে নয়');

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();
        }
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => '1']])->assertSessionHasErrors('qty');
        $this->assertSame(5, QuoteRequest::query()->count());
    }

    public function test_a_converted_quote_links_to_its_order(): void
    {
        $ask = $this->askedAndSent('10');
        $this->checkout(['qty' => [$this->tea->id => '10'], 'pay_mode' => 'cod'])->assertSessionHasNoErrors();
        $order = \App\Modules\Commerce\Models\OnlineOrder::query()->latest('id')->firstOrFail();
        $ask->quotation->forceFill(['status' => SalesQuotation::CONVERTED, 'sales_order_id' => $order->sales_order_id])->save();

        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee(route('commerce.pay.show', $order->pay_token), false);
    }

    private function askedAndSent(string $qty): QuoteRequest
    {
        $this->logInAs('01719100001');
        $this->post(route('commerce.storefront.quote', $this->shop->public_id), ['qty' => [$this->tea->id => $qty]])->assertSessionHasNoErrors();
        $ask = QuoteRequest::query()->latest('id')->firstOrFail();
        $ask->quotation->forceFill(['status' => SalesQuotation::SENT, 'sent_at' => now()])->save();

        return $ask->fresh();
    }

    /** @param array<string, mixed> $extra */
    private function checkout(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Buyer', 'phone' => '01719100001', 'fulfilment' => 'pickup', ...$extra,
        ]);
    }

    private function logInAs(string $phone): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => $phone])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => $phone, 'code' => $m[1]])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id));
    }
}
