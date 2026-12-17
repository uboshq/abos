<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ পুরনো MRP — কেবল এক দাম থেকে আরেক দামে গেলে ([[Product::booted()]]; CO ce36ec4eb, Apollo রিভিউয়ের চ)।
 * ⛔ MRP মুছে খালি করলে আগে old_mrp = আগেরটা বসত, আর কাউন্টারে "পুরনো MRP" দেখাত অথচ নতুনটা নেই।
 */
final class AnEmptiedMrpKeepsNoOldMrpTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->product = Product::query()->firstOrFail();
        $this->product->forceFill(['mrp' => '720', 'old_mrp' => null, 'mrp_changed_on' => null])->save();
    }

    public function test_720_to_750_keeps_720_as_the_old_mrp_with_the_day(): void
    {
        $this->product->forceFill(['mrp' => '750'])->save();
        $this->product->refresh();

        $this->assertSame(0, bccomp('720', (string) $this->product->old_mrp, 4));
        $this->assertSame(now()->toDateString(), $this->product->mrp_changed_on?->toDateString());
    }

    public function test_720_to_empty_leaves_old_mrp_and_its_day_alone(): void
    {
        $this->product->forceFill(['mrp' => null])->save();
        $this->product->refresh();

        $this->assertNull($this->product->old_mrp, '⛔ MRP মুছতেই পুরনো MRP বসল।');
        $this->assertNull($this->product->mrp_changed_on);
    }

    public function test_an_earlier_change_survives_a_later_emptying(): void
    {
        $this->product->forceFill(['mrp' => '750'])->save();
        $day = now()->toDateString();

        $this->travel(3)->days();
        $this->product->refresh()->forceFill(['mrp' => null])->save();
        $this->product->refresh();

        $this->assertSame(0, bccomp('720', (string) $this->product->old_mrp, 4), '⛔ খালি করায় আগের বদলের পুরনো MRP হারাল বা বদলাল।');
        $this->assertSame($day, $this->product->mrp_changed_on?->toDateString(), '⛔ খালি করার দিনটা বদলের দিন হয়ে বসল।');
    }
}
