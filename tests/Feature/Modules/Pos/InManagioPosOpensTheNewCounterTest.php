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

    /**
     * ⭐ আদিতেও (abos সংস্করণ) POS মানেই নতুন কাউন্টার — অফিসের পুরনো সাদা পর্দা আর নেই
     *   (মালিক, ২৪ ডিসেম্বর ২০২৬: "রিটেইল ম্যানেজমেন্ট আলাদা মডিউল, সেলস আলাদা, ব্যাকএন্ডে ইঞ্জিন একটা")।
     */
    public function test_abos_sends_pos_to_the_counter_too(): void
    {
        config(['abos.edition' => 'abos']);
        $this->get(route('sales.pos.index', ['warehouse' => 5]))
            ->assertRedirect(route('sales.pos.index', ['counter' => 1, 'warehouse' => 5]));
    }

    public function test_managio_create_menu_starts_with_pos_and_the_purchase_counter(): void
    {
        config(['abos.edition' => 'managio']);
        $html = $this->get(route('inventory.product.index'))->assertOk()->getContent();
        // ⓘ "+"-এর POS সরাসরি কাউন্টারে (`counter=1`) — অফিসের পর্দা নেই, মাঝের redirect-ও নয়
        $pos = strpos($html, 'href="'.e(route('sales.pos.index', ['counter' => 1])).'"');
        $direct = strpos($html, route('sales.direct.create'));
        $this->assertNotFalse($pos, 'POS is missing from the create menu');
        $this->assertTrue($direct === false || $pos < $direct, 'POS must come first');
        $this->assertStringContainsString(route('pos.purchase'), $html);
    }

    /** ⭐ কাউন্টার থেকেই নতুন গ্রাহক — মোবাইল বাধ্যতামূলক, নাম-ঠিকানা ইচ্ছেমতো; চেনা মোবাইলে পুরনো গ্রাহকই (মালিক, ১৫ ডিসেম্বর ২০২৬) */
    public function test_the_counter_adds_a_customer_by_mobile_without_leaving_the_bill(): void
    {
        $first = $this->postJson(route('sales.pos.customer.store'), ['phone' => '01987-654321', 'name' => 'Counter Walk Buyer', 'address' => 'Mirpur 10'])
            ->assertCreated()->assertJsonPath('existing', false);
        $this->assertDatabaseHas('customers', ['id' => $first->json('id'), 'name_en' => 'Counter Walk Buyer', 'address_en' => 'Mirpur 10']);

        $this->postJson(route('sales.pos.customer.store'), ['phone' => '01987654321'])
            ->assertOk()->assertJsonPath('existing', true)->assertJsonPath('id', $first->json('id'));

        $bare = $this->postJson(route('sales.pos.customer.store'), ['phone' => '01555000111'])->assertCreated();
        $this->assertDatabaseHas('customers', ['id' => $bare->json('id'), 'name_en' => '01555000111']);

        $this->postJson(route('sales.pos.customer.store'), ['phone' => '', 'name' => 'No Mobile'])->assertUnprocessable()->assertJsonValidationErrors('phone');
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
