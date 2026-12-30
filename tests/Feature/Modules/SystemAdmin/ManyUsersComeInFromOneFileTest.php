<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SystemAdmin;

use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Many users from one file, by the user screen's own rules ([[UserImporter]]). */
final class ManyUsersComeInFromOneFileTest extends TestCase
{
    use RefreshDatabase;

    private const HEAD = "name,email,role,mobile,login_id,branch,only_branch,language\n";

    private Company $company;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = $this->company->defaultBranch() ?? Branch::query()->where('company_id', $this->company->id)->firstOrFail();
        CompanyContext::set($this->company->id, $this->branch->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_good_rows_become_people_with_their_role_and_branch(): void
    {
        $result = $this->run_("Rahim,Rahim@New.test,Manager,01711000123,rahim.n,{$this->branch->code},yes,en\n"
            ."Karim,karim@new.test,\"manager, Accountant\",,,,,\n");

        $this->assertSame(['imported' => 2, 'failed' => []], $result);

        Http::assertNothingSent();

        $rahim = User::query()->where('email', 'rahim@new.test')->firstOrFail();
        $this->assertTrue($rahim->is_active);
        $this->assertSame('en', $rahim->locale);
        $this->assertSame('rahim.n', $rahim->login_id);
        $this->assertTrue($rahim->canAccessCompany($this->company->id));
        $this->assertSame(['Manager'], $rahim->roles->pluck('name')->all());
        $this->assertSame([$this->branch->id], UserDataScope::query()->withoutGlobalScopes()->where('user_id', $rahim->id)
            ->where('scope_type', UserDataScope::BRANCH)->pluck('scope_id')->map(fn ($id) => (int) $id)->all());

        $karim = User::query()->where('email', 'karim@new.test')->firstOrFail();
        $this->assertSame('bn', $karim->locale);
        $this->assertEqualsCanonicalizing(['Manager', 'Accountant'], $karim->roles->pluck('name')->all());
        $this->assertSame(0, UserDataScope::query()->withoutGlobalScopes()->where('user_id', $karim->id)->count());
    }

    public function test_wrong_rows_say_why_and_write_nobody(): void
    {
        $before = User::query()->count();

        $result = $this->run_("A,owner@abos.test,Manager,,,,,\n"
            ."B,b@new.test,Astronaut,,,,,\n"
            ."C,c@new.test,super_admin,,,,,\n"
            ."D,d@new.test,Manager,,,NOPE,,\n"
            ."E,e@new.test,Manager,,,,yes,\n"
            ."F,f@new.test,Manager,,,,perhaps,\n"
            ."G,not-an-email,Manager,,,,,\n");

        $this->assertSame(0, $result['imported']);
        $this->assertCount(7, $result['failed']);
        $this->assertSame($before, User::query()->count());
        $this->assertStringContainsString('Astronaut', $result['failed'][1]['error']);
        $this->assertSame(__('system_admin::import.not_the_owner'), $result['failed'][2]['error']);
    }

    public function test_the_same_person_twice_in_one_file_is_written_once(): void
    {
        $result = $this->run_("A,one@new.test,Manager,,,,,\nB,ONE@new.test,Manager,,,,,\n");

        $this->assertSame(1, $result['imported']);
        $this->assertSame(1, User::query()->where('email', 'one@new.test')->count());
    }

    public function test_the_file_gives_no_power_its_sender_does_not_hold(): void
    {
        $role = Role::create(['name' => 'People Desk', 'guard_name' => 'web', 'company_id' => $this->company->id]);
        $role->givePermissionTo(['system_admin.user.manage', 'system_admin.import.manage']);
        $desk = User::factory()->create(['is_active' => true]);
        $desk->companies()->attach($this->company->id);
        $desk->switchCompany($this->company->id);
        $desk->assignRole($role);
        $this->actingAs($desk->fresh());

        $result = $this->run_("A,a@new.test,Accountant,,,,,\n");

        $this->assertSame(0, $result['imported']);
        $this->assertFalse(User::query()->where('email', 'a@new.test')->exists());
    }

    public function test_without_the_user_key_the_kind_is_not_even_offered(): void
    {
        $this->assertArrayHasKey('users', app(ImportRunner::class)->available());

        $clerk = User::factory()->create(['is_active' => true]);
        $clerk->companies()->attach($this->company->id);
        $clerk->switchCompany($this->company->id);
        $clerk->givePermissionTo('system_admin.import.manage');
        $this->actingAs($clerk->fresh());

        $this->assertArrayNotHasKey('users', app(ImportRunner::class)->available());
    }

    /** @return array{imported: int, failed: list<array{line: int, error: string}>} */
    private function run_(string $rows): array
    {
        return app(ImportRunner::class)->run('users', UploadedFile::fake()->createWithContent('users.csv', self::HEAD.$rows));
    }
}
