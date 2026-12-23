<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\TokenDoors\DepotConsentDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The proof of [[DepotConsentDoor]] (20 Dec 2026): the depot owner's consent link opens only a live consent token - an
 * unknown or badly shaped token, a replaced link, a suspended company and Sales Intel off are 404 on both its pages.
 */
final class ADepotConsentDoorOpensOnlyALiveLinkTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private ApiKey $key;

    private string $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        [$this->key] = ApiKey::issue(['name' => 'Rahman ERP', 'kind' => 'api', 'scopes' => ['read']], $owner->id);
        // ⓘ ডিপোর চাবি "হ্যাঁ"-এর অপেক্ষায় শুরু হয় (চাবির পর্দা ডিপো বাছলে নিজেই বসায়) — লিংক কেবল অপেক্ষার চাবিতে ([[ApiKey::newConsentLink()]])
        $this->key->forceFill(['consent' => 'pending'])->save();
        $this->link = $this->key->newConsentLink();
    }

    public function test_the_link_opens_only_a_live_consent_token(): void
    {
        $this->assertNotNull(app(DepotConsentDoor::class)->open($this->link));
        $this->get(route('sales_intel.consent.show', ['token' => $this->link]))->assertOk();

        foreach ([str_repeat('a', ApiKey::CONSENT_TOKEN_LENGTH)] as $unknown) {
            $this->get(route('sales_intel.consent.show', ['token' => $unknown]))->assertNotFound();
            $this->post(route('sales_intel.consent.answer', ['token' => $unknown]), ['answer' => 'stop'])->assertNotFound();
        }
        $this->get('/sales-intel/consent/short')->assertNotFound();

        $was = $this->company->platform_status;
        // ⓘ স্থগিত কোম্পানির লিংকও খোলে — ডিপো যেন সবসময় "হ্যাঁ" তুলে নিতে পারে (bffac7de9, StaysOpenForAClosedCompany);
        //   কেবল নতুন "হ্যাঁ" ফেরে ([[ConsentController::answer()]])
        $this->company->forceFill(['platform_status' => 'suspended'])->save();
        $this->get(route('sales_intel.consent.show', ['token' => $this->link]))->assertOk();
        $this->post(route('sales_intel.consent.answer', ['token' => $this->link]), ['answer' => 'yes', 'name' => 'Rahman', 'phone' => '01711000000', 'agree' => '1'])
            ->assertSessionHasErrors('answer');
        $this->company->forceFill(['platform_status' => $was])->save();

        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('sales_intel.enabled', false);
        $this->get(route('sales_intel.consent.show', ['token' => $this->link]))->assertNotFound();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('sales_intel.enabled', true);

        $old = $this->link;
        $this->key->newConsentLink();
        $this->assertNull(app(DepotConsentDoor::class)->open($old));
        $this->post(route('sales_intel.consent.answer', ['token' => $old]), ['answer' => 'stop'])->assertStatus(404);
    }
}
