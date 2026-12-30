<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ রিটেইল সেটিং — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২, পর্দা ৬: রসিদের মাপ, ড্রয়ার, ওজনের মেশিন, টাকার সীমা)।
 * ⛔ আলাদা চাবি (কাউন্টার দেখার চাবিতে নয়); যা বদলায়নি তার সারি নয়; তালিকার বাইরের মান নয়; সেটিংসের পাতা এই ঘর বদলায় না।
 */
class TheRetailSettingsKeepTheCounterDevicesTest extends TestCase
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

    private function rows(): int
    {
        return DB::table('settings')->where('key', 'like', 'pos.%')->count();
    }

    public function test_the_counter_key_alone_does_not_open_the_settings(): void
    {
        $clerk = $this->person(['pos.view']);

        $this->actingAs($clerk)->get(route('pos.settings'))->assertForbidden();
        $this->actingAs($clerk)->put(route('pos.settings.update'), ['settings' => ['pos.receipt.paper' => '58mm']])->assertForbidden();
        $this->assertSame(0, $this->rows());
    }

    public function test_the_page_shows_every_device_card_and_the_coming_ones(): void
    {
        $html = (string) $this->actingAs($this->person(['pos.view', 'pos.settings.manage']))
            ->get(route('pos.settings'))->assertOk()->getContent();

        foreach (['start', 'receipt', 'look', 'labels', 'drawer', 'scale', 'display', 'more'] as $section) {
            $this->assertStringContainsString('data-retail-settings-section="'.$section.'"', $html);
        }
        foreach (['ecr'] as $device) {
            $this->assertStringContainsString('data-retail-settings-planned="'.$device.'"', $html);
        }
        // ⓘ লেবেল প্রিন্টার তৈরি (১২ ডিসেম্বর ২০২৬) — "আসছে" নয়, আসল ঘর
        $this->assertStringNotContainsString('data-retail-settings-planned="labels"', $html);
        // ⓘ ক্রেতার ডিসপ্লে তৈরি (১২ ডিসেম্বর ২০২৬) — ঘর আর "ডিসপ্লে খুলুন" লিংক
        $this->assertStringNotContainsString('data-retail-settings-planned="display"', $html);
        $this->assertStringContainsString('href="'.route('pos.display').'"', $html);
        $this->assertStringContainsString('name="settings[pos.display.paid_seconds]"', $html);
        $this->assertMatchesRegularExpression('/type="checkbox"[^>]*name="settings\[pos\.label\.price\]"/', $html);
        // ⓘ ডিফল্ট 80mm — আগে কাউন্টার যা ধরে নিত, সেটাই
        $this->assertMatchesRegularExpression('/<option value="80mm"\s+selected/', $html);
        $this->assertStringContainsString('name="settings[pos.scale.prefix]"', $html);
    }

    public function test_saving_writes_only_what_changed_and_refuses_a_paper_off_the_list(): void
    {
        $keeper = $this->person(['pos.view', 'pos.settings.manage']);
        $settings = app(SettingsService::class);

        $this->actingAs($keeper)->put(route('pos.settings.update'), ['settings' => [
            'pos.receipt.paper' => '58mm',
            // ⓘ পর্দা টিকটাও পাঠায় — না পাঠালে "বন্ধ"
            'pos.receipt.auto' => '1',
            'pos.shift.drawer_limit' => '60,000',
            // ⓘ বদলায়নি — সারি বসবে না
            'pos.scale.prefix' => '2',
            'pos.drawer.baud' => '9600',
        ]])->assertRedirect(route('pos.settings'));

        $settings->flush();
        $this->assertSame('58mm', (string) $settings->get('pos.receipt.paper'));
        $this->assertSame('60000', (string) $settings->get('pos.shift.drawer_limit'));
        $this->assertSame(2, $this->rows(), '⛔ যা বদলায়নি তারও সারি বসেছে — কোম্পানি আর ডিফল্ট অনুসরণ করবে না।');

        // ⛔ A3 তালিকায় নেই — "যা ছিল তাই থাক"
        $this->actingAs($keeper)->put(route('pos.settings.update'), ['settings' => ['pos.receipt.paper' => 'a3']]);
        $settings->flush();
        $this->assertSame('58mm', (string) $settings->get('pos.receipt.paper'));

        // ⭐ কাউন্টার কোন ধরনে খোলে (মালিক, ১৮ ডিসেম্বর ২০২৬) — ডিফল্ট বিক্রি; তালিকার বাইরের মান বসে না
        $this->assertSame('sale', (string) $settings->get('pos.counter.start_mode'));
        $this->actingAs($keeper)->put(route('pos.settings.update'), ['settings' => ['pos.counter.start_mode' => 'swap']]);
        $settings->flush();
        $this->assertSame('swap', (string) $settings->get('pos.counter.start_mode'));
        $this->actingAs($keeper)->put(route('pos.settings.update'), ['settings' => ['pos.counter.start_mode' => 'repair']]);
        $settings->flush();
        $this->assertSame('swap', (string) $settings->get('pos.counter.start_mode'));
    }

    /** ⭐ লেবেলের পাতা দোকানের বাছা কাগজ আর "দামসহ" আগে থেকে নিয়ে খোলে; টিক তুলে দিলে "না" বসে */
    public function test_the_label_page_opens_with_the_shops_paper_and_price_choice(): void
    {
        $keeper = $this->person(['pos.view', 'pos.settings.manage', 'inventory.product.view']);
        $settings = app(SettingsService::class);

        // ⓘ আগে: 38×25 স্টিকার (মালিক, MRG, ২০ ডিসেম্বর ২০২৬ — আগে A4), দাম ছাড়া
        $before = (string) $this->actingAs($keeper)->get(route('inventory.label.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="label-38x25"\s+selected/', $before);
        $this->assertDoesNotMatchRegularExpression('/name="price" value="1"[^>]*checked/', $before);

        $this->actingAs($keeper)->put(route('pos.settings.update'), ['settings' => [
            'pos.label.paper' => '58mm', 'pos.label.price' => '1',
        ]])->assertRedirect(route('pos.settings'));
        $settings->flush();

        $after = (string) $this->actingAs($keeper)->get(route('inventory.label.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="58mm"\s+selected/', $after);
        $this->assertMatchesRegularExpression('/name="price" value="1"[^>]*checked/', $after);

        // ⓘ টিক না দিয়ে সংরক্ষণ = "দাম ছাড়া"
        $this->actingAs($keeper)->put(route('pos.settings.update'), ['settings' => ['pos.label.paper' => '58mm']]);
        $settings->flush();
        $this->assertFalse((bool) $settings->get('pos.label.price'));

        // ⛔ লেবেলের কাগজে A5 নেই — "যা ছিল তাই থাক"
        $this->actingAs($keeper)->put(route('pos.settings.update'), ['settings' => ['pos.label.paper' => 'a5']]);
        $settings->flush();
        $this->assertSame('58mm', (string) $settings->get('pos.label.paper'));
    }

    public function test_the_system_settings_page_neither_shows_nor_changes_a_pos_setting(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $html = (string) $this->actingAs($owner)->get(route('system_admin.settings'))->assertOk()->getContent();
        $this->assertStringNotContainsString('settings[pos.', $html, '⛔ POS-এর ঘর দুই পাতায় — এক ঘর দুই জায়গা থেকে বদলায়।');

        $this->actingAs($owner)->put(route('system_admin.settings.update'), ['settings' => ['pos.receipt.paper' => 'a4']])
            ->assertSessionHasErrors('settings');
        $this->assertSame(0, $this->rows());
    }
}
