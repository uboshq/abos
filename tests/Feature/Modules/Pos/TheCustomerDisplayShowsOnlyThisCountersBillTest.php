<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Pos\Support\CustomerDisplayState;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ ক্রেতার দিকের ডিসপ্লে — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা "ক্রেতার-ডিসপ্লে-নমুনা.html", "ওকে")।
 *
 * ⛔ পাশের লোকের চোখের সামনে কেবল এই বিল: কেনা দাম, লাভ, মজুদ, পুরনো বাকি কখনো নয়; অন্য কাউন্টারের বিলও নয়।
 * ⛔ কাউন্টারের চাবি ছাড়া পাতা খোলে না।
 */
class TheCustomerDisplayShowsOnlyThisCountersBillTest extends TestCase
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

    /** @return array<string, mixed> */
    private function sale(): array
    {
        return [
            'phase' => 'sale',
            'bill_no' => 'POS-24817',
            'customer' => ['name' => 'রফিকুল ইসলাম', 'tier' => 'গোল্ড', 'due' => '5000', 'phone' => '01711000000'],
            'cost_total' => '21000',
            'lines' => [[
                'name' => 'Redmi Note 14', 'detail' => 'IMEI 866941072315027', 'colour' => ['name' => 'নীল', 'swatch' => '#2F5BD3'],
                'qty' => '1', 'unit_price' => '27,500', 'amount' => '27500', 'discount' => '0', 'fresh' => true,
                'cost' => '21000', 'profit' => '6500', 'stock' => '7',
            ]],
            'totals' => ['pieces' => '1', 'gross' => '27500', 'discount' => '0', 'points' => '0', 'payable' => '27500', 'profit' => '6500'],
            'points' => ['earn' => '27', 'balance' => '1240'],
        ];
    }

    public function test_the_display_needs_the_counter_key(): void
    {
        $stranger = $this->person([]);
        $this->actingAs($stranger)->get(route('pos.display'))->assertForbidden();
        $this->actingAs($stranger)->post(route('pos.display.push'), $this->sale())->assertForbidden();

        $clerk = $this->person(['pos.view']);
        $html = (string) $this->actingAs($clerk)->get(route('pos.display'))->assertOk()->getContent();
        $this->assertStringContainsString('data-customer-display-root', $html);
        $this->assertStringContainsString('customerDisplay(', $html);
        // ⓘ নিজের খোল — মেনু নেই
        $this->assertStringNotContainsString('data-menu-fold-nav', $html);
    }

    public function test_the_counter_sends_its_cart_and_only_the_shown_fields_come_back(): void
    {
        $clerk = $this->person(['pos.view']);

        $this->actingAs($clerk)->postJson(route('pos.display.push'), $this->sale())->assertNoContent();
        $state = $this->actingAs($clerk)->getJson(route('pos.display.state'))->assertOk()->json();

        $this->assertSame('sale', $state['phase']);
        $this->assertSame('27500', $state['totals']['payable']);
        $this->assertSame('27500', $state['lines'][0]['unit_price'], 'কমা বাদ দিয়ে টাকা');
        $this->assertSame('#2f5bd3', $state['lines'][0]['colour']['swatch']);
        $this->assertSame(['name' => 'রফিকুল ইসলাম', 'tier' => 'গোল্ড'], $state['customer']);

        $json = json_encode($state, JSON_UNESCAPED_UNICODE);
        foreach (['21000', '6500', 'cost', 'profit', 'stock', '5000', '01711000000'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $json, "⛔ ডিসপ্লেতে গেছে: {$secret}");
        }
    }

    public function test_another_counter_never_sees_this_bill(): void
    {
        $this->actingAs($this->person(['pos.view']))->postJson(route('pos.display.push'), $this->sale())->assertNoContent();

        $state = $this->actingAs($this->person(['pos.view']))->getJson(route('pos.display.state'))->assertOk()->json();
        $this->assertSame(['phase' => 'idle'], $state);
    }

    public function test_a_bangla_qr_becomes_a_picture_and_anything_else_is_dropped(): void
    {
        $clerk = $this->person(['pos.view']);
        $payload = '00020101021226280012bd.com.bkash0108017110005204599953030505406327505802BD5913SMART MOBILE6005DHAKA6304ABCD';

        $this->actingAs($clerk)->postJson(route('pos.display.push'), $this->sale() + ['qr' => $payload])->assertNoContent();
        $state = $this->actingAs($clerk)->getJson(route('pos.display.state'))->json();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $state['qr_src']);

        $this->actingAs($clerk)->postJson(route('pos.display.push'), $this->sale() + ['qr' => '<script>alert(1)</script>'])->assertNoContent();
        $state = $this->actingAs($clerk)->getJson(route('pos.display.state'))->json();
        $this->assertNull($state['qr']);
        $this->assertArrayNotHasKey('qr_src', $state);
    }

    public function test_the_whitelist_caps_lines_text_and_money(): void
    {
        $line = ['name' => str_repeat('ক', 500), 'qty' => '1', 'unit_price' => '1e9', 'amount' => '10', 'discount' => '-5x'];
        $state = CustomerDisplayState::clean([
            'phase' => 'paid',
            'lines' => array_fill(0, 200, $line),
            'paid' => ['parts' => array_fill(0, 20, ['label' => 'নগদ', 'amount' => '100']), 'change' => '10'],
        ]);

        $this->assertCount(CustomerDisplayState::MAX_LINES, $state['lines']);
        $this->assertSame(120, mb_strlen($state['lines'][0]['name']));
        $this->assertSame('0', $state['lines'][0]['unit_price'], '⛔ 1e9 টাকা নয়');
        $this->assertSame('0', $state['lines'][0]['discount']);
        $this->assertCount(CustomerDisplayState::MAX_PARTS, $state['paid']['parts']);
        $this->assertSame(['phase' => 'idle'], CustomerDisplayState::clean(['phase' => 'hack', 'lines' => [$line]]));
    }
}
