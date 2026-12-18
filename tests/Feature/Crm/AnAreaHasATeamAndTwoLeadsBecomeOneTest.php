<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\LeadDuplicates;
use App\Modules\Crm\Services\Territories;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ CRM বাড়তি অংশ (১৭ ডিসেম্বর ২০২৬): এলাকার দল আর হাতবদল; দুই লিড এক মানুষ — খোঁজা, খারিজ, এক করা।
 */
final class AnAreaHasATeamAndTwoLeadsBecomeOneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $rep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->rep = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function place(string $code, ?int $parent, string $level): int
    {
        return DB::table('mdm_locations')->insertGetId(['company_id' => $this->company->id, 'parent_id' => $parent, 'code' => $code,
            'name_en' => $code, 'level' => $level, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function lead(array $data): Lead
    {
        return app(LeadService::class)->create($data + ['source' => 'other', 'owner_user_id' => $this->owner->id], $this->owner);
    }

    public function test_an_area_is_covered_by_its_nearest_territory_and_its_open_leads_change_hands(): void
    {
        $north = $this->place('T-NORTH', null, 'region');
        $town = $this->place('T-TOWN', $north, 'area');
        $street = $this->place('T-STREET', $town, 'route');
        $south = $this->place('T-SOUTH', null, 'region');

        $territories = app(Territories::class);
        $big = $territories->save($this->company->id, 'North', $north, $this->owner->id, [$this->rep->id]);
        $small = $territories->save($this->company->id, 'Town', $town);
        $this->assertSame($small->id, $territories->coverFor($this->company->id, $street)?->id, 'the nearest one covers it');
        $this->assertNull($territories->coverFor($this->company->id, $south));
        $this->assertEqualsCanonicalizing([$north, $town, $street], $territories->places($big));
        $this->assertEqualsCanonicalizing([$this->owner->id, $this->rep->id], $territories->people($big));

        try {
            $territories->save($this->company->id, 'Twice', $north);
            $this->fail('one territory per area');
        } catch (InvalidArgumentException) {
        }

        $inside = $this->lead(['name' => 'Inside', 'phone' => '01700000001', 'location_id' => $street]);
        $outside = $this->lead(['name' => 'Outside', 'phone' => '01700000002', 'location_id' => $south]);
        $this->assertSame(1, $territories->realignLeads($big, $this->owner->id, $this->rep->id, $this->owner));
        $this->assertSame($this->rep->id, (int) $inside->fresh()->owner_user_id);
        $this->assertSame($this->owner->id, (int) $outside->fresh()->owner_user_id, 'outside the area stays');
    }

    public function test_two_leads_of_one_person_are_found_dismissed_or_merged(): void
    {
        $duplicates = app(LeadDuplicates::class);
        $keep = $this->lead(['name' => 'Karim Store', 'phone' => '01811000999']);
        $drop = $this->lead(['name' => 'Karim', 'phone' => '+880 1811-000999', 'email' => 'karim@store.test', 'contact_person' => 'Karim', 'notes' => 'Met at the fair']);
        $other = $this->lead(['name' => 'Rahim', 'phone' => '01911000111']);
        $twin = $this->lead(['name' => 'Rahim again', 'phone' => '01911000111']);

        $this->assertSame([(int) $drop->id], $duplicates->for($keep)['leads']);
        $duplicates->dismiss($twin, $other, $this->owner->id);
        $duplicates->dismiss($other, $twin, $this->owner->id);
        $this->assertSame([], $duplicates->for($other)['leads'], 'a dismissed pair is not shown again');

        $todo = app(Activities::class)->schedule(['kind' => 'todo', 'subject' => 'Call Karim', 'owner_user_id' => $this->owner->id, 'due_at' => now()->addDay(), 'lead_id' => $drop->id]);
        $kept = $duplicates->merge($keep, $drop, $this->owner);

        $this->assertSame('karim@store.test', $kept->email, 'an empty field is filled from the other');
        $this->assertSame('Karim', $kept->contact_person);
        $this->assertStringContainsString('Met at the fair', (string) $kept->notes);
        $this->assertSame((int) $keep->id, (int) Activity::query()->withoutGlobalScopes()->findOrFail($todo->id)->lead_id);
        $gone = Lead::query()->withoutGlobalScopes()->findOrFail($drop->id);
        $this->assertSame(Lead::LOST, $gone->status, 'the other is kept on the books, not deleted');
        $this->assertSame('Merged into '.$keep->document_no, $gone->lost_reason);

        $this->expectException(InvalidArgumentException::class);
        $duplicates->merge($keep->fresh(), $gone, $this->owner);
    }
}
