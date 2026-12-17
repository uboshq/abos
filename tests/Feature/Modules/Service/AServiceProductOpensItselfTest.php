<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Services\ServiceProducts;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সেবা পণ্যের কোড ফাঁকা থাকলে প্রথম দরকারে নিজে খোলে, একবারই; আগের পণ্যে হাত দেয় না ([[ServiceProducts]])।
 */
final class AServiceProductOpensItselfTest extends TestCase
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

    public function test_an_empty_code_opens_one_service_product_once_and_remembers_it(): void
    {
        $products = app(ServiceProducts::class);
        $first = $products->for('service.labour_code');
        $again = $products->for('service.labour_code');

        $this->assertTrue($first->isService());
        $this->assertSame($first->id, $again->id, 'দ্বিতীয়বার নতুন পণ্য নয়।');
        $this->assertSame($first->code, app(SettingsService::class)->get('service.labour_code'));
        $this->assertSame(1, Product::query()->where('code', 'SVC-LABOUR')->count());
    }

    public function test_a_goods_product_holding_the_code_is_left_alone(): void
    {
        $goods = Product::query()->firstOrFail();
        $goods->forceFill(['code' => 'SVC-TRIP'])->save();
        $before = $goods->fresh()->toArray();

        $trip = app(ServiceProducts::class)->for('service.trip_code');

        $this->assertSame('SVC-TRIP-2', $trip->code);
        $this->assertTrue($trip->isService());
        $this->assertSame($before, $goods->fresh()->toArray(), 'আগের পণ্যে হাত পড়েনি।');
    }

    public function test_a_wrong_code_set_by_the_owner_stops_instead_of_being_replaced(): void
    {
        $goods = Product::query()->firstOrFail();
        app(SettingsService::class)->set('service.diagnosis_code', $goods->code);

        $this->expectException(ValidationException::class);
        app(ServiceProducts::class)->for('service.diagnosis_code');
    }
}
