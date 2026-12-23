<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\KbArticle;
use App\Modules\Crm\Services\Knowledge;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ জ্ঞানভাণ্ডার — ডেস্কের পর্দা আর গ্রাহকের পোর্টাল ([[KnowledgeController]], [[PortalSupportController::help()]])।
 *
 * ⓘ যা ধরে: পড়ার চাবিতে কেবল প্রকাশিত, খসড়া ৪০৪, লেখা ৪০৩; লেখার চাবিতে লেখা-বদল-প্রকাশ-অবসর; অবসরেরটা বদলায় না;
 *   পোর্টালে কেবল প্রকাশিত আর "গ্রাহকের জন্য" লেখা — ভেতরের লেখা খোঁজায় আসে না, ঠিকানায় খুললে ৪০৪; "কাজে লাগল" গোনা হয়।
 */
final class TheKnowledgeBaseServesTheDeskAndTheCustomerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    private function article(string $title, bool $forCustomers, bool $publish = true): KbArticle
    {
        $kb = app(Knowledge::class);
        $a = $kb->write($this->company->id, ['title' => $title, 'body' => 'How to reset the router '.$title, 'for_customers' => $forCustomers]);

        return $publish ? $kb->publish($a) : $a;
    }

    public function test_the_desk_reads_published_and_the_writer_runs_the_whole_life(): void
    {
        $draft = $this->article('Draft piece', false, false);
        $live = $this->article('Live piece', false);

        $this->actingAs($this->person(['crm.kb.view']));
        $this->get(route('crm.kb.index'))->assertOk()->assertSee('Live piece')->assertDontSee('Draft piece');
        $this->get(route('crm.kb.show', $draft->id))->assertNotFound();
        $this->get(route('crm.kb.show', $live->id))->assertOk();
        $this->assertSame(1, (int) $live->fresh()->views);
        $this->post(route('crm.kb.store'), ['title' => 'X', 'body' => 'Y'])->assertForbidden();

        $this->actingAs($this->person(['crm.kb.view', 'crm.kb.manage']));
        $this->post(route('crm.kb.store'), ['title' => 'Router lights', 'body' => 'Green is fine', 'for_customers' => '1'])->assertSessionHasNoErrors();
        $new = KbArticle::query()->where('title', 'Router lights')->firstOrFail();
        $this->assertSame('draft', $new->status);
        $this->post(route('crm.kb.update', $new->id), ['title' => 'Router lights explained', 'body' => 'Green is fine'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $new->fresh()->for_customers, 'an unticked box kept the article public');
        $this->post(route('crm.kb.publish', $new->id))->assertSessionHasNoErrors();
        $this->post(route('crm.kb.retire', $new->id))->assertSessionHasNoErrors();
        $this->assertSame('retired', $new->fresh()->status);
        $this->post(route('crm.kb.update', $new->id), ['title' => 'Back', 'body' => 'Again'])->assertSessionHasErrors('title');
    }

    public function test_the_portal_shows_only_published_customer_articles_and_counts_votes(): void
    {
        $public = $this->article('Public router help', true);
        $inside = $this->article('Inside router help', false);
        $draft = $this->article('Draft router help', true, false);
        $customer = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail();
        $customer->forceFill(['portal_enabled' => true, 'is_active' => true])->saveQuietly();

        $this->actingAs($customer->fresh(), 'portal');
        $this->get(route('crm.portal.help', ['q' => 'router']))->assertOk()
            ->assertSee('Public router help')->assertDontSee('Inside router help')->assertDontSee('Draft router help');
        $this->get(route('crm.portal.article', $inside->id))->assertNotFound();
        $this->get(route('crm.portal.article', $draft->id))->assertNotFound();
        $this->get(route('crm.portal.article', $public->id))->assertOk()->assertSee('Public router help');

        $this->post(route('crm.portal.article.vote', $public->id), ['helpful' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) $public->fresh()->helpful);
        $this->post(route('crm.portal.article.vote', $inside->id), ['helpful' => '1'])->assertNotFound();
    }

    /** ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): পোর্টালের খোঁজে `?q[]=x` আগে `(string)` অ্যারে থেকে ৫০০ — এখন খালি খোঁজ */
    public function test_a_list_in_the_portal_search_box_is_an_empty_search_not_a_500(): void
    {
        $this->article('Public router help', true);
        $customer = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail();
        $customer->forceFill(['portal_enabled' => true, 'is_active' => true])->saveQuietly();

        $this->actingAs($customer->fresh(), 'portal');
        $this->get(route('crm.portal.help').'?q[]=router')->assertOk()->assertSee('Public router help');
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
