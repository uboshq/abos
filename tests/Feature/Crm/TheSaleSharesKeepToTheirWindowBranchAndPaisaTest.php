<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Attribution;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Crm\Services\Attributions;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\Segments;
use App\Modules\Crm\Services\WonDeals;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Services\SalesQuotationService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * CRM attribution-এর কিনারা (ffea41be6):
 *   ক) জেতার আগের ৯০ দিনের বাইরের ছোঁয়া গোনা হয় না — ৯১ দিন আগের না, ৯০-তম দিনের হ্যাঁ, জেতার পরের না;
 *   খ) ভাগের যোগফল সবসময় চুক্তির টাকা — পয়সার ভাগেও; কোনো ভাগ ঋণাত্মক নয়; ভাগের অনুপাতের যোগ ১;
 *   গ) অন্য শাখার গ্রাহকের ছোঁয়া গোনা হয় না — একই মানুষ, অন্য শাখার আলাদা গ্রাহক-ID (মালিক, ১২ ডিসেম্বর); অন্য কোম্পানিরও না।
 */
final class TheSaleSharesKeepToTheirWindowBranchAndPaisaTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Campaign $campaign;

    private WonDeal $deal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'sales@abos.test')->firstOrFail());
        $this->customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();

        $product = Product::query()->orderBy('id')->firstOrFail();
        $service = app(SalesQuotationService::class);
        $draft = $service->create(['customer_id' => $this->customer->id, 'trx_date' => now()->toDateString(), 'valid_until' => now()->addDays(10)->toDateString(), 'header_discount' => '0'],
            [['product_id' => $product->id, 'qty' => '3', 'rate' => '100.0000']]);
        $quotation = $service->accept($service->markSent($service->submit($draft)));

        $segment = app(Segments::class)->save($this->company->id, 'Edges', 'static');
        $this->campaign = app(Campaigns::class)->draft($this->company->id, ['branch_id' => $this->branchOf($this->customer), 'segment_id' => $segment->id, 'name' => 'Edges', 'body' => 'Deals']);

        $this->deal = app(WonDeals::class)->win($quotation);
    }

    public function test_touches_outside_the_ninety_days_before_the_win_are_not_counted(): void
    {
        $won = now()->startOfDay();
        $in1 = $this->send($this->customer, $won->copy()->subDays(Attributions::LOOKBACK_DAYS)->addMinutes(5));
        $in2 = $this->send($this->customer, $won->copy()->subDays(10));
        $this->send($this->customer, $won->copy()->subDays(Attributions::LOOKBACK_DAYS + 1));      // ৯১ দিন আগে
        $this->send($this->customer, $won->copy()->subDays(400));                                  // অনেক আগে
        $this->send($this->customer, $won->copy()->addDays(2));                                    // জেতার পরে
        $oldChat = $this->chat($this->customer, $this->branchOf($this->customer), $won->copy()->subDays(Attributions::LOOKBACK_DAYS + 5));

        $this->assertSame(2, app(Attributions::class)->credit($this->deal, 'linear'), 'জানালার ভেতরের ছোঁয়া দুটোই হওয়ার কথা');

        $ids = Attribution::query()->where('won_deal_id', $this->deal->id)->where('model', 'linear')->where('touch_type', 'campaign')->pluck('touch_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $this->assertSame([(int) $in1->id, (int) $in2->id], $ids, '⛔ ৯০ দিনের বাইরের বা জেতার পরের বার্তা গোনা হলো');
        $this->assertSame(0, Attribution::query()->where('touch_type', 'conversation')->where('touch_id', $oldChat->id)->count(), '⛔ ৯০ দিনের আগের কথোপকথন গোনা হলো');

        // ⓘ প্রথম ছোঁয়া = ৯০-তম দিনের বার্তা, ৯১-তমটা নয়
        app(Attributions::class)->credit($this->deal, 'first');
        $this->assertSame((int) $in1->id, (int) Attribution::query()->where('won_deal_id', $this->deal->id)->where('model', 'first')->value('touch_id'));
    }

    public function test_only_old_touches_make_the_sale_direct(): void
    {
        $this->send($this->customer, now()->subDays(Attributions::LOOKBACK_DAYS + 3));

        $this->assertSame(1, app(Attributions::class)->credit($this->deal, 'last'));
        $row = Attribution::query()->where('won_deal_id', $this->deal->id)->where('model', 'last')->firstOrFail();
        $this->assertSame('direct', $row->source_key, '⛔ ৯০ দিনের বাইরের বার্তাকে বিক্রির কারণ ধরা হলো');
        $this->assertSame(0, bccomp((string) $row->amount, $this->money((string) $this->deal->total), 2));
    }

    /**
     * ⓘ প্রতিটা দৃশ্য: চুক্তির টাকা × ছোঁয়ার সংখ্যা। যোগ = চুক্তি; কোনো ভাগ < ০ নয়; অনুপাতের যোগ = ১।
     * ⛔ (0.02, 4) আর (1.00, 40)-এ প্রত্যেকের round(total × share) উপরে ওঠে (0.005 → 0.01, 0.025 → 0.03) — শেষজনের "বাকি" ঋণাত্মক হয়ে যায়।
     */
    public function test_the_shares_always_add_up_to_the_deal_even_in_paisa_and_none_goes_below_zero(): void
    {
        $cases = [['100.00', 3], ['0.01', 3], ['0.02', 3], ['0.02', 4], ['10.00', 7], ['1.00', 9], ['99999.99', 6], ['1234.57', 11], ['1.00', 40], ['333.33', 40]];

        foreach ($cases as [$total, $n]) {
            CampaignSend::query()->where('customer_id', $this->customer->id)->delete();
            Attribution::query()->where('won_deal_id', $this->deal->id)->delete();
            DB::table('crm_won_deals')->where('id', $this->deal->id)->update(['total' => $total]);
            for ($k = 1; $k <= $n; $k++) {
                $this->send($this->customer, now()->subDays(1 + ($k % 80))->subMinutes($k));
            }
            $deal = $this->deal->fresh() ?? $this->deal;

            $this->assertSame($n, app(Attributions::class)->credit($deal, 'linear'), "{$total} × {$n}: ছোঁয়া গোনা মেলে না");
            $rows = Attribution::query()->where('won_deal_id', $deal->id)->where('model', 'linear')->get();

            $sum = '0';
            $shares = 0.0;
            foreach ($rows as $row) {
                $this->assertGreaterThanOrEqual(0, bccomp((string) $row->amount, '0', 2), "⛔ {$total} × {$n}: একটা ভাগ ঋণাত্মক (৳{$row->amount})");
                $sum = bcadd($sum, (string) $row->amount, 2);
                $shares += (float) $row->share;
            }
            $this->assertSame(0, bccomp($sum, $total, 2), "⛔ {$total} × {$n}: ভাগের যোগ ৳{$sum}, চুক্তি ৳{$total}");
            $this->assertEqualsWithDelta(1.0, $shares, 0.0001, "{$total} × {$n}: অনুপাতের যোগ ১ নয়");
        }
    }

    public function test_another_branchs_customer_and_another_companys_touches_are_not_counted(): void
    {
        $here = $this->branchOf($this->customer);
        $there = (int) Branch::query()->where('company_id', $this->company->id)->whereKeyNot($here)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $there, 'ডেমোতে দ্বিতীয় শাখা নেই');

        // ⓘ একই মানুষ অন্য শাখায় — আলাদা গ্রাহক-ID (মালিক, ১২ ডিসেম্বর ২০২৬: CUS-0154/0205/0224)
        $twin = $this->customer->replicate(['public_id']);
        $twin->branch_id = $there;
        $twin->code = substr((string) $this->customer->code, 0, 20).'-B2';
        $twin->save();

        $mine = $this->send($this->customer, now()->subDays(7));
        $this->send($twin, now()->subDays(6));
        $this->send($twin, now()->subDays(2));
        $this->chat($twin, $there, now()->subDays(3));

        // ⓘ অন্য কোম্পানির একই নম্বরের সারি — company_id-ই আলাদা
        $other = Company::query()->where('code', '!=', 'TDEPOT')->orderBy('id')->firstOrFail();
        CampaignSend::query()->create(['company_id' => $other->id, 'campaign_id' => $this->campaign->id, 'customer_id' => $this->customer->id, 'variant' => 'a',
            'address' => '01700000000', 'status' => 'queued', 'at' => now()->subDays(4)]);

        $this->assertSame(1, app(Attributions::class)->credit($this->deal, 'linear'), '⛔ অন্য শাখার বা অন্য কোম্পানির ছোঁয়া এই চুক্তিতে গোনা হলো');
        $row = Attribution::query()->where('won_deal_id', $this->deal->id)->where('model', 'linear')->firstOrFail();
        $this->assertSame('campaign', $row->touch_type);
        $this->assertSame((int) $mine->id, (int) $row->touch_id);
    }

    /**
     * ⓘ একটা প্রচারে একজন গ্রাহক একবারই (crmcs2_uq: campaign_id + customer_id) — তাই প্রতিটা ছোঁয়া নিজের প্রচারে, একই অংশ আর শাখায়
     *   (rt21v2: একই প্রচারে একই গ্রাহককে বারবার পাঠানো ফিক্সচার "Duplicate entry")।
     */
    private function send(Customer $customer, \DateTimeInterface $at): CampaignSend
    {
        $campaign = app(Campaigns::class)->draft($this->company->id, ['branch_id' => (int) $this->campaign->branch_id,
            'segment_id' => (int) $this->campaign->segment_id, 'name' => 'Edges '.Str::random(6), 'body' => 'Deals']);

        return CampaignSend::query()->create(['company_id' => $this->company->id, 'campaign_id' => $campaign->id, 'customer_id' => $customer->id,
            'variant' => 'a', 'address' => '01700000000', 'status' => 'queued', 'at' => $at]);
    }

    private function chat(Customer $customer, int $branch, \DateTimeInterface $at): Conversation
    {
        $chat = Conversation::query()->create(['company_id' => $this->company->id, 'branch_id' => $branch, 'channel' => 'whatsapp',
            'address' => '01700000000', 'customer_id' => $customer->id, 'status' => 'open']);
        DB::table('crm_conversations')->where('id', $chat->id)->update(['created_at' => $at]);

        return $chat;
    }

    private function branchOf(Customer $customer): int
    {
        return (int) ($customer->branch_id ?: $this->company->defaultBranch()?->id);
    }

    private function money(string $value): string
    {
        return bcadd($value, '0', 2);
    }
}
