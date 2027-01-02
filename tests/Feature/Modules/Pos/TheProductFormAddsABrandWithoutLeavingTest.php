<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Services\FormBranchPin;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\MasterData\Models\ProductCategory;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ পণ্যের ফর্মের "+" — নতুন শ্রেণি/ব্র্যান্ড ফর্ম না ছেড়ে (রিটেইল ম্যানেজমেন্ট, মালিকের ok করা নমুনা ২, পর্দা ৪; ১২ ডিসেম্বর ২০২৬)।
 * ⛔ দরজা পুরনোটাই: মাস্টার-তালিকার চাবি ছাড়া নয়, একই নামে দুইবার নয়; ABOS/আদির ফর্ম বদলায় না।
 */
class TheProductFormAddsABrandWithoutLeavingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    private function owner(): User
    {
        return User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    private function jsonHeaders(): array
    {
        return ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    public function test_managio_shows_the_plus_beside_the_category_and_abos_does_not(): void
    {
        config(['abos.edition' => 'managio']);
        $html = (string) $this->actingAs($this->owner())->get(route('inventory.product.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-quick-add="category"', $html);
        $this->assertStringContainsString(route('master_data.product_category.store'), $html);

        config(['abos.edition' => 'abos']);
        $html = (string) $this->actingAs($this->owner())->get(route('inventory.product.create'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-quick-add', $html);
    }

    public function test_the_plus_creates_the_row_and_answers_its_id_and_name(): void
    {
        $response = $this->actingAs($this->owner())->withHeaders($this->jsonHeaders())
            ->postJson(route('master_data.product_category.store'), ['name_en' => 'Feature phones', 'name_bn' => 'ফিচার ফোন'])
            ->assertCreated();

        $row = ProductCategory::query()->where('name_en', 'Feature phones')->firstOrFail();
        $this->assertSame($row->getKey(), $response->json('id'));
        $this->assertNotSame('', (string) $response->json('name'));
        $this->assertNotSame('', (string) $row->code, '⛔ কোড নিজে বসেনি — পুরনো দরজার নিয়ম ভেঙেছে।');
    }

    public function test_the_same_name_twice_is_refused_in_words(): void
    {
        $this->actingAs($this->owner())->withHeaders($this->jsonHeaders())
            ->postJson(route('master_data.product_category.store'), ['name_en' => 'Chargers'])->assertCreated();

        $this->actingAs($this->owner())->withHeaders($this->jsonHeaders())
            ->postJson(route('master_data.product_category.store'), ['name_en' => 'Chargers'])->assertStatus(422);

        $this->assertSame(1, ProductCategory::query()->where('name_en', 'Chargers')->count());
    }

    /** ⛔ মালিকের ছবি, 31 Dec 2026: "+ New brand" লাইভে থামত — ছাড়ের জানালা শেষ, আর ছোট ঘরটা শাখার ছাপ পাঠাত না */
    public function test_with_the_branch_guard_strict_the_page_has_the_stamp_and_a_stamped_row_lands(): void
    {
        config(['abos.edition' => 'managio', 'abos.branch_pin.grace_until' => '']);
        $this->actingAs($this->owner());
        $html = (string) $this->get(route('inventory.product.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="'.FormBranchPin::FIELD.'" value="([^"]+)"/', $html);
        preg_match('/name="'.FormBranchPin::FIELD.'" value="([^"]+)"/', $html, $found);

        foreach (['master_data.brand.store' => 'Excel', 'master_data.product_category.store' => 'Fast chargers'] as $door => $name) {
            $this->withHeaders($this->jsonHeaders())->postJson(route($door), ['name_en' => $name])->assertStatus(409);
            $this->withHeaders($this->jsonHeaders())->postJson(route($door), [FormBranchPin::FIELD => $found[1], 'name_en' => $name, 'name_bn' => ''])->assertCreated();
        }
    }

    public function test_without_the_master_list_key_nothing_is_added(): void
    {
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        $clerk->givePermissionTo(Permission::findOrCreate('master_data.view', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($clerk->fresh())->withHeaders($this->jsonHeaders())
            ->postJson(route('master_data.product_category.store'), ['name_en' => 'Cases'])->assertForbidden();
        $this->assertSame(0, ProductCategory::query()->where('name_en', 'Cases')->count());
    }
}
