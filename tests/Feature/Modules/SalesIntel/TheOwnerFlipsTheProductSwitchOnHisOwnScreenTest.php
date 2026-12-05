<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * সেলস ইন্টেলিজেন্সের সেটিংস — নমুনা v2-এর পর্দা ৬ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়: প্রাইমারি আর সেকেন্ডারির সুইচ আলাদা বদলায়; শেষ সময় ঘণ্টা:মিনিট; Control Panel-এর চাবি ছাড়া পর্দা নেই।
 */
final class TheOwnerFlipsTheProductSwitchOnHisOwnScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_two_switches_move_apart(): void
    {
        $this->get(route('sales_intel.settings'))->assertOk()->assertSee('প্রাইমারি (লিফটিং)')->assertSee('সেকেন্ডারি (IMS)');

        $this->put(route('sales_intel.settings.update'), [
            'sales_intel_primary_product_required' => '0',
            'sales_intel_secondary_product_required' => '1',
            'sales_intel_free_goods_separate' => '1',
            'sales_intel_outlet_required' => '0',
            'sales_intel_entry_deadline' => '21:30',
        ])->assertRedirect(route('sales_intel.settings'));

        $settings = app(SettingsService::class);
        $this->assertFalse((bool) $settings->get('sales_intel.primary_product_required'));
        $this->assertTrue((bool) $settings->get('sales_intel.secondary_product_required'), '⛔ সেকেন্ডারির সুইচ চালু হল না');
        $this->assertSame('21:30', (string) $settings->get('sales_intel.entry_deadline'));
    }

    public function test_a_wrong_time_is_refused_and_no_key_no_screen(): void
    {
        $this->put(route('sales_intel.settings.update'), ['sales_intel_entry_deadline' => '25:99'])->assertSessionHasErrors('sales_intel_entry_deadline');

        $stranger = User::factory()->create();
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger);
        $this->get(route('sales_intel.settings'))->assertForbidden();
    }
}
