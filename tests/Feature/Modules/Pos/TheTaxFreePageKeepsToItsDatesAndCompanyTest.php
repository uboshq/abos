<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterVat;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ ভ্যাট ছাড়ের পাতা (`pos.tax_free`) — [[RetailBooksController::taxFree()]] আর [[CounterVat::exemption()]]-এর কিনারা।
 *
 * ⓘ যা ধরে: তারিখের সীমার বাইরের বিল আসে না (সীমা উল্টে দিলেও ঠিক); বাতিল বিল আসে না; অন্য কোম্পানির বিল আসে না;
 *   কূটনৈতিক/পর্যটক/রপ্তানিতে কাগজ নেই = লাল, কাগজ থাকলে লাল নয়; ছাড়ের পণ্যে কাগজ লাগে না, লালও নয়;
 *   ভ্যাট "exempt" না হলে কারণ আর কাগজ দুটোই খালি।
 */
final class TheTaxFreePageKeepsToItsDatesAndCompanyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->firstOrFail();
    }

    public function test_only_bills_inside_the_dates_are_listed(): void
    {
        $today = $this->bill('diplomatic', 'DIP-1', now()->toDateString());
        $old = $this->bill('diplomatic', 'DIP-2', now()->subDays(40)->toDateString());

        $this->assertListed($this->rows(), $today);
        $this->assertNotListed($this->rows(), $old, 'ডিফল্ট ৩০ দিনের বাইরে।');

        $from = now()->subDays(45)->toDateString();
        $to = now()->subDays(35)->toDateString();
        $window = $this->rows(['from' => $from, 'to' => $to]);
        $this->assertListed($window, $old);
        $this->assertNotListed($window, $today);

        $this->assertListed($this->rows(['from' => $to, 'to' => $from]), $old, 'উল্টো সীমাও সোজা করে পড়ে।');
    }

    public function test_a_cancelled_bill_is_not_listed(): void
    {
        $bill = $this->bill('export', 'EXP-1');
        $bill->forceFill(['cancelled_at' => now()])->saveQuietly();

        $this->assertNotListed($this->rows(), $bill);
    }

    public function test_another_companys_bill_is_not_listed(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $bill = $this->bill('tourist', 'TRS-1');
        DB::table('sales_invoices')->where('id', $bill->id)->update(['company_id' => $other->id]);

        $this->assertNotListed($this->rows(), $bill);
    }

    /** @return array<string, array{string}> */
    public static function reasonsWithPaper(): array
    {
        return ['diplomatic' => ['diplomatic'], 'tourist' => ['tourist'], 'export' => ['export']];
    }

    #[DataProvider('reasonsWithPaper')]
    public function test_a_missing_paper_is_red_and_a_present_one_is_not(string $reason): void
    {
        $without = $this->bill($reason, null);
        $with = $this->bill($reason, 'REF-'.$reason);
        $rows = $this->rows();

        $this->assertSame('bad', $this->row($rows, $without)[4]['tone']);
        $this->assertNull($this->row($rows, $with)[4]['tone']);
        $this->assertSame('REF-'.$reason, $this->row($rows, $with)[4]['text']);
    }

    public function test_exempt_goods_without_a_paper_is_not_red(): void
    {
        $bill = $this->bill('exempt_goods', null);

        $cell = $this->row($this->rows(), $bill)[4];
        $this->assertNull($cell['tone']);
        $this->assertSame('—', $cell['text']);
    }

    /** @return array<string, array{string|null}> */
    public static function otherModes(): array
    {
        return ['exclusive' => ['exclusive'], 'inclusive' => ['inclusive'], 'blank' => [''], 'missing' => [null]];
    }

    #[DataProvider('otherModes')]
    public function test_a_mode_other_than_exempt_keeps_neither_reason_nor_paper(?string $mode): void
    {
        $data = ['vat_exempt_reason' => 'diplomatic', 'vat_exempt_ref' => 'DIP-9'];
        if ($mode !== null) {
            $data['vat_mode'] = $mode;
        }

        $this->assertSame(['vat_exempt_reason' => null, 'vat_exempt_ref' => null], CounterVat::exemption($data));
    }

    public function test_exempt_keeps_a_known_reason_and_a_trimmed_paper_only(): void
    {
        $this->assertSame(['vat_exempt_reason' => 'export', 'vat_exempt_ref' => 'EXP-7'],
            CounterVat::exemption(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'export', 'vat_exempt_ref' => '  EXP-7 ']));
        $this->assertSame(['vat_exempt_reason' => null, 'vat_exempt_ref' => null],
            CounterVat::exemption(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'friendly', 'vat_exempt_ref' => '   ']));
    }

    private function bill(string $reason, ?string $ref, ?string $date = null): SalesInvoice
    {
        $bill = new SalesInvoice;
        $bill->forceFill([
            'document_no' => 'TF-'.uniqid(), 'customer_id' => $this->customer->id, 'branch_id' => CompanyContext::branchId(),
            'trx_date' => $date ?? now()->toDateString(), 'due_on' => $date ?? now()->toDateString(),
            'subtotal' => '500', 'discount' => '0', 'tax' => '0', 'total' => '500', 'status' => DocumentStatus::CONFIRMED,
            'vat_exempt_reason' => $reason, 'vat_exempt_ref' => $ref,
        ])->save();

        return $bill->fresh();
    }

    /** @param  array<string, string>  $query */
    private function rows(array $query = []): Collection
    {
        return collect($this->get(route('pos.tax_free', $query))->assertOk()->viewData('rows'));
    }

    /** @return array<int, mixed>|null */
    private function find(Collection $rows, SalesInvoice $bill): ?array
    {
        return $rows->first(fn ($r) => ($r[0]['text'] ?? null) === $bill->document_no);
    }

    /** @return array<int, mixed> */
    private function row(Collection $rows, SalesInvoice $bill): array
    {
        $row = $this->find($rows, $bill);
        $this->assertNotNull($row, $bill->document_no.' পাতায় নেই।');

        return $row;
    }

    private function assertListed(Collection $rows, SalesInvoice $bill, string $why = ''): void
    {
        $this->assertNotNull($this->find($rows, $bill), trim($bill->document_no.' থাকার কথা। '.$why));
    }

    private function assertNotListed(Collection $rows, SalesInvoice $bill, string $why = ''): void
    {
        $this->assertNull($this->find($rows, $bill), trim($bill->document_no.' থাকার কথা নয়। '.$why));
    }
}
