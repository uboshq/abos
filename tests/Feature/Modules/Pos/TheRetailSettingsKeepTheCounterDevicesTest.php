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

        foreach (['receipt', 'drawer', 'scale', 'more'] as $section) {
            $this->assertStringContainsString('data-retail-settings-section="'.$section.'"', $html);
        }
        foreach (['labels', 'ecr', 'display'] as $device) {
            $this->assertStringContainsString('data-retail-settings-planned="'.$device.'"', $html);
        }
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
