<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Services\SerialNumberService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ Property: ওয়ারেন্টির শেষ তারিখ = বেরোনোর দিন + দোকানের দিন (পুরনো যন্ত্র), বা + মাস (নতুন) — POS তালিকার ৬, ১১ ডিসেম্বর ২০২৬।
 *
 * ⓘ সূত্র একটাই, তাই অনেক মানে: ০ দিন মানে ওয়ারেন্টি নেই (দুই তারিখই খালি, "আজই শেষ" নয়); মাসের শেষ দিন, অধিবর্ষ,
 *   বছর পেরোনো। ⛔ পুরনো যন্ত্রে বিলের মাস খাটে না — দোকানের দিনই।
 */
final class AUsedDevicesWarrantyIsCountedInDaysTest extends TestCase
{
    use RefreshDatabase;

    private const NO = '490154203237518';

    /** @return iterable<string, array{string, int, ?string}> */
    public static function days(): iterable
    {
        yield 'none' => ['2027-03-10', 0, null];
        yield 'one day' => ['2027-03-10', 1, '2027-03-11'];
        yield 'a week over month end' => ['2027-01-28', 7, '2027-02-04'];
        yield 'fifteen into a leap February' => ['2028-02-20', 15, '2028-03-06'];
        yield 'thirty from the 31st' => ['2027-01-31', 30, '2027-03-02'];
        yield 'across the year' => ['2027-12-25', 30, '2028-01-24'];
        yield 'a year' => ['2027-06-01', 365, '2028-05-31'];
        yield 'the ceiling' => ['2027-06-01', 3650, '2037-05-29'];
    }

    /** @return iterable<string, array{string, int, ?string}> */
    public static function months(): iterable
    {
        yield 'none' => ['2027-03-10', 0, null];
        yield 'one' => ['2027-03-10', 1, '2027-04-10'];
        yield 'twelve' => ['2027-03-10', 12, '2028-03-10'];
        yield 'from the 31st' => ['2027-01-31', 1, '2027-03-03'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    #[DataProvider('days')]
    public function test_a_used_device_gets_the_shops_days_whatever_months_the_bill_says(string $on, int $days, ?string $until): void
    {
        $svc = app(SerialNumberService::class);
        UsedGrade::ensureFor();
        [$piece] = $svc->receive($this->phone(), [['no' => self::NO]], ['kind' => 'imei', 'item_condition' => 'used',
            'grade_id' => UsedGrade::query()->where('code', 'B')->value('id')]);
        $svc->passQc($piece, null, null, '1000', $days);

        [$sold] = $svc->issue([self::NO], ['issued_on' => $on, 'warranty_months' => 24]);

        $this->assertSame($until, $sold->warranty_to?->toDateString(), "⛔ {$on} + {$days} দিন");
        $this->assertSame($until === null ? null : $on, $sold->warranty_from?->toDateString());
    }

    #[DataProvider('months')]
    public function test_a_new_device_still_gets_the_bills_months(string $on, int $months, ?string $until): void
    {
        $svc = app(SerialNumberService::class);
        $svc->receive($this->phone(), [['no' => self::NO]], ['kind' => 'imei']);

        [$sold] = $svc->issue([self::NO], ['issued_on' => $on, 'warranty_months' => $months]);

        $this->assertSame($until, $sold->warranty_to?->toDateString(), "⛔ {$on} + {$months} মাস");
        $this->assertSame(SerialNumber::NEW, $sold->item_condition);
    }

    private function phone(): Product
    {
        $product = Product::query()->firstOrFail();
        $product->forceFill(['track_serial' => true])->save();

        return $product;
    }
}
