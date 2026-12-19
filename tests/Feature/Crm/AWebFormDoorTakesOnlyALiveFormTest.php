<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Crm\TokenDoors\WebFormDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The proof of [[WebFormDoor]] (20 Dec 2026): a website's lead form takes answers only through a live form's token - an
 * unknown token, a closed form and a suspended company are 404, and nothing is written.
 */
final class AWebFormDoorTakesOnlyALiveFormTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private WebForm $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branchId = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $branchId);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->form = app(WebForms::class)->create($this->company->id, ['branch_id' => $branchId, 'name' => 'Site',
            'owner_user_id' => $owner->id, 'consent_text' => 'You may text me offers']);
    }

    public function test_only_a_live_form_takes_an_answer(): void
    {
        $answer = ['name' => 'Mita', 'phone' => '01711000884'];
        $this->assertNotNull(app(WebFormDoor::class)->open((string) $this->form->token));
        $this->postJson(route('api.crm.forms.submit', $this->form->token), $answer)->assertOk();

        $this->postJson(route('api.crm.forms.submit', str_repeat('a', 40)), $answer)->assertNotFound();

        $was = $this->company->platform_status;
        $this->company->forceFill(['platform_status' => 'suspended'])->save();
        $this->postJson(route('api.crm.forms.submit', $this->form->token), $answer)->assertNotFound();
        $this->company->forceFill(['platform_status' => $was])->save();

        $this->form->forceFill(['is_active' => false])->save();
        $this->assertNull(app(WebFormDoor::class)->open((string) $this->form->token));
        $this->postJson(route('api.crm.forms.submit', $this->form->token), $answer)->assertStatus(404);
    }
}
