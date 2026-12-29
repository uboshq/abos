<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListDates;
use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ তালিকার তারিখের ছাঁকনি সূচক ধরে চলে, আর শেষ দিনের শেষ মিনিটের সারিও রাখে — নিরীক্ষা §৫, ৩০ ডিসেম্বর ২০২৬ ([[ListDates::within()]])।
 *
 * ⓘ দুই ধরনের কলামেই: `datetime` (`created_at`) আর `date` (`starts_on`)।
 */
final class TheListDateFilterKeepsTheIndexAndTheLastDayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_and_the_last_minute_stay_in_and_the_neighbours_stay_out(): void
    {
        $this->seed(DemoSeeder::class);
        $row = (array) DB::table('companies')->where('code', 'TDEPOT')->first();
        unset($row['id'], $row['public_id']);

        foreach (['2026-03-09 23:59:59' => 'ZZ-BEFORE', '2026-03-10 00:00:00' => 'ZZ-FIRST', '2026-03-12 23:59:59' => 'ZZ-LAST', '2026-03-13 00:00:00' => 'ZZ-AFTER'] as $at => $code) {
            DB::table('companies')->insert(['code' => $code, 'created_at' => $at, 'public_id' => (string) Str::uuid()] + $row);
        }

        $ask = fn (array $query) => ListDates::narrow(Company::query()->withoutGlobalScopes()->where('code', 'like', 'ZZ-%'), Request::create('/', 'GET', $query))
            ->orderBy('created_at')->pluck('code')->all();

        $this->assertSame(['ZZ-FIRST', 'ZZ-LAST'], $ask(['from' => '2026-03-10', 'to' => '2026-03-12']));
        $this->assertSame(['ZZ-FIRST', 'ZZ-LAST'], $ask(['from' => '10-03-2026', 'to' => '12-03-2026']), '⛔ dd-mm-yyyy লেখা তারিখ মানেনি।');
        $this->assertSame(['ZZ-LAST', 'ZZ-AFTER'], $ask(['from' => '2026-03-11']));
        $this->assertCount(4, $ask(['from' => '2026-02-31', 'to' => 'কাল']), '⛔ নেই এমন তারিখে তালিকা ছেঁটেছে।');
    }

    public function test_a_plain_date_column_keeps_its_own_first_and_last_day(): void
    {
        $this->seed(DemoSeeder::class);
        $day = substr((string) DB::table('financial_years')->min('starts_on'), 0, 10);
        $on = DB::table('financial_years')->where('starts_on', $day)->count();
        $this->assertGreaterThan(0, $on);

        $this->assertSame($on, ListDates::within(DB::table('financial_years'), 'starts_on', $day, $day)->count());
    }

    public function test_neither_door_wraps_the_column_in_a_function(): void
    {
        $narrowed = ListDates::narrow(Company::query(), Request::create('/', 'GET', ['from' => '2026-03-10', 'to' => '2026-03-12']))->toSql();
        $ranged = Company::query();
        Columns::set([Columns::between('তারিখ', 'created_at')])->apply($ranged, Request::create('/', 'GET', ['from' => '2026-03-10', 'to' => '2026-03-12']));

        foreach ([$narrowed, $ranged->toSql()] as $sql) {
            $this->assertStringContainsString('`created_at` >=', $sql);
            $this->assertStringContainsString('`created_at` <', $sql);
            $this->assertStringNotContainsStringIgnoringCase('date(', $sql);
        }
    }
}
