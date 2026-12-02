<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Reports\DormantCustomerReport;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ অনেকদিন কেনেননি এমন গ্রাহক — বাকি রিপোর্টের তালিকা (মালিক, ২ ডিসেম্বর ২০২৬; [[DormantCustomerReport]])।
 *
 * হাতে মেলানো উদাহরণ ("পর্যন্ত" = আজ):
 *   ক   ১০০ দিন আগে 1000, ৫০ দিন আগে 2000 (VAT 200 → নিট 1800), ৫ দিন আগে খসড়া 999
 *       → ৩০ দিনে আছেন: ৫০ দিন, আগের ১৮০ দিনে 2800, মাসে 466.6667; ৬০ দিনে নেই (খসড়া গোনে না)
 *   খ   ১০ দিন আগে 500 → ৩০ দিনে নেই
 *   গ   ৪০০ দিন আগে 600, ২০০ দিন আগে 300 → ১৮০ দিনে আছেন: ২০০ দিন, আগের ১৮০ দিনে কেবল 300, মাসে 50
 *   ঘ   নিষ্ক্রিয়, ৩০০ দিন আগে 700 → কোথাও নেই
 */
final class TheCustomersWhoStoppedBuyingAreNamedTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_lapsed_customer_shows_the_last_bill_the_days_and_what_they_used_to_buy(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $ka = $this->customer('DRM-KA', true);
        $kha = $this->customer('DRM-KHA', true);
        $ga = $this->customer('DRM-GA', true);
        $gha = $this->customer('DRM-GHA', false);

        $this->bill($ka, 'DRM-1', 100, '1000');
        $this->bill($ka, 'DRM-2', 50, '2000', '200');
        $this->bill($ka, 'DRM-3', 5, '999', '0', DocumentStatus::DRAFT);
        $this->bill($kha, 'DRM-4', 10, '500');
        $this->bill($ga, 'DRM-5', 400, '600');
        $this->bill($ga, 'DRM-6', 200, '300');
        $this->bill($gha, 'DRM-7', 300, '700');

        $d30 = $this->ours('d30');
        $this->assertSame(['DRM-KA', 'DRM-GA'], array_keys($d30), '⛔ ৩০ দিনের তালিকায় ভুল গ্রাহক বা ভুল ক্রম (মাসে গড়, বড় থেকে ছোট)।');

        $row = $d30['DRM-KA'];
        $this->assertSame('DRM-2', $row['last_bill_no'], '⛔ শেষ বিল খসড়াটা ধরা হয়েছে, বা ভুল বিল।');
        $this->assertSame(now()->subDays(50)->toDateString(), (string) $row['last_bill_date']);
        $this->assertSame(50, (int) $row['days_idle'], '⛔ কত দিন ভুল।');
        $this->assertSame(0, bccomp((string) $row['bought_before'], '2800', 4), '⛔ আগের ১৮০ দিনের কেনা 1000 + 1800 নয়।');
        $this->assertSame(0, bccomp((string) $row['monthly_average'], '466.6667', 4), '⛔ মাসে গড় 2800 ÷ 6 নয়।');

        $this->assertSame(0, bccomp((string) $d30['DRM-GA']['bought_before'], '300', 4), '⛔ ১৮০ দিনের বাইরের বিলও গোনা হয়েছে।');
        $this->assertSame(0, bccomp((string) $d30['DRM-GA']['monthly_average'], '50', 4));

        $this->assertSame(['DRM-GA'], array_keys($this->ours('d60')), '⛔ ৬০ দিনে কেবল গ থাকার কথা।');
        $this->assertSame(['DRM-GA'], array_keys($this->ours('d180')), '⛔ ১৮০ দিনে কেবল গ থাকার কথা।');
        $this->assertSame(array_keys($d30), array_keys($this->ours(null)), '⛔ না বাছলে ৩০ দিন নয়।');

        $html = (string) $this->get(route('sales.report.show', ['slug' => 'dormant-customers']))->assertOk()->getContent();
        $this->assertStringContainsString(__('sales::menu.dormant_customers'), $html, '⛔ পর্দায় রিপোর্টের নাম নেই।');
        $this->assertStringContainsString('DRM-2', $html, '⛔ পর্দায় শেষ বিল নেই।');
    }

    /** @return array<string, array<string, mixed>> এই পরীক্ষার গ্রাহকেরা, কোড => সারি, রিপোর্টের ক্রমে */
    private function ours(?string $status): array
    {
        $codes = Customer::query()->where('code', 'like', 'DRM-%')->pluck('code', 'id');
        $rows = app(ReportEngine::class)->run(DormantCustomerReport::KEY, array_filter([
            'from' => now()->subYears(2)->toDateString(), 'to' => now()->toDateString(), 'idle_days' => $status,
        ]), perPage: 5000)->rows;

        $out = [];

        foreach ($rows as $r) {
            $r = (array) $r;

            if (isset($codes[(int) $r['customer_id']])) {
                $out[$codes[(int) $r['customer_id']]] = $r;
            }
        }

        return $out;
    }

    private function customer(string $code, bool $active): Customer
    {
        return Customer::query()->create(['code' => $code, 'name_en' => 'Lapsed '.$code, 'is_active' => $active]);
    }

    private function bill(Customer $customer, string $no, int $daysAgo, string $total, string $tax = '0', string $status = DocumentStatus::CONFIRMED): void
    {
        SalesInvoice::query()->create(['document_no' => $no, 'customer_id' => $customer->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => now()->subDays($daysAgo)->toDateString(),
            'due_on' => now()->toDateString(),
            'subtotal' => bcsub($total, $tax, 4), 'discount' => '0', 'tax' => $tax, 'total' => $total, 'status' => $status]);
    }
}
