<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Jobs\SendCompanyWebhook;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Sales\Models\Lead;
use App\Providers\CompanyHooks;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ CRM ধাপ C7 (১৭ ডিসেম্বর ২০২৬): বাইরের সফটওয়্যারের দরজা — Platform-এর চাবি দিয়ে CRM পড়া, ওয়েবসাইটের ফর্মের
 * খোলা দরজা, আর কোম্পানির webhook-এ CRM-এর ঘটনা। ইঞ্জিন Platform-এর — CRM শুধু নিজের অংশ জোড়ে।
 */
final class CrmOpensItsDoorsToOtherSoftwareTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['abos.platform.enabled' => true]);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    private function key(int $companyId, array $scopes = ['read']): string
    {
        return CompanyApiKey::issue($companyId, 'CRM test', $scopes, $this->owner->id)[1];
    }

    public function test_a_read_key_sees_its_own_company_crm_and_nothing_else(): void
    {
        $ticket = app(TicketDesk::class)->open($this->company->id, ['branch_id' => $this->branchId, 'contact_mobile' => '01711000555', 'subject' => 'Door test'], $this->owner->id);
        $other = Company::query()->where('id', '!=', $this->company->id)->orderBy('id')->firstOrFail();
        $otherBranch = (int) DB::table('branches')->where('company_id', $other->id)->value('id');
        $this->assertGreaterThan(0, $otherBranch, 'the second demo company has a branch');
        app(TicketDesk::class)->open($other->id, ['branch_id' => $otherBranch, 'contact_mobile' => '01711000666', 'subject' => 'Not yours'], $this->owner->id);
        CompanyContext::clear();

        $plain = $this->key($this->company->id);
        $page = $this->withToken($plain)->getJson('/api/open/v1/crm/tickets')->assertOk()->json();
        $this->assertSame([$ticket->ticket_no], array_column($page['data'], 'ticket_no'), 'only its own company');
        $this->assertSame(1, $page['meta']['total']);
        $this->assertArrayNotHasKey('description', $page['data'][0], 'only the listed fields go out');

        foreach (['leads', 'won-deals', 'surveys', 'campaigns'] as $door) {
            $this->withToken($plain)->getJson('/api/open/v1/crm/'.$door)->assertOk()->assertJsonStructure(['data', 'meta']);
        }
        $this->flushHeaders(); // ⓘ withToken() থেকে যায় পরের ডাকেও — চাবি ছাড়া ডাক মানে মাথা খালি করে (rt21v2: 401-এর বদলে 200)
        $this->getJson('/api/open/v1/crm/tickets')->assertStatus(401);
        $this->withToken($this->key($this->company->id, ['scim']))->getJson('/api/open/v1/crm/tickets')->assertStatus(403);
    }

    public function test_a_switched_off_crm_answers_nothing(): void
    {
        $plain = $this->key($this->company->id);
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set('crm.enabled', false));
        $this->withToken($plain)->getJson('/api/open/v1/crm/leads')->assertNotFound();
    }

    public function test_the_website_form_door_says_the_same_thanks_to_everybody(): void
    {
        $form = app(WebForms::class)->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Site', 'owner_user_id' => $this->owner->id, 'thank_you' => 'Thanks!']);
        CompanyContext::clear();

        $this->postJson('/api/v1/crm/forms/'.$form->token, ['name' => 'Karim', 'phone' => '01811000999'])->assertOk()->assertJson(['ok' => true, 'message' => 'Thanks!']);
        $this->postJson('/api/v1/crm/forms/'.$form->token, ['name' => 'Bot', 'phone' => '01811000111', 'website' => 'x'])->assertOk()->assertJson(['ok' => true, 'message' => 'Thanks!']);
        $this->postJson('/api/v1/crm/forms/'.$form->token, ['name' => 'Nobody'])->assertStatus(422);
        $this->postJson('/api/v1/crm/forms/'.str_repeat('a', 40), ['name' => 'Karim', 'phone' => '01811000999'])->assertNotFound();
        $this->assertSame(1, Lead::query()->withoutGlobalScopes()->where('source', 'web_form')->count());
    }

    public function test_a_new_lead_and_a_new_complaint_reach_the_company_webhook(): void
    {
        Bus::fake([SendCompanyWebhook::class]);
        CompanyHooks::listen();
        CompanyWebhook::query()->create(['company_id' => $this->company->id, 'url' => 'https://hooks.example.com/crm', 'secret' => 'shh', 'events' => ['lead.created', 'ticket.created'], 'is_active' => true]);
        foreach (['lead.created', 'ticket.created', 'deal.won', 'conversation.started'] as $event) {
            $this->assertContains($event, CompanyWebhook::EVENTS);
        }

        $form = app(WebForms::class)->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Site', 'owner_user_id' => $this->owner->id]);
        app(WebForms::class)->submit($form->token, ['name' => 'Karim', 'phone' => '01811000999']);
        app(TicketDesk::class)->open($this->company->id, ['branch_id' => $this->branchId, 'contact_mobile' => '01711000555', 'subject' => 'Hook test'], $this->owner->id);

        Bus::assertDispatched(SendCompanyWebhook::class, fn (SendCompanyWebhook $job) => $job->event === 'lead.created' && $job->data['source'] === 'web_form');
        Bus::assertDispatched(SendCompanyWebhook::class, fn (SendCompanyWebhook $job) => $job->event === 'ticket.created' && $job->data['subject'] === 'Hook test');
    }

    /* ⛔ ঘরের পাহারা (চতুর্থ ফাঁক ২৬, রিভিউ abos-64 ৫) — চালু থাকলে API-র চাবি কোনো মানুষ নয়, তাই লিডের phone/email উত্তরে নেই */
    public function test_with_the_field_guard_on_the_lead_door_leaves_out_phone_and_email(): void
    {
        $this->actingAs($this->owner);
        app(\App\Modules\Sales\Services\LeadService::class)->create(['name' => 'Api Lead', 'phone' => '01711000777', 'email' => 'api@example.com',
            'source' => 'other', 'status' => Lead::NEW, 'owner_user_id' => $this->owner->id, 'branch_id' => $this->branchId], $this->owner);
        $plain = $this->key($this->company->id);

        $row = collect($this->withToken($plain)->getJson('/api/open/v1/crm/leads?per_page=100')->assertOk()->json('data'))->firstWhere('name', 'Api Lead');
        $this->assertSame('01711000777', $row['phone'] ?? null);

        CompanyContext::set($this->company->id, $this->branchId);
        app(SettingsService::class)->set('crm.fields.guard', true);
        $row = collect($this->withToken($plain)->getJson('/api/open/v1/crm/leads?per_page=100')->assertOk()->json('data'))->firstWhere('name', 'Api Lead');
        $this->assertNotNull($row);
        $this->assertArrayNotHasKey('phone', $row);
        $this->assertArrayNotHasKey('email', $row);
    }
}
