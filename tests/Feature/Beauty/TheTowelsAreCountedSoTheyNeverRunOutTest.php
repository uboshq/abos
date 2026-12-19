<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Beauty\Linen\LinenBook;
use App\Modules\Beauty\Models\Linen\LinenItem;
use App\Modules\Beauty\Models\Linen\LinenMove;
use App\Modules\Beauty\Models\Linen\LinenStock;
use App\Modules\Beauty\Support\BranchClock;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ তোয়ালে আর লন্ড্রি (পরিকল্পনা §13-70): পরিষ্কার → ময়লা → লন্ড্রি → পরিষ্কার, নতুন যোগ আর বাতিল; কোনো ঘর শূন্যের নিচে নয়;
 *   আজ কতটা গেল-এল দিন শাখার ঘড়িতে; পরিষ্কার কম-পক্ষের নিচে নামলে সতর্কতা; অন্য শাখায় লেখা যায় না।
 */
final class TheTowelsAreCountedSoTheyNeverRunOutTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->branch = (int) CompanyContext::branchId();
        $this->company = (int) $company->id;
    }

    private function stock(LinenItem $item): array
    {
        $s = LinenStock::query()->where('branch_id', $this->branch)->where('item_id', $item->id)->firstOrFail();

        return [$s->clean, $s->dirty, $s->at_laundry];
    }

    public function test_towels_move_between_clean_dirty_and_laundry_and_never_below_zero(): void
    {
        $this->post(route('beauty.linen.items.store'), ['name' => 'Hand towel', 'min_clean' => 30])->assertRedirect();
        $item = LinenItem::query()->sole();
        $move = fn (string $kind, int $qty) => $this->post(route('beauty.linen.move'), ['branch_id' => $this->branch, 'item_id' => $item->id, 'kind' => $kind, 'qty' => $qty]);

        $move('add', 50)->assertSessionHasNoErrors();
        $move('use', 25)->assertSessionHasNoErrors();
        $move('send', 20)->assertSessionHasNoErrors();
        $move('back', 15)->assertSessionHasNoErrors();
        $move('discard', 2)->assertSessionHasNoErrors();
        $this->assertSame([38, 5, 5], $this->stock($item));

        $move('send', 6)->assertSessionHasErrors('qty');
        $move('use', 39)->assertSessionHasErrors('qty');
        $this->assertSame([38, 5, 5], $this->stock($item), '⛔ ঘর শূন্যের নিচে নামল বা আধা চলাচল বসল।');
        $this->assertSame(5, LinenMove::query()->count());
        $this->assertSame([BranchClock::today($this->branch)->toDateString()], LinenMove::query()->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all());

        $this->get(route('beauty.linen.index'))->assertOk()->assertSee('data-linen-item="'.$item->public_id.'"', false)->assertDontSee('data-linen-low', false);
        $move('use', 10);
        $this->assertTrue(LinenBook::low($item->fresh(), LinenStock::query()->where('item_id', $item->id)->first()));
        $this->get(route('beauty.linen.index'))->assertOk()->assertSee('data-linen-low', false);

        // ⓘ বন্ধ করা জিনিসে আর চলাচল নয়
        $this->post(route('beauty.linen.items.update', ['item' => $item->public_id]), ['min_clean' => 30])->assertRedirect();
        $this->assertFalse($item->fresh()->active);
        $move('use', 1)->assertSessionHasErrors('item_id');
    }

    public function test_a_one_branch_person_cannot_count_another_branch_or_change_the_items(): void
    {
        $away = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $this->company)->whereKeyNot($this->branch)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $away, 'ডেমোতে দ্বিতীয় শাখা নেই।');
        $item = LinenItem::query()->create(['name' => 'Gown', 'min_clean' => 0, 'active' => true]);

        $clerk = User::factory()->create(['current_company_id' => $this->company]);
        $clerk->companies()->attach($this->company, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $this->company, 'user_id' => $clerk->id, 'scope_type' => UserDataScope::BRANCH, 'scope_id' => $this->branch]);
        app(DataScope::class)->forget();
        foreach (['beauty.view', 'beauty.linen.move'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.linen.move']);
        $this->actingAs($clerk);

        $this->post(route('beauty.linen.move'), ['branch_id' => $away, 'item_id' => $item->id, 'kind' => 'add', 'qty' => 5])->assertNotFound();
        $this->post(route('beauty.linen.move'), ['branch_id' => $this->branch, 'item_id' => $item->id, 'kind' => 'add', 'qty' => 5])->assertSessionHasNoErrors();
        $this->post(route('beauty.linen.items.store'), ['name' => 'Sheet', 'min_clean' => 1])->assertForbidden();
        $this->get(route('beauty.linen.index'))->assertOk()->assertDontSee('data-linen-items', false);
        $this->assertSame(1, LinenMove::query()->withoutGlobalScopes()->count());
    }
}
