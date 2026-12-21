<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\DuplicateDismissal;
use App\Modules\Crm\Services\LeadDuplicates;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৬ — লিডের নকল ফোন বা মেইলে, শুধু একই শাখার ভেতরে; নকলের তালিকায় লিড; "এক নয়" লিডের নিজের খাতায়
 * ([[LeadDuplicates]], [[PossibleDuplicates]])। এক করা আর তার খাতা আগের টেস্টে (AnAreaHasATeamAndTwoLeadsBecomeOneTest)।
 */
final class TwoLeadsAreOneOnlyInsideOneBranchTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private User $owner;

    private int $home;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->home = (int) $this->company->defaultBranch()->id;
        $this->other = (int) Branch::query()->where('company_id', $this->company->id)->whereKeyNot($this->home)->orderBy('id')->value('id');
        CompanyContext::set($this->company->id, $this->home);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function lead(string $name, string $phone, ?int $branch = null): Lead
    {
        $lead = app(LeadService::class)->create(['name' => $name, 'phone' => $phone, 'source' => 'other', 'owner_user_id' => $this->owner->id], $this->owner);
        if ($branch !== null) {
            $lead->forceFill(['branch_id' => $branch])->saveQuietly();
        }

        return $lead->fresh();
    }

    public function test_a_same_phone_in_another_branch_is_not_a_duplicate_nor_is_that_branchs_customer(): void
    {
        $a = $this->lead('Karim Store', '01811000777');
        $b = $this->lead('Karim Store', '01811000777', $this->other);
        $this->branchCustomers($this->other, 1)[0]->forceFill(['phone' => '01811000777'])->saveQuietly();

        $found = app(LeadDuplicates::class)->for($a);
        $this->assertNotContains((int) $b->id, $found['leads']);
        $this->assertSame([], $found['customers']);

        $c = $this->lead('Karim Traders', '+8801811000777');
        $this->assertContains((int) $c->id, app(LeadDuplicates::class)->for($a)['leads']);

        $this->expectException(InvalidArgumentException::class);
        app(LeadDuplicates::class)->dismiss($a, $b, (int) $this->owner->id);
    }

    public function test_the_duplicates_report_lists_leads_and_not_same_is_remembered_on_the_lead(): void
    {
        $a = $this->lead('Rina', '01911000555');
        $b = $this->lead('Rina Akter', '01911000555');

        $this->get(route('crm.duplicates.index', ['kind' => 'leads']))->assertOk()
            ->assertSee('data-duplicate-group', false)->assertSee('data-merge-on-lead', false)
            ->assertSee($a->document_no)->assertSee($b->document_no);

        $this->post(route('crm.duplicates.dismiss'), ['kind' => 'leads', 'ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, DuplicateDismissal::query()->count());
        $this->assertSame([], app(LeadDuplicates::class)->for($a)['leads']);
        $this->get(route('crm.duplicates.index', ['kind' => 'leads']))->assertOk()->assertDontSee('data-duplicate-group', false);
    }

    public function test_leads_of_two_branches_cannot_be_called_not_same_together(): void
    {
        $a = $this->lead('Mitu', '01511000333');
        $b = $this->lead('Mitu', '01511000333', $this->other);
        CompanyContext::set($this->company->id, null);

        $this->post(route('crm.duplicates.dismiss'), ['kind' => 'leads', 'ids' => [$a->id, $b->id]])->assertSessionHasErrors('ids');
        $this->assertSame(0, DuplicateDismissal::query()->count());
    }
}
