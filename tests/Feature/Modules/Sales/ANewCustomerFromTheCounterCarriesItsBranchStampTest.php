<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\FormBranchPin;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ মালিক, ১৭ ডিসেম্বর ২০২৬ ("এতবার বলার পরেও…"): কাউন্টারের নতুন গ্রাহক সেভ হচ্ছিল না — বার্তা "এই ফর্মটা পুরনো পাতার"।
 * কারণ: পর্দার JSON জমায় শাখার ছাপ (`_branch`) ছিল না, ছাড়ের জানালা শেষে [[KeepsAFormInItsOwnBranch]] থামাত।
 * এখন pos.js পাতার `_branch` ঘর পাঠায়; এই টেস্ট কড়া অবস্থায় (ছাড় বন্ধ) দুই দিক দেখে।
 */
final class ANewCustomerFromTheCounterCarriesItsBranchStampTest extends TestCase
{
    use RefreshDatabase;
    use OpensTheCounter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        config(['abos.branch_pin.grace_until' => now()->subMinute()->toIso8601String()]);
        // ⓘ POS-এর পর্দা সুইচে চলে — বন্ধ থাকলে ৪০৪ (Mac cs20); অফিসের পর্দা আর নেই, সব সংস্করণে নতুন কাউন্টার (২৪ ডিসেম্বর ২০২৬)
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
        config(['abos.edition' => 'abos']);
    }

    public function test_the_counter_page_carries_the_stamp_and_a_stamped_save_lands(): void
    {
        $html = $this->counterPage()->assertOk()->getContent();
        $this->assertStringContainsString('name="'.FormBranchPin::FIELD.'"', (string) $html, '⛔ কাউন্টারের পাতায় শাখার ছাপের ঘর নেই — pos.js পাঠাবে কী?');

        $stamp = app(FormBranchPin::class)->stamp();
        $made = $this->postJson(route('sales.pos.customer.store'), [FormBranchPin::FIELD => $stamp,
            'phone' => '01911048185', 'name' => 'Syeda Mashuda Akter Tonny'])->assertCreated();

        $this->assertDatabaseHas('customers', ['id' => $made->json('id'), 'name_en' => 'Syeda Mashuda Akter Tonny', 'phone' => '01911048185']);
    }

    public function test_a_save_without_the_stamp_is_still_stopped_once_the_grace_is_over(): void
    {
        $response = $this->postJson(route('sales.pos.customer.store'), ['phone' => '01911048186', 'name' => 'No Stamp']);

        $this->assertNotContains($response->status(), [200, 201], '⛔ ছাপহীন জমা ছাড়ের জানালার পরেও ঢুকে গেল।');
        $this->assertDatabaseMissing('customers', ['name_en' => 'No Stamp']);
    }
}
