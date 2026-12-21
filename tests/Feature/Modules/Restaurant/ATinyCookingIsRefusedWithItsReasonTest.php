<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Restaurant\Models\Production;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\RecipeLine;
use App\Modules\Restaurant\Services\ProductionService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A cooking so small that an ingredient comes to less than 0.0001 (stock's last decimal) - CO, 20 Dec 2026.
 *
 * What was broken: 0.0001 servings of a 0.0001 line needs 0.00000001. needsFor() dropped it at 6 decimals, so the
 * food would go into the store with that ingredient never taken; a need between 4 and 6 decimals reached the cost
 * layer's RuntimeException, a 500 on the confirm button. Now the cooking is refused with its reason, the paper
 * stays a draft and no stock moves.
 */
final class ATinyCookingIsRefusedWithItsReasonTest extends TestCase
{
    use RefreshDatabase;

    private int $made = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        // ⓘ রেস্টুরেন্টের পাতা মডিউল চালু থাকলেই খোলে — বন্ধ থাকলে ৪০৪, তাই নিশ্চিতের বোতাম পরখ করা যেত না (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)
        app(\App\Core\Services\SettingsService::class)->set('restaurant.enabled', true);
    }

    public function test_a_need_below_the_last_stock_decimal_is_refused_not_dropped_and_not_a_500(): void
    {
        foreach (['0.0001', '0.001'] as $servings) {
            // 0.0001 x 0.0001 = 0.00000001 (dropped at 6 decimals); 0.001 x 0.001 = 0.000001 (kept at 6, zero at 4)
            $production = app(ProductionService::class)->create([
                'recipe_id' => $this->aRecipe($servings)->id, 'qty' => $servings, 'trx_date' => now()->toDateString(),
            ]);

            try {
                app(ProductionService::class)->confirm($production->fresh());
                $this->fail('A cooking of '.$servings.' went through with an ingredient below 0.0001.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('qty', $e->errors());
                $this->assertStringContainsString('0.0001', $e->errors()['qty'][0]);
            }

            $this->assertSame(DocumentStatus::DRAFT, $production->fresh()->status);
            $this->assertSame(0, StockMovement::query()->where('source_type', Production::STOCK_SOURCE)->where('source_id', $production->id)->count(),
                'Stock moved for a refused cooking.');
        }
    }

    public function test_the_confirm_button_shows_the_reason(): void
    {
        $production = app(ProductionService::class)->create([
            'recipe_id' => $this->aRecipe('0.0001')->id, 'qty' => '0.0001', 'trx_date' => now()->toDateString(),
        ]);

        $this->from(route('restaurant.production.show', $production->id))
            ->post(route('restaurant.production.confirm', $production->id))
            ->assertRedirect(route('restaurant.production.show', $production->id))
            ->assertSessionHasErrors('qty');
        $this->assertSame(DocumentStatus::DRAFT, $production->fresh()->status);
    }

    public function test_a_line_written_as_zero_on_purpose_is_still_skipped(): void
    {
        $recipe = $this->aRecipe('1');
        $extra = Product::query()->whereNotIn('id', $recipe->lines->pluck('product_id')->push($recipe->product_id))->orderBy('id')->firstOrFail();
        RecipeLine::query()->create(['company_id' => CompanyContext::id(), 'recipe_id' => $recipe->id, 'product_id' => $extra->id, 'qty' => '0', 'sort' => 1]);

        $production = app(ProductionService::class)->create(['recipe_id' => $recipe->id, 'qty' => '2', 'trx_date' => now()->toDateString()]);
        app(ProductionService::class)->confirm($production->fresh());

        $this->assertSame(DocumentStatus::CONFIRMED, $production->fresh()->status, 'A zero line must not block a normal cooking.');
    }

    private function aRecipe(string $lineQty): Recipe
    {
        $products = Product::query()->orderBy('id')->skip($this->made * 2)->take(2)->get();
        $this->made++;
        $this->assertCount(2, $products, 'The demo has too few products - this test checks nothing.');
        $products[0]->forceFill(['track_batch' => false])->save();

        $recipe = Recipe::query()->create(['company_id' => CompanyContext::id(), 'product_id' => $products[0]->id, 'kind' => 'cooked',
            'yield_qty' => '1', 'is_active' => true]);
        RecipeLine::query()->create(['company_id' => CompanyContext::id(), 'recipe_id' => $recipe->id, 'product_id' => $products[1]->id,
            'qty' => $lineQty, 'sort' => 0]);

        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $stock = app(StockService::class);
        $stock->move(product: $products[1], warehouse: $warehouse, sourceType: 'purchase_bill', sourceId: 9100 + $this->made, unplaced: '500');
        $stock->place(product: $products[1], warehouse: $warehouse, qty: '500', sourceType: 'purchase_bill', sourceId: 9100 + $this->made);

        return $recipe->fresh(['lines.product']);
    }
}
