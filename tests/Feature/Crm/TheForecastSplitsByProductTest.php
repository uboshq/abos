<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\Forecasts;
use App\Modules\Inventory\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৮ — পণ্য ধরে পাইপলাইন আর পূর্বাভাস ([[Forecasts::byProduct()]], [[ForecastController]])।
 *
 * ⓘ যা ধরে: সুযোগের পণ্য-সারি ধরে টাকা আর পরিমাণ; সারি না থাকলে "পণ্য নেই"; হারা সুযোগ বাদ; জন ধরে পূর্বাভাসের সঙ্গে মোট মেলে;
 *   কেবল-দেখার কর্মী নিজের ভাগই দেখেন, অন্যের পণ্যের নামও না।
 */
final class TheForecastSplitsByProductTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $rep;

    private User $other;

    private int $open;

    private int $lost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->rep = $this->person('Rep Rahim');
        $this->other = $this->person('Other Karim');
        $this->open = $this->stage('FPS-OPEN', 60, false);
        $this->lost = $this->stage('FPS-LOST', 0, true);
    }

    private function stage(string $code, int $probability, bool $lost): int
    {
        return DB::table('sal_opportunity_stages')->insertGetId([
            'company_id' => $this->company->id, 'code' => $code, 'name_en' => $code, 'probability' => $probability,
            'is_won' => false, 'is_lost' => $lost, 'is_active' => true, 'sort_order' => 90, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  list<array{0: int, 1: string, 2: string}>  $lines */
    private function deal(string $value, int $rep, array $lines, ?int $stage = null): int
    {
        $id = DB::table('sal_opportunities')->insertGetId([
            'public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'document_no' => 'OP-'.Str::random(6),
            'title' => 'Deal '.$value, 'stage_id' => $stage ?? $this->open, 'estimated_value' => $value, 'probability' => 60,
            'expected_close_date' => now()->startOfMonth()->addDays(10)->toDateString(), 'closed_at' => null, 'salesperson_user_id' => $rep,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as [$product, $qty, $lineValue]) {
            DB::table('sal_opportunity_lines')->insert([
                'public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'opportunity_id' => $id,
                'product_id' => $product, 'qty' => $qty, 'value' => $lineValue, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    public function test_money_and_qty_follow_the_products_and_add_up_to_the_forecast(): void
    {
        [$a, $b] = Product::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->orderBy('id')->limit(2)->pluck('id')->all();
        $this->deal('1500', $this->rep->id, [[$a, '2', '1000'], [$b, '1', '500']]);
        $this->deal('700', $this->other->id, [[$a, '1', '700']]);
        $this->deal('300', $this->rep->id, []);
        $this->deal('9999', $this->rep->id, [[$b, '9', '9999']], $this->lost);

        $rows = app(Forecasts::class)->byProduct($this->company->id, CarbonImmutable::now());

        $this->assertSame(1700.0, $rows[$a]['best_case']);
        $this->assertSame(3.0, $rows[$a]['qty']);
        $this->assertSame(2, $rows[$a]['deals']);
        $this->assertSame(500.0, $rows[$b]['best_case'], 'হারা সুযোগ গোনা হল');
        $this->assertSame(300.0, $rows[0]['best_case']);

        $byPerson = app(Forecasts::class)->month($this->company->id, CarbonImmutable::now());
        $this->assertSame(
            array_sum(array_column($byPerson, 'best_case')),
            array_sum(array_column($rows, 'best_case')),
        );
    }

    public function test_a_rep_sees_only_their_own_share(): void
    {
        $products = Product::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->orderBy('id')->limit(2)->get();
        $this->deal('1000', $this->rep->id, [[$products[0]->id, '1', '1000']]);
        $this->deal('700', $this->other->id, [[$products[1]->id, '1', '700']]);

        $this->actingAs($this->rep)->get(route('crm.forecast.products', ['person' => $this->other->id]))->assertOk()
            ->assertSee($products[0]->name())->assertDontSee($products[1]->name());

        $this->assertArrayNotHasKey($products[1]->id, app(Forecasts::class)->byProduct($this->company->id, CarbonImmutable::now(), $this->rep->id));
    }

    private function person(string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('crm.forecast.view', 'web');
        $user->givePermissionTo('crm.forecast.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
