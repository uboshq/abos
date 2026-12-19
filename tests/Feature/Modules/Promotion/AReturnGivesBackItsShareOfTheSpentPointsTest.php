<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Contracts\SalesOffers;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ফেরতে খরচ করা পয়েন্টের ভাগ ফেরত (CO, ১৯ ডিসেম্বর ২০২৬) — কাউন্টারের বিলে খরচ (উৎস বিল) আর অনলাইনের আদেশে খরচ (উৎস sales_order),
 *    একই ফেরতের পথে ([[SalesReturnService]] → [[SalesOffers::givePointsBack()]] → [[LoyaltyLedger::giveBack()]])।
 * ⛔ ফেরতের অনুপাতে; এক ফেরতে একবার; কয়েক ফেরত মিলে খরচের বেশি নয়; বাতিলে ফেরানো খরচে আর নয়।
 */
final class AReturnGivesBackItsShareOfTheSpentPointsTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private LoyaltyLedger $ledger;

    private SalesOffers $offers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('promotion.loyalty_point_value', '1');
        $this->customer = Customer::query()->firstOrFail();
        $this->ledger = app(LoyaltyLedger::class);
        $this->offers = app(SalesOffers::class);
        $this->ledger->adjust((int) $this->customer->id, '300', 'test grant');
    }

    /** @return array{0:string,1:int} */
    private function counterBill(): array
    {
        return [SalesInvoice::drillSourceType(), 9101];
    }

    public function test_the_counter_bill_gives_back_its_share_once_per_return_and_never_more_than_spent(): void
    {
        $this->shares(...$this->counterBill());
    }

    public function test_the_online_order_gives_back_its_share_the_same_way(): void
    {
        $this->shares('sales_order', 9201);
    }

    public function test_a_cancelled_spend_gives_nothing_back_on_a_later_return(): void
    {
        $id = (int) $this->customer->id;
        $this->ledger->redeem($id, '100', 'sales_order', 9301);
        $this->ledger->reverse('sales_order', 9301);
        $this->assertSame(0, bccomp('300', $this->ledger->balance($id), 4));

        $this->assertSame(0, bccomp('0', $this->offers->givePointsBack('sales_order', 9301, '1', 'sales_return', 77), 4));
        $this->assertSame(0, bccomp('300', $this->ledger->balance($id), 4));
    }

    public function test_a_cancel_after_a_partial_return_gives_back_only_the_rest(): void
    {
        $id = (int) $this->customer->id;
        $this->ledger->redeem($id, '100', 'sales_order', 9401);
        $this->offers->givePointsBack('sales_order', 9401, '0.3', 'sales_return', 88);
        $this->assertSame(0, bccomp('230', $this->ledger->balance($id), 4));

        $this->ledger->reverse('sales_order', 9401);
        $this->assertSame(0, bccomp('300', $this->ledger->balance($id), 4), '⛔ বাতিলে কেবল বাকি ৭০ — মোট খরচের বেশি নয়');
    }

    private function shares(string $type, int $sourceId): void
    {
        $id = (int) $this->customer->id;
        $this->ledger->redeem($id, '100', $type, $sourceId);
        $this->assertSame(0, bccomp('200', $this->ledger->balance($id), 4));

        // ⓘ ফেরত ১ — বিলের ৪০%: ৪০ পয়েন্ট ফেরে; একই ফেরত আবার — কিছু নয়
        $this->assertSame(0, bccomp('40', $this->offers->givePointsBack($type, $sourceId, '0.4', 'sales_return', 1), 4));
        $this->assertSame(0, bccomp('0', $this->offers->givePointsBack($type, $sourceId, '0.4', 'sales_return', 1), 4));
        $this->assertSame(0, bccomp('240', $this->ledger->balance($id), 4));

        // ⓘ ফেরত ২ — আরও ৮০% চাইলেও বাকি ৬০-এর বেশি নয়
        $this->assertSame(0, bccomp('60', $this->offers->givePointsBack($type, $sourceId, '0.8', 'sales_return', 2), 4));
        $this->assertSame(0, bccomp('300', $this->ledger->balance($id), 4));
        $this->assertSame(0, bccomp('0', $this->offers->givePointsBack($type, $sourceId, '1', 'sales_return', 3), 4));

        $this->assertSame(2, LoyaltyEntry::query()->where('kind', 'adjust')->where('source_type', 'sales_return')->count());
    }
}
