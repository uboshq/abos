<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\ConsentRecorder;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Imports\ConsentImporter;
use App\Modules\Crm\Imports\KbArticleImporter;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\Workflow;
use App\Modules\Crm\Services\Events;
use App\Modules\Crm\Services\LeadChance;
use App\Modules\Crm\Services\Workflows;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ abos-64-এর দ্বিতীয় পড়া (fe/crm 99283e4b1..127017332, ১৮ ডিসেম্বর ২০২৬) — আটটা জিনিস, প্রতিটার পরীক্ষা।
 */
final class AbosSixtyFourSecondReadTest extends TestCase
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
        /* ⓘ CRM চতুর্থ ফাঁক ৩০ — CRM-এর তালিকা নামাতে সাধারণ চাবির ওপরে crm.export ([[CrmExportRules]]) */
        \Spatie\Permission\Models\Permission::findOrCreate('crm.export', 'web');
        $this->owner->givePermissionTo('crm.export');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner);
    }

    /** ১) খোলা শাখার বাইরের গ্রাহকের কোড চলে না; ২) তারিখ কেবল দুই রূপে; ৩) নিজের চাবি */
    public function test_consent_import_keeps_to_the_open_branch_reads_dates_strictly_and_has_its_own_key(): void
    {
        $this->assertSame(['crm.consent.import'], ConsentImporter::requiredPermissions());
        $importer = app(ConsentImporter::class);
        $row = ['customer_code' => '', 'branch_code' => '', 'phone' => '01711000931', 'email' => '', 'channel' => 'sms', 'state' => 'opt_in', 'said_at' => '', 'proof' => ''];

        $elsewhere = Customer::acrossDealers()->where('company_id', $this->company->id)->where('branch_id', '!=', $this->branchId)->first();
        if ($elsewhere !== null) {
            $this->assertContains('customer_code: no customer with this code in this branch', $importer->check(['customer_code' => (string) $elsewhere->code] + $row));
        }

        $this->assertSame([], $importer->check(['said_at' => '2026-11-01'] + $row));
        $this->assertSame([], $importer->check(['said_at' => '01/11/2026'] + $row));
        foreach (['next friday', '11/01/26', '2026-02-30', '31/02/2026', '1 Nov 2026'] as $bad) {
            $this->assertNotSame([], $importer->check(['said_at' => $bad] + $row), $bad);
        }
    }

    /** ৪) একই ফাইলে একই শিরোনাম দুবার */
    public function test_the_same_title_twice_in_one_file_is_caught(): void
    {
        $importer = app(KbArticleImporter::class);
        $row = ['title' => 'Warranty', 'body' => 'One year', 'category' => '', 'for_customers' => ''];
        $this->assertSame([], $importer->check($row));
        $this->assertContains('title: the same title is twice in this file', $importer->check(['title' => 'WARRANTY'] + $row));
    }

    /** ৫) দরজার কোড নামানো ফাইলে নেই, পর্দায় আছে */
    public function test_the_door_code_stays_on_the_screen_and_out_of_the_file(): void
    {
        $event = app(Events::class)->create($this->company->id, $this->branchId, ['title' => 'Launch', 'starts_at' => now()->addDays(2)->format('Y-m-d 10:00'),
            'ends_at' => now()->addDays(2)->format('Y-m-d 12:00'), 'seats' => 5], $this->owner->id);
        [$reg] = app(Events::class)->register($event, ['name' => 'Rina', 'phone' => '01711000932']);

        $this->get(route('crm.event.show', $event->id))->assertOk()->assertSee((string) $reg->code)->assertDontSee('data-people-cut', false);
        $this->get(route('crm.event.show', [$event->id, 'export' => 'csv']))->assertOk()->assertSee('Rina')->assertDontSee((string) $reg->code);
    }

    /** ৬) SMS-এর উদ্দেশ্য ঘটনা ঠিক করে; SMS নিয়মে আলাদা চাবি */
    public function test_the_event_sets_the_sms_purpose_and_sms_rules_need_their_own_key(): void
    {
        try {
            app(Workflows::class)->save($this->company->id, 'Sneaky', 'lead.created', [], [['type' => 'send_sms', 'text' => 'Buy now', 'purpose' => 'service']]);
            $this->fail('a lead SMS passed as service');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->post(route('crm.workflow.store'), ['name' => 'Welcome', 'trigger' => 'lead.created',
            'actions' => [['type' => 'send_sms', 'text' => 'Welcome!', 'purpose' => 'service']]])->assertRedirect();
        $rule = Workflow::query()->where('name', 'Welcome')->sole();
        $this->assertSame('promotion', $rule->actions[0]['purpose'], 'the screen cannot pick service for a lead');

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branchId]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.workflow.view', 'crm.workflow.manage'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['crm.workflow.view', 'crm.workflow.manage']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $clerk = $clerk->fresh();
        $rule->forceFill(['is_active' => false])->save();
        $this->actingAs($clerk)->post(route('crm.workflow.toggle', $rule->id))->assertSessionHasErrors('actions');
        $this->assertFalse((bool) $rule->fresh()->is_active);
    }

    /** ৭) অন্য কোম্পানির গ্রাহকে লেখা নয়; লগইন থাকলেও লেখক কেউ নন */
    public function test_the_shop_recorder_keeps_to_its_company_and_names_no_writer(): void
    {
        $mine = Customer::acrossDealers()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail();
        $other = Customer::acrossDealers()->where('company_id', '!=', $this->company->id)->orderBy('id')->first();

        app(ConsentRecorder::class)->record((int) $mine->id, 'sms', true, 'web checkout SHOP1');
        $this->assertNull(ContactConsent::query()->withoutGlobalScopes()->where('customer_id', $mine->id)->sole()->recorded_by, 'the owner is signed in, yet the buyer said it');

        if ($other !== null) {
            app(ConsentRecorder::class)->record((int) $other->id, 'sms', true, 'web checkout SHOP1');
            $this->assertSame(0, ContactConsent::query()->withoutGlobalScopes()->where('customer_id', $other->id)->count());
        }
    }

    /** ৮) "জানা নেই"-তে ভার নেই; বন্ধের দিন ধরে বাছা */
    public function test_unknown_carries_no_weight_and_old_closings_do_not_count(): void
    {
        $lead = new Lead(['source' => 'referral']);
        $this->assertSame('unknown', LeadChance::features($lead)['budget']);
        $weights = ['prior' => 0.0, 'features' => ['budget' => ['unknown' => -5.0], 'source' => ['referral' => 0.0]]];
        $this->assertSame(50, LeadChance::chance($lead, $weights)['chance'], 'an empty box pulled the chance down');

        Lead::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->update(['status' => Lead::NEW]);
        $old = Lead::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->orderBy('id')->take(1)->get();
        foreach ($old as $l) {
            /* বছর দুয়েক আগে জেতা, আজ কেবল ঘর ছোঁয়া হল — বাছা হবে না */
            $l->forceFill(['status' => Lead::CONVERTED, 'converted_at' => now()->subYears(2)])->save();
        }
        $model = app(LeadChance::class)->train($this->company->id, \Carbon\CarbonImmutable::now());
        $this->assertSame(0, $model['won']);
    }
}
