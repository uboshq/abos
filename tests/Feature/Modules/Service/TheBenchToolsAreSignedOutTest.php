<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\Tool;
use App\Modules\Service\Models\ToolLoan;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৮ — যন্ত্রপাতির খাতা ([[ToolController]])।
 *
 * ⓘ যা ধরে: একই কোড দুবার ফেরে; দেওয়া যন্ত্র আবার দেওয়া যায় না; তালিকায় কার কাছে; নষ্ট বললে টীকা লাগে; ফেরতে আবার তাকে।
 */
final class TheBenchToolsAreSignedOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_a_tool_goes_out_to_one_hand_and_comes_back(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $tech = Technician::query()->create(['user_id' => $owner->id, 'skills' => [], 'is_active' => true]);

        $this->post(route('service.tool.store'), ['code' => 'ss-01', 'name' => 'Soldering station'])->assertSessionHasNoErrors();
        $this->post(route('service.tool.store'), ['code' => 'SS-01', 'name' => 'Again'])->assertSessionHasErrors('code');
        $tool = Tool::query()->where('code', 'SS-01')->firstOrFail();

        $this->post(route('service.tool.lend', ['tool' => $tool->id]), ['technician_id' => $tech->id])->assertSessionHasNoErrors();
        $this->post(route('service.tool.lend', ['tool' => $tool->id]), ['technician_id' => $tech->id])->assertSessionHasErrors('technician_id');
        $this->get(route('service.tool.index'))->assertOk()->assertSee($tech->name());

        $this->post(route('service.tool.back', ['tool' => $tool->id]), ['damaged' => '1'])->assertSessionHasErrors('back_note');
        $this->post(route('service.tool.back', ['tool' => $tool->id]), ['damaged' => '1', 'back_note' => 'Tip burnt'])->assertSessionHasNoErrors();
        $loan = ToolLoan::query()->where('tool_id', $tool->id)->firstOrFail();
        $this->assertNotNull($loan->back_at);
        $this->assertTrue($loan->damaged);
        $this->post(route('service.tool.back', ['tool' => $tool->id]))->assertSessionHasErrors('back_note');
        $this->get(route('service.tool.index'))->assertOk()->assertSee(__('service::field.tool_free'));
    }
}
