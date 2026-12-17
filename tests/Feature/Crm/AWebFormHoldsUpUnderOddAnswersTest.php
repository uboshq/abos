<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\BookingPage;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\Event;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Sales\Models\Lead;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * ⭐ abos-64-এর তিন ভুল (fe/crm 7c4a96f54 পড়ে, ১৮ ডিসেম্বর ২০২৬).
 *
 * ১) লম্বা নাম/কোম্পানি লিডের মাপে কাটা — ৫০০ নয়; সম্মতি-লিড-সারি এক লেনদেনে।
 * ২) ফর্মের মালিক বন্ধ হলে লিড কোম্পানির Super Admin-এর হাতে; কেউ না থাকলে ফর্ম বন্ধের মতো, সম্মতিও লেখা হয় না।
 * ৩) বাইরের লিংকের চাবি অডিটের খাতায় নেই — জন্মের সারিতেও না; JSON-এও না।
 */
final class AWebFormHoldsUpUnderOddAnswersTest extends TestCase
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

    private function form(User $owner): WebForm
    {
        return app(WebForms::class)->create($this->company->id, ['branch_id' => $this->branchId, 'name' => 'Site',
            'owner_user_id' => $owner->id, 'consent_text' => 'You may text me offers']);
    }

    public function test_long_names_are_cut_to_the_lead_size_instead_of_a_500(): void
    {
        $form = $this->form($this->owner);
        $entry = app(WebForms::class)->submit($form->token, ['name' => str_repeat('N', 900), 'company' => str_repeat('C', 900), 'phone' => '01711000881']);

        $this->assertSame('lead', $entry->status);
        $lead = Lead::query()->withoutGlobalScopes()->findOrFail($entry->lead_id);
        $this->assertSame(191, mb_strlen((string) $lead->name));
        $this->assertSame(191, mb_strlen((string) $lead->contact_person));

        $bad = app(WebForms::class)->submit($form->token, ['name' => 'Rina', 'phone' => str_repeat('9', 60), 'email' => str_repeat('a', 250).'@x.com']);
        $this->assertSame('invalid', $bad->status);
    }

    public function test_a_gone_form_owner_hands_the_lead_to_the_super_admin_and_with_nobody_the_form_is_shut_and_no_consent_is_written(): void
    {
        $sales = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        $form = $this->form($sales);
        $sales->forceFill(['is_active' => false])->save();

        $entry = app(WebForms::class)->submit($form->token, ['name' => 'Rina', 'phone' => '01711000882', 'consent' => '1']);
        $this->assertSame('lead', $entry->status);
        $lead = Lead::query()->withoutGlobalScopes()->findOrFail($entry->lead_id);
        $this->assertNotSame((int) $sales->id, (int) $lead->owner_user_id);
        $this->assertNotNull($lead->owner_user_id);

        /* কোনো চালু Super Admin নেই — জমা ফর্ম বন্ধের মতো, আর কিছুই লেখা হয় না */
        DB::table('model_has_roles')->where('company_id', $this->company->id)
            ->whereIn('role_id', DB::table('roles')->where('name', PermissionSyncer::SUPER_ADMIN_ROLE)->pluck('id'))->delete();
        $consents = ContactConsent::query()->withoutGlobalScopes()->count();
        $entries = WebFormEntry::query()->withoutGlobalScopes()->count();

        try {
            app(WebForms::class)->submit($form->token, ['name' => 'Mita', 'phone' => '01711000883', 'consent' => '1']);
            $this->fail('A form with nobody to own the lead must be shut.');
        } catch (LogicException) {
        }

        $this->assertSame($consents, ContactConsent::query()->withoutGlobalScopes()->count());
        $this->assertSame($entries, WebFormEntry::query()->withoutGlobalScopes()->count());
        auth()->logout();
        $this->postJson(route('api.crm.forms.submit', $form->token), ['name' => 'Mita', 'phone' => '01711000883'])->assertNotFound();
    }

    public function test_outside_link_keys_never_reach_the_audit_book_or_json(): void
    {
        $form = $this->form($this->owner);
        $form->forceFill(['token' => str_repeat('z', 40)])->save();
        $book = DB::table('audit_trails')->get()->toJson();
        $this->assertStringNotContainsString(str_repeat('z', 40), $book);
        $this->assertStringNotContainsString((string) $form->getOriginal('token'), $book);
        $this->assertArrayNotHasKey('token', $form->toArray());

        foreach ([Survey::class => 'token', CampaignSend::class => 'track_token', WebForm::class => 'token', BookingPage::class => 'token', Event::class => 'token'] as $class => $col) {
            $model = new $class;
            $this->assertContains($col, $model->auditIgnores(), $class);
            $this->assertContains($col, $model->getHidden(), $class);
        }
    }
}
