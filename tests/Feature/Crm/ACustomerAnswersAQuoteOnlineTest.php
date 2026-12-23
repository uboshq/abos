<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\QuoteLink;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Services\SalesQuotationService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM C7 — গ্রাহক অনলাইনে কোটেশনে "রাজি" বা "না" বলেন ([[QuoteLinks]], [[QuoteAnswerController]], [[QuoteLinkController]])।
 *
 * ⓘ যা ধরে: চাবি ছাড়া লিংক বানানো ৪০৩; লিংক লগইন ছাড়া খোলে, কোটেশনটা দেখায়; নাম আর "রাজি"র টিক ছাড়া রাজি হয় না;
 *   রাজি হলে কোটেশন বিক্রির নিজের খাতায় গৃহীত আর একটাই জেতা চুক্তি; একই লিংকে দ্বিতীয় উত্তর হয় না; "না" কারণ ছাড়া হয় না;
 *   নতুন লিংক বানালে আগেরটা মরে; মেয়াদ গেলে উত্তর নেই; CRM বন্ধ হলে পাতাই ৪০৪; আর টোকেন খাতায় খোলা লেখায় নেই।
 */
final class ACustomerAnswersAQuoteOnlineTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->seller = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        Permission::findOrCreate('crm.quote.share', 'web');
        $this->seller->givePermissionTo('crm.quote.share');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->seller->fresh());
    }

    private function sentQuotation(): SalesQuotation
    {
        $product = Product::query()->orderBy('id')->firstOrFail();
        $rate = bccomp((string) $product->sale_price, '0', 4) > 0 ? bcadd((string) $product->sale_price, '0', 4) : '100.0000';
        $service = app(SalesQuotationService::class);
        $draft = $service->create([
            'customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail()->id,
            'trx_date' => now()->toDateString(), 'valid_until' => now()->addDays(10)->toDateString(), 'header_discount' => '0',
        ], [['product_id' => $product->id, 'qty' => '3', 'rate' => $rate]]);

        return $service->markSent($service->submit($draft));
    }

    /** লিংক বানিয়ে খোলা টোকেন — পর্দা একবারই দেখায় */
    private function link(SalesQuotation $quotation): string
    {
        $this->actingAs($this->seller->fresh());
        $url = $this->post(route('crm.quote.link', $quotation->id), ['road' => 'copy'])
            ->assertSessionHasNoErrors()->assertSessionHas('quote_link')->getSession()->get('quote_link');
        auth()->logout();

        return basename((string) parse_url((string) $url, PHP_URL_PATH));
    }

    public function test_without_the_key_no_link_is_made(): void
    {
        $quotation = $this->sentQuotation();
        $plain = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $plain->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($plain);

        $this->post(route('crm.quote.link', $quotation->id), ['road' => 'copy'])->assertForbidden();
        $this->assertSame(0, QuoteLink::query()->withoutGlobalScopes()->count());
    }

    public function test_the_customer_accepts_once_and_one_won_deal_opens(): void
    {
        $quotation = $this->sentQuotation();
        $token = $this->link($quotation);
        $this->assertSame(0, QuoteLink::query()->withoutGlobalScopes()->where('token_hash', $token)->count(), 'the token is stored in the clear');

        $this->get(route('crm.quote.public', $token))->assertOk()->assertSee($quotation->document_no);
        $this->assertNotNull(QuoteLink::query()->withoutGlobalScopes()->firstOrFail()->opened_at);

        $this->post(route('crm.quote.answer', $token), ['answer' => 'accept', 'name' => 'Rahim'])->assertSessionHasErrors('agree');
        $this->assertSame(SalesQuotation::SENT, $quotation->fresh()->status);

        $this->post(route('crm.quote.answer', $token), ['answer' => 'accept', 'name' => 'Rahim', 'agree' => '1'])->assertSessionHasNoErrors();
        /* ⓘ বিক্রি চালু — গৃহীত কোটেশন সাথে সাথে বিক্রয় আদেশ ([[WonDeals]], মালিক ১৬ ডিসেম্বর), তাই কোটেশন 'converted' */
        $this->assertSame(SalesQuotation::CONVERTED, SalesQuotation::query()->withoutGlobalScopes()->findOrFail($quotation->id)->status);
        $this->assertSame(1, WonDeal::query()->withoutGlobalScopes()->where('quotation_id', $quotation->id)->count());
        $this->assertNotNull(WonDeal::query()->withoutGlobalScopes()->where('quotation_id', $quotation->id)->value('sales_order_id'), 'the accepted quote became its order');
        $link = QuoteLink::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame('accepted', $link->answer);
        $this->assertSame('Rahim', $link->signer_name);

        $this->post(route('crm.quote.answer', $token), ['answer' => 'reject', 'name' => 'Rahim', 'note' => 'changed my mind'])->assertSessionHasErrors('answer');
        $this->assertSame(SalesQuotation::CONVERTED, SalesQuotation::query()->withoutGlobalScopes()->findOrFail($quotation->id)->status);
        $this->get(route('crm.quote.public', $token))->assertOk()->assertSee(__('crm::quote.said_yes', ['name' => 'Rahim']));
    }

    public function test_declining_needs_a_reason_and_opens_no_deal(): void
    {
        $quotation = $this->sentQuotation();
        $token = $this->link($quotation);

        $this->post(route('crm.quote.answer', $token), ['answer' => 'reject', 'name' => 'Rahim'])->assertSessionHasErrors('note');
        $this->post(route('crm.quote.answer', $token), ['answer' => 'reject', 'name' => 'Rahim', 'note' => 'Too dear'])->assertSessionHasNoErrors();

        $this->assertSame(SalesQuotation::REJECTED, SalesQuotation::query()->withoutGlobalScopes()->findOrFail($quotation->id)->status);
        $this->assertSame(0, WonDeal::query()->withoutGlobalScopes()->where('quotation_id', $quotation->id)->count());
    }

    public function test_a_new_link_kills_the_old_one_and_an_expired_link_takes_no_answer(): void
    {
        $quotation = $this->sentQuotation();
        $old = $this->link($quotation);
        $new = $this->link($quotation);

        $this->get(route('crm.quote.public', $old))->assertNotFound();
        // ⓘ বাতিল লিংক দরজাতেই মরা ([[QuoteLinkDoor]], ১৯ ডিসেম্বর) — উত্তরের ফর্ম-ভুল নয়, ৪০৪; কোটেশন যেমন ছিল
        $this->post(route('crm.quote.answer', $old), ['answer' => 'accept', 'name' => 'X', 'agree' => '1'])->assertNotFound();
        $this->assertSame(SalesQuotation::SENT, SalesQuotation::query()->withoutGlobalScopes()->findOrFail($quotation->id)->status);

        $this->travel(31)->days();
        $this->get(route('crm.quote.public', $new))->assertOk()->assertSee(__('crm::quote.closed'));
        $this->post(route('crm.quote.answer', $new), ['answer' => 'accept', 'name' => 'X', 'agree' => '1'])->assertSessionHasErrors('answer');
        $this->assertSame(SalesQuotation::SENT, SalesQuotation::query()->withoutGlobalScopes()->findOrFail($quotation->id)->status);
    }

    public function test_with_crm_switched_off_the_page_is_not_there(): void
    {
        $token = $this->link($this->sentQuotation());
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));

        $this->get(route('crm.quote.public', $token))->assertNotFound();
    }

    public function test_a_made_up_token_is_not_found(): void
    {
        $this->get('/crm/quote/'.str_repeat('a', 48))->assertNotFound();
    }

    /** ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): "এখনো দেখছি"-তে `view` অ্যারে হলে আগে `(string)` অ্যারে থেকে ৫০০ — এখন কেবল "গোনা হলো না" */
    public function test_a_list_where_the_view_belongs_counts_nothing_not_a_500(): void
    {
        $token = $this->link($this->sentQuotation());
        $this->get(route('crm.quote.public', $token))->assertOk();

        $this->postJson(route('crm.quote.beat', $token), ['view' => ['x']])->assertOk()->assertJson(['ok' => false]);
    }
}
