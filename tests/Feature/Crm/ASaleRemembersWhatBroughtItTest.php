<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Attribution;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Services\Attributions;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\Segments;
use App\Modules\Crm\Services\WonDeals;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Services\SalesQuotationService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM বাড়তি অংশ — কোন বিক্রি কিসে এল (১৭ ডিসেম্বর ২০২৬): ছোঁয়া, তিন ধরন, ভাগের যোগ ঠিক চুক্তির টাকা, একবারই লেখা।
 */
final class ASaleRemembersWhatBroughtItTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_won_deal_shares_its_money_among_the_touches_before_it(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'sales@abos.test')->firstOrFail());
        $customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();

        $product = Product::query()->orderBy('id')->firstOrFail();
        $service = app(SalesQuotationService::class);
        $draft = $service->create(['customer_id' => $customer->id, 'trx_date' => now()->toDateString(), 'valid_until' => now()->addDays(10)->toDateString(), 'header_discount' => '0'],
            [['product_id' => $product->id, 'qty' => '3', 'rate' => '100.0000']]);
        /** @var SalesQuotation $quotation */
        $quotation = $service->accept($service->markSent($service->submit($draft)));

        $segment = app(Segments::class)->save($company->id, 'Picked', 'static');
        $campaign = app(Campaigns::class)->draft($company->id, ['branch_id' => (int) $customer->branch_id ?: (int) $company->defaultBranch()?->id, 'segment_id' => $segment->id, 'name' => 'Winter', 'body' => 'Deals']);
        $send = CampaignSend::query()->create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'customer_id' => $customer->id, 'variant' => 'a', 'address' => '01700000000', 'status' => 'queued', 'at' => now()->subDays(20)]);
        $chat = Conversation::query()->create(['company_id' => $company->id, 'branch_id' => (int) ($customer->branch_id ?? $company->defaultBranch()?->id), 'channel' => 'whatsapp', 'address' => '01700000000', 'customer_id' => $customer->id, 'status' => 'open']);
        DB::table('crm_conversations')->where('id', $chat->id)->update(['created_at' => now()->subDays(5)]);
        CampaignSend::query()->create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'customer_id' => Customer::query()->whereKeyNot($customer->id)->value('id'), 'variant' => 'a', 'address' => '01700000001', 'status' => 'queued', 'at' => now()->subDays(3)]);

        $deal = app(WonDeals::class)->win($quotation);
        $total = round((float) $deal->total, 2);
        $attributions = app(Attributions::class);

        $this->assertSame(1, $attributions->credit($deal, 'first'));
        $this->assertSame(1, $attributions->credit($deal, 'last'));
        $this->assertSame(2, $attributions->credit($deal, 'linear'));
        $this->assertSame(0, $attributions->credit($deal, 'linear'), 'written once');

        $this->assertSame('campaign:'.$campaign->id, Attribution::query()->where('model', 'first')->value('source_key'));
        $this->assertSame('channel:whatsapp', Attribution::query()->where('model', 'last')->value('source_key'));
        $this->assertSame($total, round((float) Attribution::query()->where('model', 'linear')->sum('amount'), 2), 'the shares add up to the deal, not a paisa lost');
        $this->assertSame((int) $send->id, (int) Attribution::query()->where('model', 'linear')->where('touch_type', 'campaign')->value('touch_id'), 'another customer\'s message is not this deal\'s touch');

        $report = $attributions->report($company->id, 'first', CarbonImmutable::now()->subMonth(), CarbonImmutable::now());
        $this->assertSame([('campaign:'.$campaign->id) => \App\Core\Support\Money::round($deal->total, 2)], $report);
    }
}
