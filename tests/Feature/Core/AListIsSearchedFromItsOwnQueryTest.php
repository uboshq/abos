<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\Standard;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * ⭐ খোঁজার ঘর আর খোঁজা একসাথে বসে ([[FindBox]]; মালিক, ২ জানুয়ারি ২০২৭: "প্রত্যেকটা তালিকাতে … সার্চ দিবা")।
 */
final class AListIsSearchedFromItsOwnQueryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function ask(string $words): void
    {
        $this->app->instance('request', Request::create('/x', 'GET', ['q' => $words]));
    }

    public function test_it_finds_by_the_papers_own_column_and_by_the_name_behind_a_relation(): void
    {
        $customers = Customer::query()->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $customers);
        [$a, $b] = [$customers[0], $customers[1]];
        $a->forceFill(['name_en' => 'Zebra Crossing Store'])->save();
        $listed = fn (array $find): array => Customer::query()->tap(Standard::on(find: $find))->pluck('id')->map(intval(...))->all();

        $this->ask('zebra cross');
        $this->assertSame([(int) $a->id], $listed(['code', 'name_en']));
        $this->assertTrue(FindBox::forBar(false), '⛔ খোঁজে, কিন্তু ঘর নেই।');
        $this->assertFalse(FindBox::forBar(false, hasPanel: false), 'শিরোনামের বারে ঘর নয়।');

        // ⓘ `%` আর `_` লেখাই, সব-মেলানো চিহ্ন নয়
        $this->ask('%');
        $this->assertSame([], $listed(['code', 'name_en']));

        $invoice = SalesInvoice::query()->first();
        if ($invoice !== null) {
            $invoice->forceFill(['customer_id' => $a->id])->saveQuietly();
            SalesInvoice::query()->whereKeyNot($invoice->id)->update(['customer_id' => $b->id]);
            $this->ask('Zebra');
            $this->assertSame([$invoice->id], SalesInvoice::query()->tap(Standard::on(find: ['document_no', 'customer']))->pluck('id')->all());
        }
    }

    public function test_a_list_that_cannot_search_has_no_box_and_an_empty_box_hides_nothing(): void
    {
        $this->ask('');
        $all = Customer::query()->count();
        $this->assertSame($all, Customer::query()->tap(Standard::on(dates: 'created_at'))->count());
        $this->assertFalse(FindBox::forBar(false));
        $this->assertSame($all, Customer::query()->tap(Standard::on(find: ['code']))->count());
    }
}
