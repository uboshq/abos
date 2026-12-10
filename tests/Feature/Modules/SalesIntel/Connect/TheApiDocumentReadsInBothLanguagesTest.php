<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ API দলিল, বাংলা/English — নমুনা v6-এর পর্দা ২৭ (১০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়: দুই ভাষায় খোলে (পর্দার ভাষা যা-ই হোক `?lang=`), আটটা অংশই আছে, আসল ঠিকানা আর ঘরের নাম লেখা,
 *   OpenAPI ফাইলের লিংক; ফাইলটা সত্যিই আছে; চাবি ছাড়া 403।
 */
final class TheApiDocumentReadsInBothLanguagesTest extends TestCase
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

    public function test_it_reads_in_bangla_and_english_with_every_section(): void
    {
        foreach (['bn', 'en'] as $lang) {
            $page = $this->get(route('sales_intel.connect.docs', ['lang' => $lang]))->assertOk();
            foreach (['start', 'keys', 'idem', 'errors', 'entries', 'stock', 'read', 'hook'] as $s) {
                $page->assertSee('id="doc-'.$s.'"', false);
                $page->assertSee(__('sales_intel::docs.s.'.$s.'.h', [], $lang));
            }
            $page->assertSee('/api/v1/sales-intel/ext')->assertSee('lines[].product')->assertSee('X-SI-Signature')
                ->assertSee('docs/sales-intel-openapi.yaml', false);
        }
        $this->get(route('sales_intel.connect.docs', ['lang' => 'en']))->assertSee('Keys and scopes')->assertDontSee('চাবি ও অনুমতি');
        $this->get(route('sales_intel.connect.docs', ['lang' => 'xx']))->assertOk();
        $this->assertFileExists(public_path('docs/sales-intel-openapi.yaml'));
    }

    public function test_without_the_settings_key_the_document_is_shut(): void
    {
        $clerk = User::factory()->create();
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($clerk)->get(route('sales_intel.connect.docs'))->assertForbidden();
    }
}
