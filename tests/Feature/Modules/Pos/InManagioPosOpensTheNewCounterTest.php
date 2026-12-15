<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Managio-তে মেনুর POS নতুন কাউন্টারে যায়, পুরনো অফিসের পর্দায় নয় (মালিক, ১৫ ডিসেম্বর ২০২৬: "Puraton counter dila keno?")।
 */
final class InManagioPosOpensTheNewCounterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
    }

    public function test_managio_sends_pos_to_the_counter(): void
    {
        config(['abos.edition' => 'managio']);
        $this->get(route('sales.pos.index', ['warehouse' => 5]))
            ->assertRedirect(route('sales.pos.index', ['counter' => 1, 'warehouse' => 5]));
    }

    public function test_abos_keeps_the_office_screen(): void
    {
        config(['abos.edition' => 'abos']);
        $this->get(route('sales.pos.index'))->assertOk();
    }

    public function test_managio_create_menu_starts_with_pos_and_the_purchase_counter(): void
    {
        config(['abos.edition' => 'managio']);
        $html = $this->get(route('inventory.product.index'))->assertOk()->getContent();
        $pos = strpos($html, 'href="'.route('sales.pos.index').'"');
        $direct = strpos($html, route('sales.direct.create'));
        $this->assertNotFalse($pos, 'POS is missing from the create menu');
        $this->assertTrue($direct === false || $pos < $direct, 'POS must come first');
        $this->assertStringContainsString(route('pos.purchase'), $html);
    }

    /** ⭐ কাউন্টার থেকেই নতুন গ্রাহক (মালিক, ১৫ ডিসেম্বর ২০২৬) */
    public function test_the_counter_adds_a_customer_without_leaving_the_bill(): void
    {
        $this->postJson(route('sales.pos.customer.store'), ['name_en' => 'Counter Walk Buyer', 'phone' => '01711-000999'])
            ->assertCreated()->assertJsonStructure(['id', 'name']);
        $this->assertDatabaseHas('customers', ['name_en' => 'Counter Walk Buyer']);
        $this->postJson(route('sales.pos.customer.store'), ['name_en' => ''])->assertUnprocessable();
    }

    /** ⭐ Managio-তে গ্রাহকের পয়েন্ট নেই — ফর্মে ঘর নেই, নামে পয়েন্ট নেই (মালিক, ১৫ ডিসেম্বর ২০২৬) */
    public function test_managio_customers_have_no_point(): void
    {
        config(['abos.edition' => 'managio']);
        $this->get(route('customer.create'))->assertOk()->assertDontSee('name="location_id"', false);
        $customer = \App\Modules\Customer\Models\Customer::query()->whereNotNull('location_id')->first();
        if ($customer !== null) {
            $this->assertSame($customer->name(), $customer->nameWithPoint());
        }
        config(['abos.edition' => 'abos']);
        $this->get(route('customer.create'))->assertOk()->assertSee('location_id', false);
    }
}
