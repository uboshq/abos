<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Models\WebFormEntry;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⛔ api-র অতিথি দরজায় `picks_its_company` কাজ করে না (Service Mgt-এর রিভিউ, ১৯ ডিসেম্বর ২০২৬) — তাই কোম্পানি চিনে
 *   দরজা নিজেই জিজ্ঞেস করে ([[ModulesOn::guestDoorOpen()]]): প্ল্যাটফর্মে স্থগিত কোম্পানি বা বন্ধ শাখার ফর্ম আর চ্যাট ৪০৪।
 */
final class AGuestDoorClosesWithItsCompanyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
    }

    /** @return array{0: ChatWidget, 1: WebForm} */
    private function doors(): array
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $widget = ChatWidget::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch,
            'name' => 'Site chat', 'token' => Str::random(40), 'origins' => 'https://shop.example.com', 'is_active' => true]);
        $form = WebForm::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch,
            'name' => 'Site form', 'token' => Str::random(40), 'is_active' => true, 'owner_user_id' => $owner->id]);
        CompanyContext::clear();

        return [$widget, $form];
    }

    public function test_an_open_company_takes_a_chat(): void
    {
        [$widget] = $this->doors();

        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => Str::random(40), 'body' => 'Hello'])->assertOk();
    }

    public function test_a_suspended_company_takes_no_form_and_no_chat(): void
    {
        [$widget, $form] = $this->doors();
        Company::query()->withoutGlobalScopes()->whereKey($this->company->id)->update(['is_active' => false, 'platform_status' => 'suspended']);
        $entries = WebFormEntry::query()->withoutGlobalScopes()->count();

        $this->postJson(route('api.crm.forms.submit', $form->token), ['name' => 'Mita', 'phone' => '01711000883'])->assertNotFound();
        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => Str::random(40), 'body' => 'Hello'])->assertNotFound();
        $this->getJson(route('api.crm.chat.messages', [$widget->token, 'v' => Str::random(40)]))->assertNotFound();
        $this->assertSame($entries, WebFormEntry::query()->withoutGlobalScopes()->count());
    }

    public function test_a_closed_branch_takes_no_chat(): void
    {
        [$widget] = $this->doors();
        Branch::query()->withoutGlobalScopes()->whereKey($this->branch)->update(['is_active' => false]);

        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => Str::random(40), 'body' => 'Hello'])->assertNotFound();
    }
}
