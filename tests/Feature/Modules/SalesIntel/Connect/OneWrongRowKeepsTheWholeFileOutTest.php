<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ Excel আমদানি — নমুনা v4-এর পর্দা ২১ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - একটা সারিতেও ভুল থাকলে কিছুই ঢোকে না — "দেখে নিন"-এ ভুল সারি কারণসহ, আর "আনুন"-এর দরজাতেও কিছু বসে না।
 * - নমুনার ভুলগুলো: অন্য ডিস্ট্রিবিউটরের রুট, খালি নাম, নেই এমন রুট।
 * - কোড আগে থেকে থাকলে নতুন হয় না — ভরা ঘর বদলায়, খালি ঘর আগের মতো।
 * - "দেখে নিন"-এর ফাইলটাই "আনুন"-এ বসে; টোকেন ছাড়া বা পুরোনো টোকেনে কিছু বসে না।
 * - দলের "কার অধীনে" একই ফাইলের আগের সারি হতে পারে; নিচের পদের অধীনে উঁচু পদ নয়।
 * - মাস্টারের চাবি ছাড়া পাতা খোলে না।
 */
final class OneWrongRowKeepsTheWholeFileOutTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $rahman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Storage::fake('local');

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        // ⓘ একই এলাকার দ্বিতীয় ডিস্ট্রিবিউটর — কোড মেলানোয় অন্যের ঘর যেন না ধরে
        Distributor::query()->create(['code' => 'D-0301', 'name' => 'মদিনা', 'territory_id' => $territory->id]);
        SalesRoute::query()->create(['distributor_id' => $this->rahman->id, 'code' => 'R-K', 'name' => 'রুট ক']);
        Outlet::query()->create(['code' => 'O-0001', 'name' => 'মায়ের দোয়া স্টোর', 'distributor_id' => $this->rahman->id, 'phone' => '01711-000000', 'address' => 'মিরপুর ২']);
    }

    /** @param  list<string>  $lines */
    private function csv(array $lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('outlets-mirpur.csv', "\u{FEFF}".implode("\n", $lines)."\n");
    }

    private function checkFile(string $kind, array $lines): array
    {
        $this->post(route('sales_intel.connect.import.check'), ['kind' => $kind, 'file' => $this->csv($lines)])
            ->assertRedirect(route('sales_intel.connect.import', ['kind' => $kind]));

        return session('si_import');
    }

    public function test_one_wrong_row_keeps_the_whole_file_out(): void
    {
        $checked = $this->checkFile('outlets', [
            'code,name,distributor,route,route_sequence,keeper_name,phone,kind,address',
            'O-0231,তাসলিমা স্টোর,D-0301,R-K,,,,,',        // রুট ক রহমানের, ডিস্ট্রিবিউটর মদিনা
            'O-0265,,D-0217,R-K,,,,,',                       // নাম খালি
            'O-0302,স্বপ্ন সুপারশপ,D-0217,R-G,,,,,',         // রুট গ নেই
            'O-0400,নতুন দোকান,D-0217,R-K,3,,,grocery,',
            'O-0001,,D-0217,,,,01711-222333,,',              // ⓘ আছে — কিন্তু এই সারিতে নাম খালি, তাই থামবে
        ]);

        $this->assertSame(['new' => 1, 'update' => 0, 'stop' => 4], $checked['counts']);
        $this->assertSame(5, $checked['total']);
        $page = $this->get(route('sales_intel.connect.import'))->assertOk();
        $page->assertSee(__('sales_intel::import.route_of_another', ['route' => 'R-K', 'distributor' => 'D-0301']), false);
        // ⓘ পাতা উদ্ধৃতিচিহ্ন escape করে (&quot;) — তাই escape করা লেখাই মেলানো
        $page->assertSee(__('sales_intel::import.no_route', ['code' => 'R-G']));

        $this->post(route('sales_intel.connect.import.store'), ['token' => $checked['token']])->assertSessionHasErrors('file');
        $this->assertSame(1, Outlet::query()->count(), '⛔ ভুল ফাইলের ঠিক সারিগুলো ঢুকে গেল');
    }

    public function test_a_clean_file_comes_in_and_an_existing_code_changes_only_its_filled_cells(): void
    {
        $checked = $this->checkFile('outlets', [
            'code,name,distributor,route,route_sequence,keeper_name,phone,kind,address',
            'O-0400,নতুন দোকান,D-0217,R-K,3,,,pharmacy,',
            'O-0001,মায়ের দোয়া স্টোর,D-0217,,,,01711-222333,,',
        ]);
        $this->assertSame(['new' => 1, 'update' => 1, 'stop' => 0], $checked['counts']);

        $this->post(route('sales_intel.connect.import.store'), ['token' => $checked['token']])->assertSessionHasNoErrors();

        $new = Outlet::query()->where('code', 'O-0400')->firstOrFail();
        $this->assertSame('pharmacy', $new->kind);
        $this->assertSame(3, (int) $new->route_sequence);
        $old = Outlet::query()->where('code', 'O-0001')->firstOrFail();
        $this->assertSame('01711-222333', $old->phone);
        $this->assertSame('মিরপুর ২', $old->address, 'খালি ঘর আগের মান মুছে দিল');
        $this->assertSame(2, Outlet::query()->count());
        $this->assertNull(session('si_import'));
        $this->assertSame([], Storage::disk('local')->files('si-import'), 'দেখা ফাইলটা রয়ে গেল');
    }

    public function test_only_the_checked_file_and_its_own_token_bring_anything_in(): void
    {
        $this->post(route('sales_intel.connect.import.store'), ['token' => 'nothing'])->assertSessionHasErrors('file');

        $checked = $this->checkFile('outlets', ['code,name,distributor', 'O-0500,এক,D-0217']);
        $this->post(route('sales_intel.connect.import.store'), ['token' => '00000000-0000-0000-0000-000000000000'])->assertSessionHasErrors('file');
        $this->assertFalse(Outlet::query()->where('code', 'O-0500')->exists());

        $this->post(route('sales_intel.connect.import.store'), ['token' => $checked['token']])->assertSessionHasNoErrors();
        $this->assertTrue(Outlet::query()->where('code', 'O-0500')->exists());
        // ⓘ একই টোকেন দুবার নয়
        $this->post(route('sales_intel.connect.import.store'), ['token' => $checked['token']])->assertSessionHasErrors('file');
    }

    public function test_the_team_can_name_a_boss_from_an_earlier_row_but_never_a_lower_one(): void
    {
        $checked = $this->checkFile('team', [
            'code,name,position,reports_to,area,phone',
            'AM-01,করিম,am,,MIR,',
            'SR-0142,রফিকুল,sr,AM-01,,',
            'SR-0143,সুমন,sr,SR-0142,,',          // SR-এর অধীনে SR নয়
            'SR-0142,আবার,sr,,,',                  // একই কোড দুবার
        ]);
        $this->assertSame(['new' => 2, 'update' => 0, 'stop' => 2], $checked['counts']);

        $checked = $this->checkFile('team', ['code,name,position,reports_to,area,phone', 'AM-01,করিম,am,,MIR,', 'SR-0142,রফিকুল,sr,AM-01,,']);
        $this->post(route('sales_intel.connect.import.store'), ['token' => $checked['token']])->assertSessionHasNoErrors();
        $this->assertSame(
            TeamMember::query()->where('code', 'AM-01')->value('id'),
            TeamMember::query()->where('code', 'SR-0142')->value('reports_to_id'),
        );
    }

    public function test_the_template_and_the_master_key(): void
    {
        $csv = $this->get(route('sales_intel.connect.import.template', 'outlets'))->assertOk()->streamedContent();
        $this->assertStringContainsString('code', $csv);
        $this->assertStringContainsString('distributor', $csv);
        $this->get('/sales-intel/import')->assertOk()->assertDontSee(__('sales_intel::soon.import'));

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        CompanyContext::forCompany(CompanyContext::id(), fn () => $clerk->givePermissionTo('sales_intel.view'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($clerk->fresh());

        $this->get('/sales-intel/import')->assertForbidden();
        $this->post(route('sales_intel.connect.import.check'), ['kind' => 'outlets', 'file' => $this->csv(['code,name,distributor', 'O-9,x,D-0217'])])->assertForbidden();
    }
}
