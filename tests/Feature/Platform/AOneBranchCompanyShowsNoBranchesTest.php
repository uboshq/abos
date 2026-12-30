<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Models\PlatformPlan;
use App\Core\Services\CompanyProvisioner;
use App\Core\Support\CompanyContext;
use App\Core\Support\Tenancy;
use App\Models\Company;
use App\Models\User;
use App\Modules\SystemAdmin\Services\BranchDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ এক কোম্পানি + এক শাখা — শাখার কথা পর্দায় নেই, দ্বিতীয় শাখা খুললে সব নিজে ফেরে (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬; [[Tenancy]])।
 *
 * দাবি, আসল পাতা দিয়ে:
 *  - বারে শাখার নাম নেই; শাখার তালিকা, শাখা থেকে শাখায় মাল, শাখা পাশাপাশির রিপোর্ট — মেনুতে নেই, ঠিকানায় ৪০৪;
 *  - প্ল্যানে জায়গা থাকলে "নতুন শাখা খুলুন" খোলা থাকে (প্রোফাইলে লিংক); জায়গা না থাকলে সেটাও ৪০৪, প্রোফাইলে "প্যাকেজ বাড়ান";
 *  - দ্বিতীয় শাখা খুললেই তালিকা, স্থানান্তর, রিপোর্ট আর বারের শাখা ফেরে;
 *  - যিনি একাধিক কোম্পানি দেখেন, তাঁর জন্য কিছুই লুকায় না।
 */
final class AOneBranchCompanyShowsNoBranchesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = app(CompanyProvisioner::class)->create(['code' => 'ONE', 'name_en' => 'One Shop'],
            ['code' => 'ONEHQ', 'name_en' => 'Main Counter', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $this->owner = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->company, $this->owner);
        $this->owner->forceFill(['current_company_id' => $this->company->id])->save();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    public function test_one_branch_hides_the_branch_screens_and_a_second_branch_brings_them_back(): void
    {
        $home = (string) $this->actingAs($this->owner)->get(route('system_admin.company.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-shell-branch', $home, '⛔ এক শাখায় বারে শাখার নাম।');
        $this->assertDoesNotMatchRegularExpression($this->linkTo('system_admin.branch.index'), $home, '⛔ এক শাখায় মেনুতে "শাখা"।');
        $this->assertDoesNotMatchRegularExpression($this->linkTo('inventory.transfer.index'), $home, '⛔ এক শাখায় মেনুতে স্থানান্তর।');

        $this->get(route('system_admin.branch.index'))->assertNotFound();
        $this->get(route('inventory.transfer.index'))->assertNotFound();
        $this->get(route('sales.report.show', ['slug' => 'branch-sales']))->assertNotFound();
        $this->get(route('accounts.report.show', ['slug' => 'branch-dues']))->assertNotFound();
        // ⓘ প্ল্যাটফর্ম বন্ধ ইনস্টল — সীমা নেই, তাই নতুন শাখার দরজা খোলা, আর প্রোফাইলে তার লিংক
        $this->get(route('system_admin.branch.create'))->assertOk();
        $profile = (string) $this->get(route('system_admin.company.edit', $this->company))->assertOk()->getContent();
        $this->assertStringContainsString('data-new-branch', $profile);
        $this->assertStringNotContainsString(route('system_admin.company.branch.store', $this->company->id), $profile, '⛔ এক শাখায় প্রোফাইলে শাখার তালিকা।');

        app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'TWO', 'name_en' => 'Second Counter']);

        $home = (string) $this->get(route('system_admin.company.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-shell-branch', $home, '⛔ দুই শাখায়ও বারে শাখা নেই।');
        $this->assertMatchesRegularExpression($this->linkTo('system_admin.branch.index'), $home, '⛔ দুই শাখায় "শাখা" ফেরেনি।');
        $this->get(route('system_admin.branch.index'))->assertOk()->assertSee('TWO');
        $this->get(route('inventory.transfer.index'))->assertOk();
        $this->get(route('sales.report.show', ['slug' => 'branch-sales']))->assertOk();
    }

    /** মেনুর লিংক — দুই মেনুতে থাকা সারির ঠিকানায় `?_via=<মডিউল>` থাকে (মালিক, ৩০ ডিসেম্বর ২০২৬), দুই রূপই ধরা */
    private function linkTo(string $route): string
    {
        return '~href="'.preg_quote(route($route), '~').'(\?[^"]*)?"~';
    }

    public function test_with_no_room_on_the_plan_even_the_new_branch_door_is_closed(): void
    {
        config(['abos.platform.enabled' => true]);
        $this->company->forceFill(['platform_status' => 'trial', 'platform_plan_id' => PlatformPlan::query()->where('code', 'start')->value('id')])->save();

        $this->actingAs($this->owner)->get(route('system_admin.branch.create'))->assertNotFound()->assertSee('আমার প্যাকেজ');
        $profile = (string) $this->get(route('system_admin.company.edit', $this->company))->assertOk()->getContent();
        $this->assertStringContainsString('data-raise-package', $profile, '⛔ জায়গা নেই, অথচ "প্যাকেজ বাড়ান" নেই।');
        $this->assertStringNotContainsString('data-new-branch', $profile);
    }

    public function test_a_person_who_sees_two_companies_sees_everything(): void
    {
        $other = app(CompanyProvisioner::class)->create(['code' => 'TWOCO', 'name_en' => 'Second Company'],
            ['code' => 'TWOHQ', 'name_en' => 'Head', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        app(CompanyProvisioner::class)->grantAccess($other, $this->owner);

        $this->actingAs($this->owner->fresh())->get(route('system_admin.branch.index'))->assertOk();
        $this->assertFalse(Tenancy::singleBranch());
    }

    public function test_the_branch_column_leaves_a_list_with_one_branch(): void
    {
        $this->actingAs($this->owner);
        $table = new \App\View\Components\Ui\Table(columns: [
            ['key' => 'number', 'label' => 'No'], ['key' => 'branch', 'label' => 'শাখা'], ['key' => 'branch_name', 'label' => 'শাখা'],
        ]);
        $this->assertSame(['number'], array_column($table->normalised, 'key'), '⛔ এক শাখায় তালিকায় "শাখা" কলাম।');

        app(BranchDesk::class)->open($this->company->fresh(), ['code' => 'TWO', 'name_en' => 'Second Counter']);
        request()->attributes->replace([]);
        $table = new \App\View\Components\Ui\Table(columns: [['key' => 'number', 'label' => 'No'], ['key' => 'branch', 'label' => 'শাখা']]);
        $this->assertSame(['number', 'branch'], array_column($table->normalised, 'key'), '⛔ দুই শাখায় "শাখা" কলাম ফেরেনি।');
    }
}
