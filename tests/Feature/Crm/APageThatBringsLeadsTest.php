<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\LandingPage;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Crm\Services\LandingPages;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Sales\Models\Lead;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ল্যান্ডিং পেজ (CRM ফাঁক-তালিকা, ১৮ ডিসেম্বর ২০২৬) — জমা ওয়েব-ফর্মের একই দরজায়।
 *
 * - পাতা দেখা গোনে; utm ঠিকানা থেকে লুকানো ঘর হয়ে খাতায় আর লিডের নোটে; লিড Sales-এ।
 * - ফাঁদের ঘর ভরা হলেও একই ধন্যবাদ, লিড নয়; নাম/যোগাযোগ না দিলে ফেরত।
 * - বন্ধ পাতা বা CRM বন্ধে ৪০৪; লেখার HTML পাতায় চলে না।
 * - পাতার ফর্ম অন্য শাখার বা বন্ধ হলে পাতা বানানো যায় না; পাতার তালিকায় দেখা-লিড-হার।
 */
final class APageThatBringsLeadsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function page(): LandingPage
    {
        $form = app(WebForms::class)->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Site', 'owner_user_id' => $this->owner->id]);

        return app(LandingPages::class)->create($this->company->id, $this->branchId, ['title' => 'Winter Offer!', 'web_form_id' => $form->id,
            'intro' => "Warm <b>deals</b>.\n\nSecond para", 'points' => "Free delivery\n\nCash on delivery"], $this->owner->id);
    }

    public function test_the_page_counts_views_carries_utm_into_the_entry_and_the_lead_and_never_runs_html(): void
    {
        $page = $this->page();
        $this->assertMatchesRegularExpression('/^winter-offer-[a-z0-9]{6}$/', $page->slug);
        $this->assertSame(['Free delivery', 'Cash on delivery'], $page->points);
        auth()->logout();

        $this->get(route('crm.landing.public', $page->slug).'?utm_source=facebook&utm_campaign=winter&utm_evil=x')->assertOk()
            ->assertSee('&lt;b&gt;deals&lt;/b&gt;', false)->assertDontSee('<b>deals</b>', false)
            ->assertSee('name="utm_source" value="facebook"', false)->assertDontSee('utm_evil', false);
        $this->assertSame(1, (int) $page->fresh()->views);

        $this->post(route('crm.landing.submit', $page->slug), ['name' => 'Rina', 'phone' => '01711000777', 'utm_source' => 'facebook', 'utm_campaign' => 'winter'])
            ->assertRedirect(route('crm.landing.public', $page->slug));
        $entry = WebFormEntry::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(['lead', $page->id], [$entry->status, (int) $entry->landing_page_id]);
        $this->assertSame(['utm_source' => 'facebook', 'utm_campaign' => 'winter'], $entry->utm);
        $this->assertStringContainsString('utm_source=facebook', (string) Lead::query()->withoutGlobalScopes()->findOrFail($entry->lead_id)->notes);

        $this->post(route('crm.landing.submit', $page->slug), ['name' => 'Bot', 'phone' => '01711000888', 'website' => 'spam'])->assertRedirect();
        $this->assertSame('spam', WebFormEntry::query()->withoutGlobalScopes()->latest('id')->value('status'));
        $this->post(route('crm.landing.submit', $page->slug), ['name' => 'No contact'])->assertSessionHasErrors('name');

        $this->actingAs($this->owner);
        $this->get(route('crm.landing.index'))->assertOk()->assertSee('facebook 1');
    }

    public function test_closed_page_or_crm_off_is_not_found_and_a_form_of_another_branch_is_refused(): void
    {
        $page = $this->page();
        app(LandingPages::class)->close($page);
        $this->get(route('crm.landing.public', $page->slug))->assertNotFound();

        $open = $this->page();
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));
        $this->get(route('crm.landing.public', $open->slug))->assertNotFound();
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', true));

        $form = app(WebForms::class)->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Closed', 'owner_user_id' => $this->owner->id]);
        app(WebForms::class)->close($form);
        $this->post(route('crm.landing.store'), ['title' => 'X', 'web_form_id' => $form->id, 'branch_id' => $this->branchId])->assertSessionHasErrors('web_form_id');
    }
}
