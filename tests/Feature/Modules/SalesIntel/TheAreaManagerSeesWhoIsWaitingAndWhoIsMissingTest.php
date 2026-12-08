<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Area Manager-এর দৈনিক যাচাই — নমুনা v2-এর পর্দা ৪ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - "অপেক্ষায়" ট্যাবে জমা পড়া এন্ট্রি আর মোট; "কে দেয়নি" ট্যাবে আজ সেকেন্ডারি না দেওয়া চালু SR।
 * - একটা সারিতে অনুমোদন; কারণ ছাড়া ফেরত হয় না।
 * - অনেকগুলো একসাথে অনুমোদন — সব বা কিছুই না; অন্য কোম্পানির id মিশলে 404 আর কোনোটাই নড়ে না।
 * - চাবি ছাড়া পর্দা খোলে না।
 */
final class TheAreaManagerSeesWhoIsWaitingAndWhoIsMissingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $sr;

    private Distributor $distributor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->sr = User::factory()->create();
        $this->sr->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->distributor = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
    }

    private function submitted(string $gross, ?int $srMember = null, string $date = 'today'): Entry
    {
        $service = app(EntryService::class);
        $entry = $service->save(['kind' => 'secondary', 'mode' => 'value', 'entry_date' => now()->parse($date)->toDateString(), 'distributor_id' => $this->distributor->id,
            'sr_member_id' => $srMember, 'source' => 'sr', 'gross' => $gross], $this->sr);

        return $service->submit($entry, $this->sr);
    }

    public function test_waiting_and_missing_tabs(): void
    {
        $rafiq = TeamMember::query()->create(['code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr']);
        TeamMember::query()->create(['code' => 'SR-0150', 'name' => 'শাহিনুর আক্তার', 'position' => 'sr']);
        $this->submitted('46500', $rafiq->id);

        $this->get(route('sales_intel.review.index'))->assertOk()->assertSee('রহমান ট্রেডার্স')->assertSee('46,500.00');
        $this->get(route('sales_intel.review.index', ['tab' => 'missing']))->assertOk()
            ->assertSee('শাহিনুর আক্তার')->assertDontSee('রফিকুল ইসলাম');
    }

    public function test_one_row_is_approved_and_a_send_back_needs_a_reason(): void
    {
        $entry = $this->submitted('1000');

        $this->post(route('sales_intel.review.decide', $entry), ['outcome' => 'returned', 'decision_note' => ''])->assertSessionHasErrors('decision_note');
        $this->assertSame('submitted', $entry->fresh()?->status);

        $this->post(route('sales_intel.review.decide', $entry), ['outcome' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $entry->fresh()?->status);
    }

    public function test_many_at_once_is_all_or_nothing(): void
    {
        $a = $this->submitted('1000');
        $b = $this->submitted('2000', date: 'yesterday');

        $other = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();
        $foreignId = CompanyContext::forCompany($other->id, function () {
            $t = GeoUnit::query()->create(['level' => 'territory', 'code' => 'OT', 'name_bn' => 'অন্য']);
            $d = Distributor::query()->create(['code' => 'D-X', 'name' => 'অন্যের', 'territory_id' => $t->id]);
            $e = new Entry(['kind' => 'secondary', 'mode' => 'value', 'entry_date' => now(), 'distributor_id' => $d->id, 'source' => 'sr']);
            $e->forceFill(['status' => 'submitted', 'created_by' => $this->sr->id])->save();

            return $e->id;
        });

        $this->post(route('sales_intel.review.approve_many'), ['ids' => [$a->id, $foreignId]])->assertNotFound();
        $this->assertSame('submitted', $a->fresh()?->status, '⛔ অন্য কোম্পানির id মিশেও একটা পাশ হয়ে গেল');

        $this->post(route('sales_intel.review.approve_many'), ['ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'approved'], [$a->fresh()?->status, $b->fresh()?->status]);
    }

    public function test_no_key_no_screen(): void
    {
        $this->actingAs($this->sr);
        $this->get(route('sales_intel.review.index'))->assertForbidden();
    }
}
