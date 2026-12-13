<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Http\Controllers\Connect\ConnectionHubController;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সংযোগের ঘর — নমুনা v6-এর পর্দা ২৩ (১০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - সব আসল সংযোগ এক তালিকায়; পরীক্ষার চাবি নেই।
 * - পথ: ABOS / API (+ Sheet / ইমেইল); অবস্থা: চালু · ডিপোর হ্যাঁ-র অপেক্ষায় · ডিপো বন্ধ করেছে · বাতিল।
 * - আজ এল / ফেরানো কেবল আজকের ডাক থেকে; টালির গোনা তালিকার সাথে মেলে; "চালু"/"অপেক্ষায়" ট্যাব ঠিক ছাঁকে।
 * - চাবি `sales_intel.settings.manage` ছাড়া 403।
 */
final class TheConnectionHubShowsEveryPathTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $rahman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
    }

    private function key(string $name, array $extra = []): ApiKey
    {
        // ⓘ $extra আগে — PHP-র `+` বাঁদিকের চাবি রাখে, তাই উল্টো ক্রমে 'kind' => 'abos' কখনো বসত না
        [$key] = ApiKey::issue($extra + ['name' => $name, 'kind' => 'api', 'scopes' => ['read', 'secondary']], $this->owner->id);

        return $key;
    }

    private function logCall(ApiKey $key, int $status, ?string $at = null): void
    {
        $c = ApiCall::query()->create(['api_key_id' => $key->id, 'method' => 'POST', 'path' => '/ext/entries', 'status' => $status, 'error' => $status >= 400 ? 'future date' : null]);
        if ($at !== null) {
            $c->forceFill(['created_at' => $at])->save();
        }
    }

    public function test_every_real_connection_is_listed_with_its_path_state_and_todays_counts(): void
    {
        $city = $this->key('City ERP');
        $link = $this->key('Rahman ABOS', ['kind' => 'abos', 'distributor_id' => $this->rahman->id]);
        $waiting = $this->key('Meghna ERP');
        $waiting->forceFill(['consent' => 'pending'])->save();
        $gone = $this->key('Old ERP');
        $gone->forceFill(['revoked_at' => now()])->save();
        $this->key('Sandbox', ['is_test' => true]);

        $this->logCall($city, 201);
        $this->logCall($city, 202);
        $this->logCall($city, 422);
        $this->logCall($city, 201, now()->subDay()->toDateTimeString());

        $page = $this->get(route('sales_intel.connect.hub'))->assertOk();
        $page->assertSee('City ERP')->assertSee('Rahman ABOS')->assertSee('Meghna ERP')->assertSee('Old ERP')->assertDontSee('Sandbox');

        $rows = collect($page->viewData('rows')->items())->keyBy('name');
        $this->assertSame(2, $rows['City ERP']->came_today, '⛔ গতকালের বা ফেরানো ডাক "আজ এল"-তে গোনা হলো');
        $this->assertSame(1, $rows['City ERP']->refused_today);
        $this->assertSame(['abos'], $rows['Rahman ABOS']->paths);
        $this->assertSame('waiting', $rows['Meghna ERP']->hub_state);
        $this->assertSame('revoked', $rows['Old ERP']->hub_state);

        $tiles = $page->viewData('tiles');
        $this->assertSame(2, $tiles['live']);
        $this->assertSame(1, $tiles['waiting']);
        $this->assertSame(1, $tiles['refused']);

        $live = $this->get(route('sales_intel.connect.hub', ['state' => 'live']))->assertOk();
        $this->assertSame(2, $live->viewData('rows')->total());
        $this->assertSame(1, $this->get(route('sales_intel.connect.hub', ['state' => 'waiting']))->viewData('rows')->total());
    }

    public function test_paths_and_states(): void
    {
        $k = $this->key('X');
        $this->assertSame(['api'], ConnectionHubController::paths($k));
        $k->forceFill(['sheet_url' => 'https://docs.google.com/spreadsheets/d/x', 'mail_name' => 'x-hub1', 'mail_senders' => ['depot@example.com']])->save();
        $this->assertSame(['api', 'sheet', 'mail'], ConnectionHubController::paths($k));
        $this->assertSame('live', ConnectionHubController::state($k));
        $k->forceFill(['consent' => 'withdrawn'])->save();
        $this->assertSame('withdrawn', ConnectionHubController::state($k));
    }

    public function test_without_the_settings_key_the_hub_is_shut(): void
    {
        $clerk = User::factory()->create();
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($clerk)->get(route('sales_intel.connect.hub'))->assertForbidden();
    }
}
