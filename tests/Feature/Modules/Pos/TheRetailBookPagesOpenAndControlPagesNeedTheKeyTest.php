<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ রিটেইলের নতুন পাতাগুলো (১৭ ডিসেম্বর ২০২৬) খোলে; নিয়ন্ত্রণের পাতা কেবল `pos.settings.manage` চাবিতে।
 *
 * ভাঙার উপায়:
 * - কোনো পাতার ভিউ/কন্ট্রোলার ভাঙলে — মালিকের ২০০ পরীক্ষা লাল।
 * - [[RetailBooksController::control()]] ডাকা সরালে, বা [[BusinessKindController]]/[[EmiPlanController]]-এর
 *   `can:pos.settings.manage` সরালে — কেবল-দেখার চাবির ৪০৩ পরীক্ষা লাল।
 * - সাধারণ পাতায় ভুল করে নিয়ন্ত্রণের চাবি চাইলে — কেবল-দেখার চাবির ২০০ পরীক্ষা লাল।
 */
final class TheRetailBookPagesOpenAndControlPagesNeedTheKeyTest extends TestCase
{
    use RefreshDatabase;

    /** সবার জন্য খোলা — `pos.view` যথেষ্ট */
    private const OPEN = ['pos.receipts', 'pos.e_receipts', 'pos.held_bills', 'pos.cash_in_out', 'pos.registers',
        'pos.reorder', 'pos.warranty', 'pos.mushak_63', 'pos.feedback'];

    /** নিয়ন্ত্রণের পাতা — `pos.settings.manage` লাগে */
    private const CONTROL = ['pos.void_audit', 'pos.cash_variance', 'pos.cashiers', 'pos.manager_override',
        'pos.loss_prevention', 'pos.kinds', 'pos.emi_plans', 'pos.card_machines',
        // ⓘ স্টোর ক্রেডিট দেওয়ার পাতা — টাকার দায় খোলে, তাই নিয়ন্ত্রণের চাবি (টেস্ট-ফাঁক খোঁজা, ২০ ডিসেম্বর ২০২৬)
        'pos.store_credit.create'];

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_the_owner_opens_every_new_page(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        foreach ([...self::OPEN, ...self::CONTROL] as $name) {
            $this->assertSame(200, $this->actingAs($owner)->get(route($name))->getStatusCode(), "⛔ {$name} মালিকের জন্য খোলে না।");
        }
    }

    public function test_the_viewing_key_opens_the_everyday_pages(): void
    {
        $clerk = $this->person(['pos.view']);

        foreach (self::OPEN as $name) {
            $this->assertSame(200, $this->actingAs($clerk)->get(route($name))->getStatusCode(), "⛔ {$name} কেবল দেখার চাবিতে খোলে না।");
        }
    }

    public function test_the_viewing_key_alone_does_not_open_a_control_page(): void
    {
        $clerk = $this->person(['pos.view']);

        foreach (self::CONTROL as $name) {
            $this->assertSame(403, $this->actingAs($clerk)->get(route($name))->getStatusCode(), "⛔ {$name} নিয়ন্ত্রণের চাবি ছাড়াই খুলল।");
        }
    }

    public function test_the_control_key_opens_the_control_pages(): void
    {
        $manager = $this->person(['pos.view', 'pos.settings.manage']);

        foreach (self::CONTROL as $name) {
            $this->assertSame(200, $this->actingAs($manager)->get(route($name))->getStatusCode(), "⛔ {$name} নিয়ন্ত্রণের চাবিতেও খোলে না।");
        }
    }
}
